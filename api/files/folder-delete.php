<?php

declare(strict_types=1);

/**
 * gestalt - API Files Folder Delete
 *
 * Delete a folder from the uploads directory.
 *
 * The folder rules — shape checks, segment-comparing containment, the empty
 * check, the recursion — live in core/files/file-service.php (PILLAR-07).
 * This endpoint keeps the URL, the gates and the request reading.
 */

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\FileService;
use gestalt\Request;

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('file.delete');

$request = Request::create();
// Only allow POST requests
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Validate CSRF token
Csrf::require();

$folderPath = trim($request->post('path', ''), '/');
$recursive = $request->post('recursive', '0') === '1';

try {
    // Containment stays segment-comparing inside the service (security audit
    // 2026-11-28, finding 3 — the recursive delete is what the bare prefix
    // once put at risk); the catch below is the endpoint's safety net.
    $result = FileService::deleteFolder(UPLOADS_DIR, $folderPath, $recursive);
    http_response_code($result['status']);
    echo json_encode($result['body']);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'an internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}