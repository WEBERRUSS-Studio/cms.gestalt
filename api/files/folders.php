<?php

declare(strict_types=1);

/**
 * gestalt - API Files Folders
 *
 * Create a new folder in the uploads directory.
 */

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
        // Ensure resolved path is within uploads
        $realTargetDir = realpath($targetDir);
        if ($realTargetDir === false || strpos($realTargetDir, $realUploadDir) !== 0) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'access denied.']);
            exit;
        }
    } else {
        $targetDir = UPLOADS_DIR;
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
