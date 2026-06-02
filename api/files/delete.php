<?php

declare(strict_types=1);

/**
 * gestalt - API Files Delete
 *
 * Deletes an uploaded file with pathvalidator security checks.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

// require authentication
Auth::requirePermission('file.delete');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// validate csrf token
Csrf::require();

$filename = Sanitizer::string($request->post('_filename', ''), 255);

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
    $fileCheck = PathValidator::validateFilename($filename);
    if (!$fileCheck['valid']) {
        throw new Exception($fileCheck['message']);
    }
    $safeFilename = $fileCheck['sanitizedFilename'];

    // Use pathvalidator for full path validation
    $pathCheck = PathValidator::safeFilePath(UPLOADS_DIR, $safeFilename);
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
