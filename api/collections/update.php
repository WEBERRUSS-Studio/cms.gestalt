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
 *
 * PILLAR-07 wave 3: the merge rules (what a save may change, what it must
 * carry over — C44) and the write are the content module's. ARCH-11
 * instalment 4 gave them the collection surface — `$collection->mergeConfig()`
 * and `$collection->saveConfig()` reach the module's own config service, so
 * this file stays the URL without naming it: gate, resource permission,
 * request reading, CSRF and rate limit, response envelope.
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

// The request values, as the transport received them. Presence matters: a
// missing softDeletes must not read as false.
$input = [
    'name' => $title,
    'template' => $template,
    'entryTemplate' => $entryTemplate,
    'fields' => $request->post('fields', null),
    'blueprint' => $request->post('blueprint', null),
];
if ($request->post('softDeletes', null) !== null) {
    $input['softDeletes'] = $request->post('softDeletes');
}

$config = $collection->mergeConfig($input);

try {
    if (!$collection->saveConfig($config)) {
        throw new \RuntimeException('Failed to write configuration file.');
    }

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