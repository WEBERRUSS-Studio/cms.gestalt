<?php

declare(strict_types=1);

/**
 * gestalt - API Files Folders
 *
 * Create a new folder in the uploads directory.
 *
 * The folder rules — name and parent shape, containment, the verified-path
 * creation — live in core/files/file-service.php (PILLAR-07). This endpoint
 * keeps the URL, the gates and the request reading.
 */

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\FileService;
use gestalt\Request;
use gestalt\Sanitizer;

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('file.create');

$request = Request::create();
// Only allow POST requests
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Validate CSRF token
Csrf::require();

$name = Sanitizer::string($request->post('name', ''), 255);
$subdir = trim($request->post('subdir', ''), '/');

try {
    $result = FileService::makeFolder(UPLOADS_DIR, $subdir, $name);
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