<?php

declare(strict_types=1);

/**
 * gestalt - API Files Folder Delete
 *
 * Delete a folder from the uploads directory.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

// Require authentication
auth::requirePermission('file.delete');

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

$folderPath = trim($_POST['path'] ?? '');
$recursive = isset($_POST['recursive']) && $_POST['recursive'] === '1';

// Validate folder path
if ($folderPath === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'folder path is required.']);
    exit;
}

if (!preg_match('/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/', $folderPath)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'invalid folder path.']);
    exit;
}

try {
    $realUploadDir = realpath(UPLOADS_DIR);

    $targetDir = UPLOADS_DIR . '/' . $folderPath;

    // Ensure resolved path is within uploads
    $realTargetDir = realpath($targetDir);
    if ($realTargetDir === false || strpos($realTargetDir, $realUploadDir) !== 0) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'access denied.']);
        exit;
    }

    // Check if target is a directory
    if (!is_dir($targetDir)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'folder not found.']);
        exit;
    }

    // Check if folder is empty
    $files = scandir($targetDir);
    $hasContents = count($files) > 2; // More than . and ..

    if ($hasContents && !$recursive) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'folder is not empty. delete contents first or use recursive delete.']);
        exit;
    }

    if ($hasContents && $recursive) {
        // Recursive delete
        $items = array_diff($files, ['.', '..']);
        foreach ($items as $item) {
            $itemPath = $targetDir . '/' . $item;
            if (is_dir($itemPath)) {
                _recursiveDelete($itemPath);
            } else {
                unlink($itemPath);
            }
        }
    }

    // Delete the folder
    if (!rmdir($targetDir)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'failed to delete folder.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'folder deleted successfully.',
        'data' => [
            'path' => $folderPath,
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

/**
 * Recursively delete a directory and its contents.
 */
function _recursiveDelete(string $dir): void
{
    $items = scandir($dir);
    if ($items === false) return;

    $items = array_diff($items, ['.', '..']);
    foreach ($items as $item) {
        $itemPath = $dir . '/' . $item;
        if (is_dir($itemPath)) {
            _recursiveDelete($itemPath);
        } else {
            unlink($itemPath);
        }
    }
    rmdir($dir);
}
