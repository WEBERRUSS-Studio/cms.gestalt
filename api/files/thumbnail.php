<?php

declare(strict_types=1);

/**
 * gestalt - API Files Thumbnail
 *
 * Generates and serves a thumbnail for an uploaded image file.
 * Returns the thumbnail as a JPEG image or JSON error.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

// Require authentication
Auth::require();

$request = Request::create();
$filename = $request->get('filename', '');

if (empty($filename)) {
    http_response_code(400);
    header('content-Type: Application/json');
    echo json_encode([
        'success' => false,
        'message' => 'filename parameter is required.'
    ]);
    exit;
}

try {
    // validate filename with pathvalidator
    $fileCheck = PathValidator::validateFilename($filename);
    if (!$fileCheck['valid']) {
        throw new Exception($fileCheck['message']);
    }
    $safeFilename = $fileCheck['sanitizedFilename'];

    // validate file path
    $pathCheck = PathValidator::safeFilePath(UPLOADS_DIR, $safeFilename);
    if (!$pathCheck['valid']) {
        throw new Exception($pathCheck['message']);
    }
    $filePath = $pathCheck['path'];

    // create file object
    $file = new File(UPLOADS_DIR, $safeFilename);

    // check if file exists and is an image
    if (!$file->exists()) {
        http_response_code(404);
        header('content-Type: Application/json');
        echo json_encode([
            'success' => false,
            'message' => 'file not found.'
        ]);
        exit;
    }

    if (!$file->isImage()) {
        http_response_code(400);
        header('content-Type: Application/json');
        echo json_encode([
            'success' => false,
            'message' => 'file is not an image.'
        ]);
        exit;
    }

    // skip thumbnail for svg (vector format)
    if ($file->extension() === 'svg') {
        // serve the original svg instead
        header('content-Type: image/svg+xml');
        readfile($file->path());
        exit;
    }

    // generate thumbnail if it doesn't exist
    if (!$file->hasThumbnail()) {
        $file->generateThumbnail();
    }

    // serve the thumbnail
    $thumbPath = $file->thumbnailPath();
    if (file_exists($thumbPath)) {
        header('content-Type: image/jpeg');
        header('cache-control: public, max-age=86400'); // cache for 1 day
        readfile($thumbPath);
    } else {
        // fallback: serve original if thumbnail generation failed
        header('content-Type: ' . $file->mimeType());
        readfile($file->path());
    }
} catch (\Exception $e) {
    http_response_code(500);
    header('content-Type: Application/json');
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'an internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}
