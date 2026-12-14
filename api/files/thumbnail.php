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
 *
 * SEC-09 (assessment F12): the door is the file.view RESOURCE permission —
 * the same one api/files/index.php, usage.php and usage-index.php carry —
 * not bare login. And the cache posture of this authenticated route is
 * decided and pinned by the row: every image byte it answers carries
 * `Cache-Control: private, max-age=86400` — the browser may cache across
 * the panel session, no shared cache may ever hold session-gated content
 * (measured before the fix: `public` on the thumbnail, the bootstrap's
 * no-store leftover on the SVG and fallback branches — three postures
 * on one endpoint).
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

// Gate: the file.view permission (SEC-09) — like every sibling file endpoint.
Auth::requirePermission('file.view');

$request = Request::create();
$filename = $request->get('filename', '');

if (empty($filename)) {
    jsonApiResponse(['success' => false, 'message' => 'filename parameter is required.'], 400);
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
        jsonApiResponse(['success' => false, 'message' => 'file not found.'], 404);
    }

    if (!$file->isImage()) {
        jsonApiResponse(['success' => false, 'message' => 'file is not an image.'], 400);
    }

    // Skip thumbnail for svg (vector format)
    if ($file->extension() === 'svg') {
        // Serve the original SVG instead — same authenticated door, same posture (SEC-09).
        header('Content-Type: image/svg+xml');
        header('Cache-Control: private, max-age=86400');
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
        header('Cache-Control: private, max-age=86400'); // SEC-09: private, named — never public behind a session
        readfile($thumbPath);
    } else {
        // Fallback: serve original if thumbnail generation failed
        header('Content-Type: ' . $file->mimeType());
        header('Cache-Control: private, max-age=86400');
        readfile($file->path());
    }
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'an internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ], 500);
}
