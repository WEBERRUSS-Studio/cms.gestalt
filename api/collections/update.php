<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\CollectionConfig;
use gestalt\Csrf;
use gestalt\ManagedMode;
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


Auth::requirePermission('collection.edit');

// Decision 0060: managed mode refuses structure acts through the panel; the
// read endpoints stay open (E4).
ManagedMode::requireOff();

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('collection-update', 30, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
}

$name     = Sanitizer::slug($request->post('name', ''));

if ($name === '') {
    jsonApiError('Collection name is required.', 400, ['name' => 'A collection name is required.']);
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $name);

$collection = Collection::findByName($name);

if (!$collection) {
    jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
}

// The request values, as the transport received them. Presence matters: a
// missing softDeletes must not read as false. The capped-string trio is the
// shared module rule — every write door routes the same cap through it, the
// door never restates it (QUALITY-100).
$input = CollectionConfig::sanitizeStrings([
    'name' => (string) $request->post('title', ''),
    'template' => (string) $request->post('template', ''),
    'entryTemplate' => (string) $request->post('entryTemplate', ''),
    'fields' => $request->post('fields', null),
    'blueprint' => $request->post('blueprint', null),
]);
if ($request->post('softDeletes', null) !== null) {
    $input['softDeletes'] = $request->post('softDeletes');
}

$config = $collection->mergeConfig($input);

try {
    if (!$collection->saveConfig($config)) {
        throw new \RuntimeException('Failed to write configuration file.');
    }

    jsonApiResponse([
        'success' => true,
        'message' => 'collection updated successfully.',
        'data' => $collection->toArray(),
    ]);

} catch (\Throwable $e) {
    jsonApiResponse([
        'success' => false,
        'message' => $e->getMessage(),
    ], 500);
}