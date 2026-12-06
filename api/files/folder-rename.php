<?php

declare(strict_types=1);

/**
 * gestalt - API Files Folder Rename
 *
 * Rename a folder in the uploads directory.
 *
 * The folder rules — shape checks, segment-comparing containment, the
 * derived-artefact hook — live in core/files/file-service.php (PILLAR-07).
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
Auth::requirePermission('file.edit');

$request = Request::create();
// Only allow POST requests
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Validate CSRF token
Csrf::require();

$oldPath = trim($request->post('oldPath', ''), '/');
$newName = trim($request->post('newName', ''), '/');

try {
    // Containment stays segment-comparing inside the service (security audit
    // 2026-11-28, finding 3); the catch below is the endpoint's safety net.
    $result = FileService::renameFolder(UPLOADS_DIR, $oldPath, $newName);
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