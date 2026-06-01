<?php

/**
 * gestalt - API cache
 *
 * Flush all cached data.
 */

// bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('content-Type: application/json');

auth::requirePermission('cache.clear');

if ($_SERVER['REQUEST_METHOD'] === 'DELETE' || ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['_action'] === 'flush')) {
    csrf::require();
    cache()->flush();
    echo json_encode(['success' => true, 'message' => 'cache cleared.']);
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
}
