<?php

declare(strict_types=1);

/**
 * gestalt - API Files Delete
 *
 * Deletes an uploaded file with pathvalidator security checks.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

// Require authentication
auth::requirePermission('file.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Validate CSRF token
csrf::require();

$filename = $_POST['_filename'] ?? '';

if (empty($filename)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Filename is required.',
        'errors'  => ['_filename' => 'The filename field is required.']
    ]);
    exit;
}

try {
    // Use pathvalidator for filename validation
    $fileCheck = pathvalidator::validateFilename($filename);
    if (!$fileCheck['valid']) {
        throw new Exception($fileCheck['message']);
    }
    $safeFilename = $fileCheck['sanitizedFilename'];

    // Use pathvalidator for full path validation
    $pathCheck = pathvalidator::safeFilePath(UPLOADS_DIR, $safeFilename);
    if (!$pathCheck['valid']) {
        throw new Exception($pathCheck['message']);
    }
    $filePath = $pathCheck['path'];
    
    if (!file_exists($filePath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'file not found.']);
        exit;
    }
    
    if (unlink($filePath)) {
        echo json_encode([
            'success' => true,
            'message' => 'file deleted successfully.'
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to delete file.'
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
