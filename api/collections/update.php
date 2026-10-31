<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\JsonResponse;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Collections Update
 *
 * Updates collection configuration.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('collection.edit');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('collection-update', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$name     = Sanitizer::slug($request->post('name', ''));
$title    = Sanitizer::string($request->post('title', ''), 255);
$template = Sanitizer::string($request->post('template', ''), 255);
$entryTemplate = Sanitizer::string($request->post('entryTemplate', ''), 255);
$fields   = $request->post('fields', null);
$blueprintJson = $request->post('blueprint', null);

if ($name === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Collection name is required.',
        'errors' => ['name' => 'A collection name is required.'],
    ]);
    exit;
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $name);

$collection = Collection::findByName($name);

if (!$collection) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'collection not found.',
    ]);
    exit;
}

// The config the file holds is the base of this write (C44). What sat here
// built the file from the six keys this endpoint knows, so one click on Save in
// the panel's Collection Settings modal rewrote _config.yml from scratch. On
// the shipped news collection that measured 1513 B -> 196 B: the 12-field
// blueprint (its labels, types, select options, required flags) collapsed into a
// bare name list, and `softDeletes: true` and `revisions: false` were gone.
// softDeletes is not cosmetics — with it gone the next delete stops going to the
// trash, and the entry file is beyond recovery. Only keys this request carries
// are replaced; everything else the collection declares is carried over.
$config = $collection->fileConfig();
$config['name'] = $title ?: ($config['name'] ?? $collection->name());
$config['template'] = $template ?: ($config['template'] ?? $collection->template());
$config['entryTemplate'] = $entryTemplate ?: ($config['entryTemplate'] ?? $collection->entryTemplate());

if (is_array($fields)) {
    $config['fields'] = $fields;
} elseif (is_string($fields)) {
    $config['fields'] = array_filter(array_map('trim', explode(',', $fields)));
}

// The trash flag is a managed value: create.php takes it since C31, and this
// endpoint now sets it when the request declares it instead of losing it when
// the request does not mention it.
if ($request->post('softDeletes', null) !== null) {
    $config['softDeletes'] = filter_var($request->post('softDeletes', false), FILTER_VALIDATE_BOOLEAN);
}

// Handle blueprint JSON for structured field schemas
if ($blueprintJson !== null && is_string($blueprintJson) && trim($blueprintJson) !== '') {
    $decoded = json_decode($blueprintJson, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $config['blueprint'] = $decoded;
    }
}

// A globals collection has to stay globals: the flag is what makes it the
// singleton, and this file is rewritten here.
if ($collection->isGlobals()) {
    $config['type'] = 'globals';
}

// The dumper is the pair of the parser that reads this file back, so the config
// survives the round trip with every key it declares. The writer this replaces
// escaped values by hand and re-emitted nested sections at fixed indents that
// parse() then misread.
$yaml = \gestalt\utils\YamlParser::dumpConfig($config);

if (!is_dir($collection->directory())) {
    mkdir($collection->directory(), 0755, true);
}

/**
 * Perform atomic write using helper.
 */
try {
    $configFile = $collection->directory() . '/_config.yml';
    
    // Use the atomic helper with exclusive lock
    if (atomicFilePutContents($configFile, $yaml, LOCK_EX) === false) {
        throw new \RuntimeException('Failed to write configuration file.');
    }

    // Invalidate cache
    $locales = config('locale.available_locales', ['en']);
    foreach ($locales as $loc) {
        cache()->forget('collection:entries:' . $name . ':' . $loc);
        cache()->forget('collection:published:' . $name . ':' . $loc);
    }
    cache()->forget('collections:list');

    echo json_encode([
        'success' => true,
        'message' => 'collection updated successfully.',
        'data' => $collection->toArray(),
    ]);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ]);
}
