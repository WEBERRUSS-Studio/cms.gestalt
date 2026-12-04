<?php

declare(strict_types=1);

/**
 * gestalt - API Files Folder Delete
 *
 * Delete a folder from the uploads directory.
 */

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\HookNames;
use gestalt\PathValidator;
use gestalt\ExtensionManager;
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

// Validate folder path
if ($folderPath === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Folder path is required.']);
    exit;
}

if (!preg_match('/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/', $folderPath)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid folder path.']);
    exit;
}

try {
    $realUploadDir = realpath(UPLOADS_DIR);

    $targetDir = UPLOADS_DIR . '/' . $folderPath;

    // Ensure resolved path is within uploads. The comparison needs the
    // separator: a bare prefix also matches a sibling directory such as
    // uploads-backup, which let this endpoint recursive-delete a tree outside
    // uploads (security audit 2026-11-28, finding 3).
    $realTargetDir = realpath($targetDir);
    if ($realUploadDir === false || $realTargetDir === false
        || !PathValidator::isInsideRoot($realTargetDir, $realUploadDir)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Access denied.']);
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

    // Derived artefacts of the deleted files live outside the folder tree.
    ExtensionManager::instance()->dispatchEvent(HookNames::FILE_FOLDER_DELETED, [
        'path' => $folderPath,
    ]);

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
