<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\Locale;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;
use gestalt\utils\FieldVersion;

/**
 * gestalt - API Pages Update
 *
 * Updates an existing page with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


// Require authentication
Auth::requirePermission('page.edit');

$request = Request::create();
// Only allow POST/PUT requests
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// Validate CSRF token
Csrf::require();

// Decision 0063: the write precondition — same contract as entries. Missing
// or malformed claim → defined 400; staleness answers at the save below.
$precondition = FieldVersion::parsePrecondition(
    $request->post('version', null),
    $request->post('field_versions', null)
);
if ($precondition === null) {
    jsonApiResponse([
        'success' => false,
        'message' => 'The version token is required.',
        'errors' => ['version' => 'Send the version and field_versions you loaded with this page; load the page again if you do not have them.'],
    ], 400);
}

// Get input data - sanitized (structural fields only; blueprint fields collected after page load)
$slug = Sanitizer::slug($request->post('_slug', ''));
$locale = $request->post('locale', null);
$title    = Sanitizer::string($request->post('title', ''), 255);
$template = Sanitizer::string($request->post('template', 'default'), 50);

// Validate locale if provided
if ($locale !== null && $locale !== '') {
    $locale = Sanitizer::string($locale, 10);
    if (!Locale::isAvailable($locale)) {
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }
} else {
    $locale = null;
}

if (empty($slug)) {
    jsonApiError('Slug is required.', 400, ['slug' => 'The page slug is required.']);
}

// Rate limit: 60 attempts per 60 seconds
if (!RateLimiter::attempt('page-update', 60, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
}

$site = new Site();
Auth::requireResourcePermission('page', $slug);

$page = $site->find($slug);

if (!$page) {
    jsonApiResponse(['success' => false, 'message' => 'page not found.'], 404);
}

// If locale is provided and different from default, load/create locale-specific version
$defaultLocaleFields = null;
if ($locale !== null && $locale !== config('locale.default_locale', 'en')) {
    if ($page->hasTranslation($locale)) {
        // Reload page with locale
        $page = $page->withLocale($locale);
    } else {
        // Translation doesn't exist — capture default-locale fields as fallback before switching.
        $defaultLocaleFields = $page->content() ? $page->content()->toArray() : [];
        $page = $page->withLocale($locale);
    }
}

// Always-present structural fields
$data = [
    'title'    => $title,
    'template' => $template,
];

$bp = $page->blueprint();

if ($bp->count() > 0) {
    // Blueprint-driven: collect all blueprint-defined fields from POST.
    // PANELUI-08: a field ABSENT from the request keeps the value the page
    // already holds. The editor form cannot represent every blueprint field
    // (measured 2026-11-26: the structure widget ignored a stored JSON string
    // and rendered zero blocks), so "absent" used to mean "clear" — any save,
    // including the autosave nobody pressed, wiped untouched fields.
    // Absent is not empty: an explicit empty submission still clears.
    $stored = $page->content() ? $page->content()->toArray() : [];
    $rawData = ['title' => $data['title'], 'template' => $data['template']];
    foreach ($bp->fieldNames() as $name) {
        if (in_array($name, ['title', 'template'], true)) continue;

        // Handle multiselect arrays (name[] in POST)
        $val = $request->post($name);
        if (is_null($val)) {
            $val = $request->post("{$name}[]");
        }
        if (is_null($val) && array_key_exists($name, $stored)) {
            $val = $stored[$name];
        }
        $rawData[$name] = $val;
    }

    // Structure fields are stored as JSON strings — the page content format is
    // frontmatter text and Content::save() implodes arrays — while the blueprint
    // validates a list of blocks. Validate the decoded list; storage keeps the
    // string. Garbage decodes to nothing and is skipped, so a bad stored value
    // can never block an unrelated save.
    $validationData = $rawData;
    foreach ($bp->fieldNames() as $name) {
        if ($bp->fieldType($name) !== 'structure') continue;
        $val = $validationData[$name] ?? null;
        if (!is_string($val) || $val === '') continue;
        $decoded = json_decode($val, true);
        $validationData[$name] = is_array($decoded) ? $decoded : '';
    }

    // Validate against blueprint
    $validation = $bp->validate($validationData);
    if (!$validation['valid']) {
        jsonApiError('Validation failed.', 400, $validation['errors']);
    }

    // Sanitize via Blueprint (handles all field types correctly)
    $data = array_merge($data, $bp->sanitizeEntryData($rawData));
} else {
    // No blueprint: hardcoded fallback (subtitle + content + blocks)
    $data['subtitle'] = Sanitizer::string($request->post('subtitle', ''), 255);
    // Decision 0035: content is Markdown, stored as typed — the renderer escapes.
    $data['content']  = (string) $request->post('content', '');
    $blocks = Sanitizer::json($request->post('blocks', ''));
    if ($blocks !== '') $data['blocks'] = $blocks;
}

// Upload-Referenzen portabel speichern (ohne installationsspezifisches BASE_URL)
$data = portableUploadPaths($data);

// Leerer Block-Editor darf kein "blocks: []"-Rauschen persistieren
// (gleiche Regel wie api/entries/update.php).
if (isset($data['blocks']) && !hasBlocks($data['blocks'])) {
    $existingBlocks = (string) $page->content('blocks');
    if ($existingBlocks === '') {
        unset($data['blocks']);
    } else {
        $data['blocks'] = '';
    }
}

if ($defaultLocaleFields) {
    // Preserve fields from the default locale that are not being overridden by POST data.
    $data = array_merge($defaultLocaleFields, $data);
}
$success = $page->save($data, $precondition);
if (is_array($success) && isset($success['conflict'])) {
    // Decision 0063: field-aware collision — no merge, and the pre-save check
    // made sure no revision was recorded. Current state + fresh claim.
    $fresh = FieldVersion::compute(
        $success['conflict']['disk'],
        FieldVersion::declaredForPage($page->blueprint()->fieldNames())
    );
    jsonApiResponse([
        'success' => false,
        'message' => 'Save conflict: these fields changed since you loaded this page: ' . implode(', ', $success['conflict']['fields']) . '.',
        'errors' => ['fields' => $success['conflict']['fields']],
        'conflict_fields' => $success['conflict']['fields'],
        'current' => $success['conflict']['disk'],
        'version' => $fresh['token'],
        'field_versions' => $fresh['fields'],
    ], 409);
}
if (!$success) {
    jsonApiResponse(['success' => false, 'message' => 'Failed to save page to disk. Check file permissions.'], 500);
}

// Dispatch event
ExtensionManager::instance()->dispatchEvent(HookNames::PAGE_UPDATED, $page);

jsonApiResponse([
    'success' => true,
    'message' => 'page updated successfully.',
    'data' => $page->toArray(),
]);
