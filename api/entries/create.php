<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Config;
use gestalt\Csrf;
use gestalt\Events;
use gestalt\HookNames;
use gestalt\JsonResponse;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Validator;

/**
 * gestalt - API Entries Create
 *
 * Creates a new Entry in a collection with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// Validate input using validator class
$locale = $request->post('locale', null);
$validator = new Validator([
    'collection' => $request->post('collection', ''),
    'title'      => $request->post('title', ''),
    'date'       => $request->post('date', date('Y-m-d')),
    'slug'       => $request->post('slug', ''),
    'excerpt'    => $request->post('excerpt', ''),
    'content'    => $request->post('content', ''),
    'image'      => $request->post('image', ''),
    'tags'       => $request->post('tags', ''),
    'status'     => $request->post('status', 'published'),
], [
    'collection' => ['required', 'maxLength:128'],
    'title'      => ['required', 'minLength:1', 'maxLength:255'],
    'date'       => ['required', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
    'slug'       => ['maxLength:255'],
    'excerpt'    => ['maxLength:500'],
    'content'    => [],
    'image'      => ['url', 'maxLength:500'],
    'tags'       => ['maxLength:255'],
    'status'     => ['in:draft,published'],
]);

// Validate locale if provided
if ($locale !== null && $locale !== '') {
    $locale = Sanitizer::string($locale, 10);
    $availableLocales = config('locale.available_locales', ['en']);
    if (!in_array($locale, $availableLocales)) {
        JsonResponse::error('Invalid locale.', ['locale' => 'The requested locale is not available.'], 400);
        exit;
    }
} else {
    $locale = null;
}

if ($validator->fails()) {
    JsonResponse::validationFailure($validator->errors());
    exit;
}

$collectionName = Sanitizer::slug($request->post('collection', ''));
$title = Sanitizer::string($request->post('title', ''), 255);
$date = $request->post('date', date('Y-m-d'));
$slug = Sanitizer::slug($request->post('slug', ''));

// Auto-generate title from slug if not provided
if ($title === '' && $slug !== '') {
    $title = ucfirst($slug);
}

// Auto-generate slug from title if not provided
if ($slug === '' && $title !== '') {
    $slug = Sanitizer::slug($title);
}

// Fallback: use 'Untitled' if both title and slug are empty
if ($title === '') {
    $title = 'Untitled';
    $slug = 'untitled';
}
$excerpt = Sanitizer::string($request->post('excerpt', ''), 500);
// Decision 0035: content is Markdown, stored as typed — the renderer escapes.
$content = (string) $request->post('content', '');
$image = Sanitizer::string($request->post('image', ''), 255);
$tags = Sanitizer::string($request->post('tags', ''), 255);
$status = in_array($request->post('status', 'published'), ['draft', 'published'], true) ? $request->post('status', 'published') : 'published';

if ($collectionName === '') {
    JsonResponse::error('Collection name is required.', ['collection' => 'A collection name is required.'], 400);
    exit;
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $collectionName);

// Rate limit: 60 attempts per 60 seconds
if (!RateLimiter::attempt('entry-create', Config::RATE_LIMIT_API, Config::RATE_LIMIT_API_WINDOW)) {
    JsonResponse::tooManyRequests('Too many requests.');
    exit;
}

$collection = Collection::findByName($collectionName);

if (!$collection) {
    JsonResponse::notFound('Collection not found.');
    exit;
}

// Ensure collection directory exists
if (!$collection->exists()) {
    try {
        $collection->createDirectory();
    } catch (\Throwable $e) {
        JsonResponse::error('Failed to create collection directory: ' . $e->getMessage(), httpCode: 500);
        exit;
    }
}

// Validate date format
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    JsonResponse::error('Invalid date format.', ['date' => 'Date must be in YYYY-MM-DD format.'], 400);
    exit;
}

// Build entry data
$data = [
    'title' => $title,
    'date' => $date,
    'slug' => $slug ?: $title,
    'excerpt' => $excerpt,
    'content' => $content,
    'image' => $image,
    'tags' => $tags,
    'status' => $status === 'draft' ? 'draft' : 'published',
];

// Add locale if provided
if ($locale !== null) {
    $data['locale'] = $locale;
}

// Resolve blueprint early so we can whitelist custom fields and validate later.
$blueprint = $collection->blueprint();

// Build allowed field list from collection blueprint to prevent arbitrary field injection.
$allowedCustomFields = [];
$blueprintFields = [];
if ($blueprint) {
    $declared = $blueprint->fields();
    if (is_array($declared)) {
        $blueprintFields = $declared;
        $allowedCustomFields = array_keys($declared);
    }
}

// Add any additional custom fields from POST — whitelist against blueprint-defined fields only.
$knownFields = ['collection', 'title', 'date', 'slug', 'excerpt', 'content', 'image', 'tags', 'status', '_csrf_token', 'blueprint'];

// Sensitive field names that must never be accepted from user input, even if defined in blueprint.
$sensitiveFields = ['password', 'role', 'permissions', 'admin', 'superadmin', 'is_admin', 'is_superuser', 'token', 'api_key', 'apikey', 'secret', 'private_key', 'privatekey'];

foreach ($_POST as $key => $value) {
    if (in_array($key, $knownFields) || str_starts_with($key, '_')) {
        continue;
    }
    // Reject field names that contain sensitive keywords (case-insensitive)
    $keyLower = strtolower($key);
    foreach ($sensitiveFields as $sensitive) {
        if (str_contains($keyLower, $sensitive)) {
            continue 2;
        }
    }
    // Only accept fields defined in the collection blueprint
    if (!empty($allowedCustomFields) && !in_array($key, $allowedCustomFields)) {
        continue;
    }
    if (is_array($value)) {
        // Limit array depth and size
        if (count($value) > 1000) {
            continue;
        }
        $data[$key] = $value;
    } else {
        $value = trim($value);
        // QUALITY-14 subtask 3 / decision 0035: the decision is the
        // blueprint's type, never the field's name. A markdown field is
        // stored as typed (the renderer escapes); everything else keeps the
        // text policy. The old name-based heuristic matched html|content|
        // body|markdown|richtext, so a field named content_body was treated
        // differently from a blueprint-declared one.
        if (($blueprintFields[$key]['type'] ?? null) === 'markdown') {
            $data[$key] = $value;
        } else {
            $data[$key] = Sanitizer::string($value, 65535);
        }
    }
}

// Upload-Referenzen portabel speichern (ohne installationsspezifisches BASE_URL)
$data = portableUploadPaths($data);

// Leerer Block-Editor darf kein "blocks: []"-Rauschen anlegen
if (isset($data['blocks']) && !hasBlocks($data['blocks'])) {
    unset($data['blocks']);
}

// Validate against collection blueprint
if ($blueprint) {
    $validationResult = $blueprint->validate($data);
    // Guard against unexpected return types from blueprint validation
    if (!is_array($validationResult) || !array_key_exists('valid', $validationResult)) {
        JsonResponse::error('Blueprint validation returned an unexpected format.', httpCode: 500);
        exit;
    }
    if (!$validationResult['valid']) {
        JsonResponse::validationFailure(
            $validationResult['errors'] ?? ['general' => 'Validation failed.'],
            'Validation failed.',
            normalizeFieldErrors($validationResult['fieldErrors'] ?? [])
        );
        exit;
    }
}

try {
    $entry = $collection->create($data);
} catch (\Throwable $e) {
    // A rejected field value is the caller's input, not a server fault: without
    // this the global handler answered 500 "An internal error occurred." and the
    // editor never learned which field was wrong.
    JsonResponse::error($e->getMessage(), httpCode: 400);
    exit;
}
if (!$entry) {
    JsonResponse::error('Failed to create entry.', httpCode: 500);
    exit;
}

// Dispatch event
Events::dispatch(HookNames::ENTRY_CREATED, $entry);

jsonApiSuccess([
    'message' => 'Entry created successfully.',
    'data' => $entry->toArray(),
], 201);
