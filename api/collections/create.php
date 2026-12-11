<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\JsonResponse;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Validator;

/**
 * gestalt - API Collections Create
 *
 * Creates a new Collection with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('collection.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('collection-create', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

// Validate input using validator class
$validator = new Validator([
    'name'          => $request->post('name', ''),
    'title'         => $request->post('title', ''),
    'template'      => $request->post('template', ''),
    'entryTemplate' => $request->post('entryTemplate', ''),
], [
    'name'          => ['required', 'maxLength:128'],
    'title'         => ['maxLength:255'],
    'template'      => ['maxLength:50'],
    'entryTemplate' => ['maxLength:50'],
]);

if ($validator->fails()) {
    http_response_code(400);
    echo json_encode($validator->toJsonResponse());
    exit;
}

$name     = Sanitizer::slug($request->post('name', ''));
$title    = Sanitizer::string($request->post('title', ''), 255);
$template = Sanitizer::string($request->post('template', ''), 50);
$entryTemplate = Sanitizer::string($request->post('entryTemplate', ''), 50);
$fields   = $request->post('fields', ['title', 'date', 'excerpt', 'content']);
// Blueprint type: "collection" (default) or "globals" (singleton).
$type   = Sanitizer::string($request->post('type', ''), 16);
$type   = $type === 'globals' ? 'globals' : 'collection';

if ($name === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['name' => 'A unique name (slug) is required.'],
    ]);
    exit;
}

// Sanitize name
$name = preg_replace('/[^a-z0-9_-]/', '-', strtolower($name));
$name = trim($name, '-');

if ($name === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid collection name.']);
    exit;
}

$collection = new Collection($name);

// A directory whose _config.yml is missing is not an existing collection, it is
// a half-installed one (C45). Refusing it by name left that state unrepairable
// through the panel: measured 409 "A collection with this name already exists."
// while the collection kept the 4-field fallback blueprint, no trash and, for a
// globals collection, no singleton. Writing the config is what createDirectory()
// does when the file is absent, so completing the collection needs no new path.
if ($collection->exists() && !$collection->hasMissingConfig()) {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'message' => 'A collection with this name already exists.',
    ]);
    exit;
}

// Ensure fields is an array
if (is_string($fields)) {
    $fields = array_filter(array_map('trim', explode(',', $fields)));
}

// Create the collection
$collectionConfig = [
    'name' => $title ?: ucfirst($name),
    'template' => $template ?: $name,
    'entryTemplate' => $entryTemplate ?: '',
    'fields' => $fields,
    // Trash behavior lives in _config.yml and is read by
    // Collection::softDeletesEnabled(). Declaring it here is the only way a
    // collection created through the API can be recoverable — before, every
    // created collection deleted entries beyond recovery whatever its caller
    // intended (found by the E2E fixture, C31).
    'softDeletes' => filter_var($request->post('softDeletes', false), FILTER_VALIDATE_BOOLEAN),
];
if ($type === 'globals') {
    $collectionConfig['type'] = 'globals';
}
$collection->setConfig($collectionConfig);

$success = $collection->createDirectory();
if (!$success) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to create collection directory. Check file permissions.']);
    exit;
}

// A globals collection is a singleton: create the one entry up front so the
// panel's singleton editor works immediately.
if ($type === 'globals') {
    $collection->ensureSingleton();
}

// Invalidate cache for all locale variants
$locales = config('locale.available_locales', ['en']);
foreach ($locales as $loc) {
    cache()->forget('collection:entries:' . $name . ':' . $loc);
    cache()->forget('collection:published:' . $name . ':' . $loc);
}
cache()->forget('collections:list');

http_response_code(201);
echo json_encode([
    'success' => true,
    'message' => 'Collection created successfully.',
    'data' => $collection->toArray(),
]);
