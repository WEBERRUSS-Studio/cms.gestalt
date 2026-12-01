<?php

declare(strict_types=1);

/**
 * gestalt - API Pages Update
 *
 * Updates an existing page with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('page.edit');

$request = Request::create();
// Only allow POST/PUT requests
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Validate CSRF token
Csrf::require();

// Get input data - sanitized (structural fields only; blueprint fields collected after page load)
$slug = Sanitizer::slug($request->post('_slug', ''));
$locale = $request->post('locale', null);
$title    = Sanitizer::string($request->post('title', ''), 255);
$template = Sanitizer::string($request->post('template', 'default'), 50);

// Validate locale if provided
if ($locale !== null && $locale !== '') {
    $locale = Sanitizer::string($locale, 10);
    $availableLocales = config('locale.available_locales', ['en']);
    if (!in_array($locale, $availableLocales)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid locale.',
            'errors' => ['locale' => 'The requested locale is not available.'],
        ]);
        exit;
    }
} else {
    $locale = null;
}

if (empty($slug)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Slug is required.',
        'errors'  => ['slug' => 'The page slug is required.'],
    ]);
    exit;
}

// Rate limit: 60 attempts per 60 seconds
if (!RateLimiter::attempt('page-update', 60, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$site = new Site();
Auth::requireResourcePermission('page', $slug);

$page = $site->find($slug);

if (!$page) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'page not found.']);
    exit;
}

// If locale is provided and different from default, load/create locale-specific version
$defaultLocaleFields = null;
if ($locale !== null && $locale !== config('locale.default_locale', 'en')) {
    if ($page->hasTranslation($locale)) {
        // Reload page with locale
        $page = new Page($page->directory(), $slug, $page->parent(), $locale);
    } else {
        // Translation doesn't exist — capture default-locale fields as fallback before switching.
        $defaultLocaleFields = $page->content() ? $page->content()->toArray() : [];
        $page = new Page($page->directory(), $slug, $page->parent(), $locale);
    }
}

// Always-present structural fields
$data = [
    'title'    => $title,
    'template' => $template,
];

$bp = $page->blueprint();

if ($bp->count() > 0) {
    // Blueprint-driven: collect all blueprint-defined fields from POST
    $rawData = ['title' => $data['title'], 'template' => $data['template']];
    foreach ($bp->fieldNames() as $name) {
        if (in_array($name, ['title', 'template'], true)) continue;

        // Handle multiselect arrays (name[] in POST)
        $val = $request->post($name);
        if (is_null($val)) {
            $val = $request->post("{$name}[]");
        }
        $rawData[$name] = $val;
    }

    // Validate against blueprint
    $validation = $bp->validate($rawData);
    if (!$validation['valid']) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Validation failed.',
            'errors'  => $validation['errors'],
        ]);
        exit;
    }

    // Sanitize via Blueprint (handles all field types correctly)
    $data = array_merge($data, $bp->sanitizeEntryData($rawData));
} else {
    // No blueprint: hardcoded fallback (subtitle + content + blocks)
    $data['subtitle'] = Sanitizer::string($request->post('subtitle', ''), 255);
    $data['content']  = Sanitizer::html($request->post('content', ''));
    $blocks = Sanitizer::json($request->post('blocks', ''));
    if ($blocks !== '') $data['blocks'] = $blocks;
}

// Upload-Referenzen portabel speichern (ohne installationsspezifisches BASE_URL)
$data = portableUploadPaths($data);

// Leerer Block-Editor darf kein "blocks: []"-Rauschen persistieren
// (gleiche Regel wie api/entries/update.php).
if (isset($data['blocks']) && !hasBlocks($data['blocks'])) {
    $existingBlocks = (string) ($page->content('blocks') ?? '');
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
$success = $page->save($data);
if (!$success) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save page to disk. Check file permissions.']);
    exit;
}

// Dispatch event
Events::dispatch('page.updated', $page);

echo json_encode([
    'success' => true,
    'message' => 'page updated successfully.',
    'data' => $page->toArray()
]);
