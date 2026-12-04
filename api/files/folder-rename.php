<?php

declare(strict_types=1);

/**
 * gestalt - API Files Folder Rename
 *
 * Rename a folder in the uploads directory.
 */

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\HookNames;
use gestalt\ExtensionManager;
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

// Validate paths
if ($oldPath === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Folder path is required.']);
    exit;
}

if ($newName === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'New name is required.']);
    exit;
}

if (!preg_match('/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/', $oldPath)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid folder path.']);
    exit;
}

if (!preg_match('/^[a-zA-Z0-9_-]+$/', $newName)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid folder name. Use only letters, numbers, hyphens, and underscores.']);
    exit;
}

try {
    $realUploadDir = realpath(UPLOADS_DIR);

    $oldDir = UPLOADS_DIR . '/' . $oldPath;

    // Ensure resolved path is within uploads. The separator is what keeps a
    // sibling named uploads-backup out of reach (see folder-delete.php,
    // security audit 2026-11-28, finding 3).
    $realOldDir = realpath($oldDir);
    if ($realUploadDir === false || $realOldDir === false
        || !PathValidator::isInsideRoot($realOldDir, $realUploadDir)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'access denied.']);
        exit;
    }

    // Check if source folder exists
    if (!is_dir($oldDir)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'folder not found.']);
        exit;
    }

    // Build new path: replace last segment with new name
    $parts = explode('/', $oldPath);
    $parts[count($parts) - 1] = $newName;
    $newPath = implode('/', $parts);
    $newDir = UPLOADS_DIR . '/' . $newPath;

    // Check if destination already exists
    if (is_dir($newDir) || is_file($newDir)) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'a file or folder with that name already exists.']);
        exit;
    }

    // Rename the folder
    if (!rename($oldDir, $newDir)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'failed to rename folder.']);
        exit;
    }

    // Derived artefacts stored outside the folder must follow it.
    ExtensionManager::instance()->dispatchEvent(HookNames::FILE_FOLDER_RENAMED, [
        'oldPath' => $oldPath,
        'newPath' => $newPath,
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'folder renamed successfully.',
        'data' => [
            'oldPath' => $oldPath,
            'newPath' => $newPath,
            'name' => $newName,
        ]
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'an internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}
