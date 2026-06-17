<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Delete
 *
 * Deletes an entry from a collection.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.delete');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// api.delete() prefixes all field names with '_'
$collectionName = Sanitizer::slug($request->post('_collection', $request->post('collection', '')));
$entryId = validateEntryId($request->post('_entryId', $request->post('_slug', $request->post('entryId', '')) ?? '') ?? '');
if ($entryId === null) {
    jsonApiError('Invalid entry ID.', 400, ['entryId' => 'The entry ID format is invalid.']);
    exit;
}
$locale = $request->post('_locale', $request->post('locale', null)) ?: null;

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

if ($entryId === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'entry ID is required.',
        'errors' => ['entryId' => 'An entry ID is required.'],
    ]);
    exit;
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $collectionName);

// Rate limit: 30 attempts per 60 seconds (destructive operations are more sensitive)
if (!RateLimiter::attempt('entry-delete', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$collection = Collection::findByName($collectionName);

if (!$collection) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Collection not found.',
    ]);
    exit;
}

// Find entry by ID (filename without extension) or slug
// Use locale-aware lookup so the correct locale file is deleted
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
    $entry = $entries->findByBaseId($entryId);
    if (!$entry) {
        $entry = $entries->findBySlug($entryId);
    }
} else {
    $entry = $collection->entries()->findById($entryId);
    if (!$entry) {
        $entry = $collection->find($entryId);
    }
}

if (!$entry) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'entry not found.',
    ]);
    exit;
}

$entry->delete();

// Dispatch event
Events::dispatch('entry.deleted', $entry);

echo json_encode([
    'success' => true,
    'message' => 'entry deleted successfully.',
]);
