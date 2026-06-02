<?php

declare(strict_types=1);

/**
 * gestalt - API Trash List
 *
 * Returns a list of trashed entries, optionally filtered by collection.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::require();

$request = request::create();
if ($request->method() !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

$collectionName = sanitizer::slug($request->get('collection', ''));
$page = max(1, (int) $request->get('page', 1));
$limit = min(100, max(1, (int) $request->get('limit', 20)));

try {
    if ($collectionName !== '') {
        $collection = collection::findByName($collectionName);
        if (!$collection) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'collection not found.',
            ]);
            exit;
        }

        $trashed = $collection->trashed()->toArray();
    } else {
        $trashed = trashedentry::getAllTrashed();
    }

    // Apply pagination
    $total = count($trashed);
    $paginated = array_slice($trashed, ($page - 1) * $limit, $limit);

    // Convert trashed entries to array format
    $items = [];
    foreach ($paginated as $entry) {
        if ($entry instanceof trashedentry) {
            $items[] = $entry->toArray();
        } elseif ($entry instanceof entry) {
            $trashedRecord = trashedentry::find($entry->collection()->slug(), $entry->filename());
            $items[] = [
                'collectionName' => $entry->collection()->slug(),
                'filename' => $entry->filename(),
                'slug' => $entry->slug(),
                'deletedBy' => $trashedRecord ? $trashedRecord->deletedBy() : 'unknown',
                'deletedAt' => $trashedRecord ? $trashedRecord->deletedAt() : time(),
                'deletedAtFormatted' => $trashedRecord ? $trashedRecord->deletedAtFormatted() : date('Y-m-d H:i'),
            ];
        }
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'entries' => $items,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => $limit > 0 ? (int) ceil($total / $limit) : 0,
                'has_more' => ($page * $limit) < $total,
            ],
        ],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to retrieve trashed entries.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
