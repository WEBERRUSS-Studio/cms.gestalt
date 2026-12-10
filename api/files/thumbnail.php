<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\File;
use gestalt\PathValidator;
use gestalt\Request;

/**
 * gestalt - API Files Thumbnail
 *
 * Generates and serves a thumbnail for an uploaded image file.
 * Returns the thumbnail as a JPEG image or JSON error.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

// Require authentication
Auth::require();

$request = Request::create();
$filename = $request->get('filename', '');

if (empty($filename)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'filename parameter is required.'
    ]);
    exit;
}

try {
    // Validate filename with pathvalidator
    $fileCheck = PathValidator::validateFilename($filename);
    if (!$fileCheck['valid']) {
        throw new \Exception($fileCheck['message']);
    }
    $safeFilename = $fileCheck['sanitizedFilename'];

    // Validate file path
    $pathCheck = PathValidator::safeFilePath(UPLOADS_DIR, $safeFilename);
    if (!$pathCheck['valid']) {
        throw new \Exception($pathCheck['message']);
    }
    $filePath = $pathCheck['path'];

    // Create file object
    $file = new File(UPLOADS_DIR, $safeFilename);

    // Check if file exists and is an image
    if (!$file->exists()) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'file not found.'
        ]);
        exit;
    }

    if (!$file->isImage()) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'file is not an image.'
        ]);
        exit;
    }

    // Skip thumbnail for svg (vector format)
    if ($file->extension() === 'svg') {
        // Serve the original SVG instead
        header('Content-Type: image/svg+xml');
        readfile($file->path());
        exit;
    }

    // Generate thumbnail if it doesn't exist
    if (!$file->hasThumbnail()) {
        $file->generateThumbnail();
    }

    // Serve the thumbnail
    $thumbPath = $file->thumbnailPath();
    if (file_exists($thumbPath)) {
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=86400'); // Cache for 1 day
        readfile($thumbPath);
    } else {
        // Fallback: serve original if thumbnail generation failed
        header('Content-Type: ' . $file->mimeType());
        readfile($file->path());
    }
} catch (\Exception $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'an internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}
