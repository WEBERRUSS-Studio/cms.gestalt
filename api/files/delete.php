<?php

declare(strict_types=1);

/**
 * gestalt - API Files Delete
 *
 * Deletes an uploaded file with pathvalidator security checks.
 */

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\File;
use gestalt\HookNames;
use gestalt\JsonResponse;
use gestalt\PathValidator;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('file.delete');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Validate CSRF token
Csrf::require();

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('file-delete', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$filename = validateFilename($request->post('_filename', '') ?? '');
if ($filename === null) {
    jsonApiError('Invalid filename.', 400, ['_filename' => 'The filename format is invalid.']);
    exit;
}

// Use pathvalidator for filename validation
$fileCheck = PathValidator::validateFilename($filename);
if (!$fileCheck['valid']) {
    throw new \Exception($fileCheck['message']);
}
$safeFilename = $fileCheck['sanitizedFilename'];

// Optional subdirectory: files may live in uploads/<subdir>/, the panel
// sends the directory it is currently viewing.
$subdir = trim(Sanitizer::string($request->post('_subdir', ''), 255), '/');

// Use pathvalidator for full path validation
$pathCheck = PathValidator::safeSubdirPath(UPLOADS_DIR, $subdir, $safeFilename);
if (!$pathCheck['valid']) {
    throw new \Exception($pathCheck['message']);
}
$filePath = $pathCheck['path'];

if (!file_exists($filePath)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'file not found.']);
    exit;
}

// Derived artefacts (converted/resized variants) go with the original.
ExtensionManager::instance()->dispatchEvent(HookNames::FILE_BEFORE_DELETE, [
    'file' => new File(dirname($filePath), basename($filePath)),
    'path' => $safeFilename,
]);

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
