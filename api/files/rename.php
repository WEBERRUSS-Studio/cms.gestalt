<?php

declare(strict_types=1);

/**
 * gestalt - API Files Rename
 *
 * Renames an uploaded file with pathvalidator security checks.
 */

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\HookNames;
use gestalt\PathValidator;
use gestalt\ExtensionManager;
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
    // Validate old filename
    $oldCheck = PathValidator::validateFilename($oldName);
    if (!$oldCheck['valid']) {
        throw new \Exception($oldCheck['message']);
    }
    $safeOldName = $oldCheck['sanitizedFilename'];

    // Validate new filename
    $newCheck = PathValidator::validateFilename($newName);
    if (!$newCheck['valid']) {
        throw new \Exception($newCheck['message']);
    }
    $safeNewName = $newCheck['sanitizedFilename'];

    // Build safe paths — inside the optional subdirectory the panel is
    // currently viewing (old and new name always stay in the same folder).
    $subdir = trim(Sanitizer::string($request->post('subdir', ''), 255), '/');

    $oldPathCheck = PathValidator::safeSubdirPath(UPLOADS_DIR, $subdir, $safeOldName);
    if (!$oldPathCheck['valid']) {
        throw new \Exception($oldPathCheck['message']);
    }
    $oldPath = $oldPathCheck['path'];

    $newPathCheck = PathValidator::safeSubdirPath(UPLOADS_DIR, $subdir, $safeNewName);
    if (!$newPathCheck['valid']) {
        throw new \Exception($newPathCheck['message']);
    }
    $newPath = $newPathCheck['path'];

    // Check if old file exists
    if (!file_exists($oldPath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'file not found.']);
        exit;
    }

    // Check if new name already exists
    if (file_exists($newPath)) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'A file with that name already exists.',
            'errors' => ['name' => 'filename already in use.']
        ]);
        exit;
    }

    // Rename file
    if (rename($oldPath, $newPath)) {
        // Re-key derived artefacts that are stored under the old basename.
        ExtensionManager::instance()->dispatchEvent(HookNames::FILE_AFTER_RENAME, [
            'oldPath' => $oldPath,
            'newPath' => $newPath,
            'oldName' => $safeOldName,
            'newName' => $safeNewName,
        ]);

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
