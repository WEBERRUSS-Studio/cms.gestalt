<?php

declare(strict_types=1);

/**
 * gestalt - API Files Rename
 *
 * Renames an uploaded file with pathvalidator security checks.
 */

// bootstrap cms core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

// require authentication
auth::requirePermission('file.edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// validate csrf token
csrf::require();

$oldName = $_POST['oldName'] ?? '';
$newName = $_POST['newName'] ?? '';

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
    // validate old filename
    $oldCheck = pathvalidator::validateFilename($oldName);
    if (!$oldCheck['valid']) {
        throw new Exception($oldCheck['message']);
    }
    $safeOldName = $oldCheck['sanitizedFilename'];

    // validate new filename
    $newCheck = pathvalidator::validateFilename($newName);
    if (!$newCheck['valid']) {
        throw new Exception($newCheck['message']);
    }
    $safeNewName = $newCheck['sanitizedFilename'];

    // build safe paths
    $oldPathCheck = pathvalidator::safeFilePath(UPLOADS_DIR, $safeOldName);
    if (!$oldPathCheck['valid']) {
        throw new Exception($oldPathCheck['message']);
    }
    $oldPath = $oldPathCheck['path'];

    $newPathCheck = pathvalidator::safeFilePath(UPLOADS_DIR, $safeNewName);
    if (!$newPathCheck['valid']) {
        throw new Exception($newPathCheck['message']);
    }
    $newPath = $newPathCheck['path'];

    // check if old file exists
    if (!file_exists($oldPath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'file not found.']);
        exit;
    }

    // check if new name already exists
    if (file_exists($newPath)) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'A file with that name already exists.',
            'errors' => ['name' => 'filename already in use.']
        ]);
        exit;
    }

    // rename file
    if (rename($oldPath, $newPath)) {
        echo json_encode([
            'success' => true,
            'message' => 'file renamed successfully.',
            'data' => [
                'oldName' => $safeOldName,
                'newName' => $safeNewName
            ]
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to rename file.'
        ]);
    }
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}
