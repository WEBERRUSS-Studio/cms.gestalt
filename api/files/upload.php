<?php

declare(strict_types=1);

/**
 * gestalt - API Files Upload
 *
 * Handles file uploads with MIME type validation and path security.
 */

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Events;
use gestalt\File;
use gestalt\HookNames;
use gestalt\JsonResponse;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Str;

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('file.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Validate CSRF token
Csrf::require();

// Rate limit: 20 uploads per 60 seconds. C22: this runs before any request work.
// It used to be the last check in the file, so an over-limit request had already
// been read by finfo over the whole upload and (for .svg) parsed, sanitized and
// rewritten — the limit protected the disk write and not the CPU. It stays behind
// auth + CSRF so an off-site request cannot empty a real editor's bucket.
// What PHP has already done by this point is accept the bytes (SAPI level, see
// upload_max_filesize / the server's body limit); what stops here is the work.
if (!RateLimiter::attempt('file-upload', 20, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'No file uploaded or upload error.',
        'errors' => ['file' => $_FILES['file']['error'] ?? 'file upload failed.']
    ]);
    exit;
}

$file = $_FILES['file'];
$config = (include site_config_file())['upload'] ?? [];
$allowedExtensions = $config['allowedExtensions'] ?? ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'pdf'];
$maxFileSize = $config['maxFileSize'] ?? 10485760; // 10MB

// Validate file extension
$extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if (!in_array($extension, $allowedExtensions)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'file type not allowed.',
        'errors' => ['file' => 'Only ' . implode(', ', $allowedExtensions) . ' files are allowed.']
    ]);
    exit;
}

// Validate file size
if ($file['size'] > $maxFileSize) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'file too large.',
        'errors' => ['file' => 'Maximum file size is ' . Str::formatFileSize($maxFileSize)]
    ]);
    exit;
}

// Validate MIME type using finfo to prevent file type spoofing
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = $finfo ? finfo_file($finfo, $file['tmp_name']) : null;
finfo_close($finfo);

if ($mimeType === null || $mimeType === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to determine file type.',
        'errors' => ['file' => 'file type verification failed.']
    ]);
    exit;
}

// Define expected MIME types for each allowed extension
$allowedMimeTypes = [
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'gif'  => ['image/gif'],
    'svg'  => ['image/svg+xml', 'text/xml'],
    'webp' => ['image/webp'],
    'pdf'  => ['application/pdf'],
];

$expectedMimes = $allowedMimeTypes[$extension] ?? [];
if (!empty($expectedMimes) && !in_array($mimeType, $expectedMimes, true)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'file type mismatch. The file extension does not match its actual content.',
        'errors' => ['file' => 'Uploaded file type does not match the file extension.']
    ]);
    exit;
}

// SVG sanitization: prevent XSS via embedded JavaScript in SVG files
if ($extension === 'svg') {
    $svgContent = file_get_contents($file['tmp_name']);
    if ($svgContent === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to read uploaded file.']);
        exit;
    }

    $sanitizedSvg = Sanitizer::sanitizeSvg($svgContent);
    if ($sanitizedSvg === null) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'SVG file contains dangerous content and was rejected.',
            'errors' => ['file' => 'SVG files must not contain scripts, event handlers, or embedded HTML.']
        ]);
        exit;
    }

    // Overwrite the temp file with sanitized content before saving
    file_put_contents($file['tmp_name'], $sanitizedSvg);
}

// Create upload subdirectory if specified - validate to prevent directory traversal
$subdir = basename($request->get('subdir', $request->post('subdir', '')));
if ($subdir !== '' && !preg_match('/^[a-zA-Z0-9_-]+$/', $subdir)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid directory name']);
    exit;
}
$uploadDir = UPLOADS_DIR;

if ($subdir) {
    $uploadDir .= '/' . $subdir;
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to create upload directory.']);
            exit;
        }
    }
}

// Generate unique filename to prevent conflicts - sanitize original name
$originalName = Sanitizer::filename(pathinfo($file['name'], PATHINFO_FILENAME));
$newFilename = $originalName . '_' . bin2hex(random_bytes(4)) . '.' . $extension;

if (move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $newFilename)) {
    $fileObj = new File($uploadDir, $newFilename);
    if ($fileObj->isImage()) {
        $fileObj->generateThumbnail();
    }

    // Let extensions build derived artefacts (e.g. responsive WebP variants) from
    // the untouched original. A failing listener is contained in Events.
    ExtensionManager::instance()->dispatchEvent(HookNames::FILE_AFTER_UPLOAD, [
        'file' => $fileObj,
        'originalName' => $file['name'],
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'file uploaded successfully.',
        'data' => [
            'filename' => $newFilename,
            'originalName' => $file['name'],
            // C51: read from the stored file. `$file['size']` is the byte count PHP
            // recorded on arrival - for an .svg the sanitizer rewrote the temp file
            // above, so that number describes bytes that no longer exist - and
            // `$file['type']` is whatever the client declared. `File::size()` and
            // `File::mimeType()` stat/sniff the path the URL below points at, which
            // is what `/api/files/index.php` already reports.
            'size' => $fileObj->size(),
            'mimeType' => $fileObj->mimeType(),
            'url' => \gestalt\FileUrls::portable($subdir, $newFilename)
        ]
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to move uploaded file.'
    ]);
}
