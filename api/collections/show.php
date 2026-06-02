<?php

declare(strict_types=1);

/**
 * gestalt - API Collections Show
 *
 * Returns a single collection with its entries.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

// Require authentication
auth::requirePermission('collection.view');

$request = request::create();
$name = sanitizer::slug($request->get('name', $request->post('name', '')));

if ($name === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['name' => 'A collection name is required.']
    ]);
    exit;
}

try {
    $collection = collection::findByName($name);

    if (!$collection) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }

    $entries = $collection->entries();
    $total = count($entries);

    echo json_encode([
        'success' => true,
        'data' => [
            'collection' => $collection->toArray(),
            'entries' => $entries->toArrayData(),
            'pagination' => ['current_page' => 1, 'per_page' => 100, 'total' => $total, 'total_pages' => ceil($total / 100), 'has_more' => false, 'has_prev' => false],
            'blueprint' => $collection->blueprint()->export(),
            'formSchema' => $collection->blueprint()->formSchema(),
        ]
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}
