<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Show
 *
 * Returns a single entry from a collection.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::requirePermission('entry.view');

$request = request::create();
$collectionName = sanitizer::slug($request->get('collection', $request->post('collection', '')));
$slug = sanitizer::slug($request->get('slug', $request->post('slug', '')));

if ($collectionName === '' || $slug === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name and entry slug are required.',
        'errors' => [
            'collection' => 'A collection name is required.',
            'slug' => 'An entry slug is required.',
        ],
    ]);
    exit;
}

try {
    $collection = collection::findByName($collectionName);

    if (!$collection) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }

    $entry = $collection->find($slug);

    if (!$entry) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'entry not found.',
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'collection' => $collection->toArray(),
            'entry' => $entry->toArray(),
        ]
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
