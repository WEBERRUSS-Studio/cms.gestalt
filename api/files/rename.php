<?php

declare(strict_types=1);

/**
 * gestalt - API Files Rename
 *
 * Renames an uploaded file with pathvalidator security checks.
 *
 * The rename rules — validator refusals, containment inside the current
 * subdirectory, the derived-artefact re-key hook — live in
 * core/files/file-service.php (PILLAR-07). This endpoint keeps the URL, the
 * gates and the request reading, and the catch below stays the DEBUG-aware
 * 500 the validator refusals have always landed in.
 */

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\FileService;
use gestalt\Request;
use gestalt\Sanitizer;

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('file.edit');

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Validate CSRF token
Csrf::require();

$oldName = Sanitizer::string($request->post('oldName', ''), 255);
$newName = Sanitizer::string($request->post('newName', ''), 255);

if (empty($oldName) || empty($newName)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Both oldName and newName are required.',
        'errors' => ['name' => 'Both old and new filenames are required.']
    ]);
    exit;
}

try {
    $subdir = trim(Sanitizer::string($request->post('subdir', ''), 255), '/');

    // The service throws on PathValidator refusals; this endpoint's catch
    // answers them the DEBUG-aware 500, exactly as before the move.
    $result = FileService::rename(UPLOADS_DIR, $subdir, $oldName, $newName);
    http_response_code($result['status']);
    echo json_encode($result['body']);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}