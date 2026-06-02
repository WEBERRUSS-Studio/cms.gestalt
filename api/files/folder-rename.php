<?php

declare(strict_types=1);

/**
 * gestalt - API Files Folder Rename
 *
 * Rename a folder in the uploads directory.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

// Require authentication
auth::requirePermission('file.edit');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

// Validate CSRF token
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!csrf::validate($token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'invalid csrf token.']);
    exit;
}

$oldPath = trim($_POST['oldPath'] ?? '');
$newName = trim($_POST['newName'] ?? '');

// Validate paths
if ($oldPath === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'folder path is required.']);
    exit;
}

if ($newName === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'new name is required.']);
    exit;
}

if (!preg_match('/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/', $oldPath)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'invalid folder path.']);
    exit;
}

if (!preg_match('/^[a-zA-Z0-9_-]+$/', $newName)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'invalid folder name. use only letters, numbers, hyphens, and underscores.']);
    exit;
}

try {
    $realUploadDir = realpath(UPLOADS_DIR);

    $oldDir = UPLOADS_DIR . '/' . $oldPath;

    // Ensure resolved path is within uploads
    $realOldDir = realpath($oldDir);
    if ($realOldDir === false || strpos($realOldDir, $realUploadDir) !== 0) {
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
