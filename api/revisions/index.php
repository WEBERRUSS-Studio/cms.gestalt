<?php

declare(strict_types=1);

/**
 * gestalt - API Revisions List
 *
 * Returns all revisions for a specific entry in a collection.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::require();

$request = Request::create();
if ($request->method() !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

$collectionName = Sanitizer::slug($request->get('collection', ''));
$slug = Sanitizer::slug($request->get('slug', $request->get('_slug', '')));

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

if ($slug === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'entry slug is required.',
        'errors' => ['slug' => 'An entry slug is required.'],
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

    // Check if revisions are enabled for this collection
    if (!$collection->revisionsEnabled()) {
        echo json_encode([
            'success' => true,
            'data' => [
                'revisions' => [],
                'count' => 0,
                'enabled' => false,
            ],
        ]);
        exit;
    }

    // Get revision history
    $revisions = Revision::getHistory($collection, $slug);
    $revisionData = [];

    foreach ($revisions as $revision) {
        $revisionData[] = [
            'version' => $revision->version(),
            'changedBy' => $revision->changedBy(),
            'changeSummary' => $revision->changeSummary(),
            'createdAt' => $revision->createdAt(),
            'createdAtFormatted' => $revision->createdAtFormatted('Y-m-d H:i:s'),
            'fieldCount' => count($revision->fields()),
        ];
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'revisions' => $revisionData,
            'count' => count($revisionData),
            'enabled' => true,
        ],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to retrieve revision history.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
