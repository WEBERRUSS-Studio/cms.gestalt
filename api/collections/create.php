<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\ManagedMode;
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


Auth::requirePermission('collection.create');

// Decision 0060: managed mode refuses structure acts through the panel; the
// read endpoints stay open (E4).
ManagedMode::requireOff();

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('collection-create', 30, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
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
    jsonApiResponse($validator->toJsonResponse(), 400);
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
    jsonApiError('collection name is required.', 400, ['name' => 'A unique name (slug) is required.']);
}

// Sanitize name
$name = preg_replace('/[^a-z0-9_-]/', '-', strtolower($name));
$name = trim($name, '-');

if ($name === '') {
    jsonApiResponse(['success' => false, 'message' => 'Invalid collection name.'], 400);
}

$collection = new Collection($name);

// A directory whose _config.yml is missing is not an existing collection, it is
// a half-installed one (C45). Refusing it by name left that state unrepairable
// through the panel: measured 409 "A collection with this name already exists."
// while the collection kept the 4-field fallback blueprint, no trash and, for a
// globals collection, no singleton. Writing the config is what createDirectory()
// does when the file is absent, so completing the collection needs no new path.
if ($collection->exists() && !$collection->hasMissingConfig()) {
    jsonApiResponse([
        'success' => false,
        'message' => 'A collection with this name already exists.',
    ], 409);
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
    jsonApiResponse(['success' => false, 'message' => 'Failed to create collection directory. Check file permissions.'], 500);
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

jsonApiResponse([
    'success' => true,
    'message' => 'Collection created successfully.',
    'data' => $collection->toArray(),
], 201);
