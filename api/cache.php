<?php

declare(strict_types=1);

/**
 * gestalt - API cache
 *
 * Flush all cached data.
 */

// bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('cache.clear');

$request = Request::create();
if ($request->method() === 'DELETE' || ($request->method() === 'POST' && $request->post('_action', '') === 'flush')) {
    Csrf::require();
    cache()->flush();
    echo json_encode(['success' => true, 'message' => 'cache cleared.']);
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
}
