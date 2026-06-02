<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Delete
 *
 * Deletes an entry from a collection.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('entry.delete');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = Sanitizer::slug($request->post('entryId', $request->post('_slug', '')));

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

try {
    $collection = Collection::findByName($collectionName);

    if (!$collection) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }

    // Find entry by ID (filename without extension) or slug
    $entry = $collection->entries()->findById($entryId);

    // Try finding by slug if not found by ID
    if (!$entry) {
        $entry = $collection->find($entryId);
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
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
