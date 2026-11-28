<?php

declare(strict_types=1);

/**
 * gestalt - API Files Folders
 *
 * Create a new folder in the uploads directory.
 */

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\PathValidator;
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

// Validate folder name
if ($name === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Folder name is required.']);
    exit;
}

if (!preg_match('/^[a-zA-Z0-9_-]+$/', $name)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid folder name. Use only letters, numbers, hyphens, and underscores.']);
    exit;
}

// Validate subdir path
if ($subdir !== '' && !preg_match('/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/', $subdir)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid parent directory.']);
    exit;
}

try {
    $realUploadDir = realpath(UPLOADS_DIR);
    
    // Determine target directory
    if ($subdir) {
        $targetDir = UPLOADS_DIR . '/' . $subdir;
        if (!is_dir($targetDir)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'parent directory not found.']);
            exit;
        }
        // Ensure resolved path is within uploads. The separator matters: a bare
        // prefix also matched a sibling such as "uploads-backup", so this
        // endpoint created directories outside uploads (security audit
        // 2026-11-28, finding 3).
        $realTargetDir = realpath($targetDir);
        if ($realUploadDir === false || $realTargetDir === false
            || !PathValidator::isInsideRoot($realTargetDir, $realUploadDir)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'access denied.']);
            exit;
        }
        // Create inside the VERIFIED path, not the unresolved one: a symlink in
        // uploads would otherwise send the new folder elsewhere.
        $targetDir = $realTargetDir;
    } else {
        $targetDir = realpath(UPLOADS_DIR) ?: UPLOADS_DIR;
    }

    $newFolder = $targetDir . '/' . $name;

    // Check if folder already exists
    if (is_dir($newFolder) || is_file($newFolder)) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'a file or folder with that name already exists.']);
        exit;
    }

    // Create the directory
    if (!mkdir($newFolder, 0755, true)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'failed to create folder.']);
        exit;
    }

    // Return success with folder info
    $folderPath = $subdir ? $subdir . '/' . $name : $name;
    echo json_encode([
        'success' => true,
        'message' => 'folder created successfully.',
        'data' => [
            'name' => $name,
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
