<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Show
 *
 * Returns a single entry from a collection.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.view');

$request = Request::create();
$collectionName = Sanitizer::slug($request->get('collection', $request->post('collection', '')));
$slug = Sanitizer::slug($request->get('slug', $request->post('slug', '')));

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

$collection = Collection::findByName($collectionName);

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
