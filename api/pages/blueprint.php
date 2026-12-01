<?php

declare(strict_types=1);

/**
 * gestalt - API Page Blueprint
 *
 * GET  ?slug=  → raw blueprint fields + formSchema for a page
 * POST slug, fields (JSON map) → rewrite the page's _fields.yml
 *
 * Admin-only (page.blueprint): editors must not be able to change content
 * structure, only content itself.
 */

require_once __DIR__ . '/../bootstrap.php';

use gestalt\utils\YamlParser;

header('Content-Type: application/json');

Auth::requirePermission('page.blueprint');

$request = Request::create();

/** Field types the simple panel editor may write. */
const PAGE_BLUEPRINT_ALLOWED_TYPES = [
    'text', 'textarea', 'markdown', 'email', 'url', 'number', 'date', 'time',
    'checkbox', 'select', 'multiselect', 'tags', 'image', 'file', 'structure',
    'blocks', 'section',
];

$slug = Sanitizer::slug(
    $request->method() === 'POST' ? $request->post('slug', '') : $request->get('slug', '')
);

if ($slug === '') {
    jsonApiError('page slug is required.', 400, ['slug' => 'A page slug is required.']);
    exit;
}

$site = new Site();
Auth::requireResourcePermission('page', $slug);

$page = $site->find($slug);

if (!$page) {
    jsonApiError('page not found.', 404);
    exit;
}

if ($request->method() === 'GET') {
    // Raw _fields.yml structure (not Blueprint::export(), which would expand
    // every field with normalized defaults and bloat the file on re-save).
    $blueprintFile = $page->directory() . '/_fields.yml';
    $rawFields = [];
    if (is_file($blueprintFile)) {
        $parsed = YamlParser::parse((string) file_get_contents($blueprintFile));
        $rawFields = $parsed['fields'] ?? [];
    }
    jsonApiSuccess([
        'slug'       => $slug,
        'fields'     => $rawFields,
        'formSchema' => $page->formSchema(),
        'allowedTypes' => PAGE_BLUEPRINT_ALLOWED_TYPES,
    ]);
    exit;
}

if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

if (!RateLimiter::attempt('page-blueprint-update', 30, 60)) {
    jsonApiError('Too many requests.', 429);
    exit;
}

$fieldsJson = $request->post('fields', null);
if (!is_string($fieldsJson) || trim($fieldsJson) === '') {
    jsonApiError('fields data is required.', 400, ['fields' => 'fields JSON is required.']);
    exit;
}

$fields = json_decode($fieldsJson, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($fields)) {
    jsonApiError('Invalid fields JSON.', 400, ['fields' => 'fields must be valid JSON.']);
    exit;
}

// ── Validation ──────────────────────────────────────────────────────────
$errors = [];

if (!isset($fields['title'])) {
    $errors['title'] = 'The title field is required and cannot be removed.';
}

foreach ($fields as $name => $config) {
    if (!preg_match('/^_?[a-zA-Z][a-zA-Z0-9_]*$/', (string) $name)) {
        $errors[(string) $name] = 'Invalid field name (letters, digits, underscores; must start with a letter).';
        continue;
    }
    if (!is_array($config)) {
        $errors[$name] = 'field config must be an object.';
        continue;
    }
    $type = $config['type'] ?? 'text';
    if (!in_array($type, PAGE_BLUEPRINT_ALLOWED_TYPES, true)) {
        $errors[$name] = "Unknown field type: {$type}";
    }
}

if ($errors !== []) {
    jsonApiError('Blueprint validation failed.', 422, $errors);
    exit;
}

// ── Write _fields.yml ───────────────────────────────────────────────────
$yaml = YamlParser::dumpFields($fields);

// Round-trip guard: never write YAML our own parser cannot faithfully read
// back — a corrupted blueprint would break the page editor.
$reparsed = YamlParser::parse($yaml);
if (($reparsed['fields'] ?? null) != $fields) {
    jsonApiError('Blueprint could not be serialized safely (unsupported value in a field config).', 422);
    exit;
}

$blueprintFile = $page->directory() . '/_fields.yml';
if (atomicFilePutContents($blueprintFile, $yaml) === false) {
    jsonApiError('Failed to save blueprint file.', 500);
    exit;
}

// Page content caches embed the blueprint-driven form schema indirectly;
// clear them so the editor reflects the new fields immediately.
foreach (config('locale.available_locales', ['en']) as $loc) {
    cache()->forget('page_content:' . md5($page->directory()) . ':' . $loc);
}

// Reload to return the effective schema
$freshPage = (new Site())->find($slug);

event('page.blueprint_updated', ['slug' => $slug, 'fieldCount' => count($fields)]);

jsonApiSuccess([
    'slug'       => $slug,
    'fields'     => $reparsed['fields'],
    'formSchema' => $freshPage->formSchema(),
]);
