<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Request;

/**
 * gestalt - API Cache
 *
 * Flush all cached data.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('cache.clear');

$request = Request::create();
if ($request->method() === 'DELETE' || ($request->method() === 'POST' && $request->post('_action', '') === 'flush')) {
    Csrf::require();
    cache()->flush();
    echo json_encode(['success' => true, 'message' => 'Cache cleared.']);
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
}
