<?php

declare(strict_types=1);

/**
 * gestalt - API Collections Delete
 *
 * Deletes a collection and all its entries.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::requirePermission('collection.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

csrf::require();

$name = trim($_POST['name'] ?? '');

if ($name === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['name' => 'collection name is required.'],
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

    $collection->delete();

    // Invalidate cache
    cache()->forget('collection:entries:' . $name);
    cache()->forget('collection:published:' . $name);
    cache()->forget('collections:list');

    echo json_encode([
        'success' => true,
        'message' => 'collection deleted successfully.',
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
