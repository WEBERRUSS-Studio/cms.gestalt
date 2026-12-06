<?php

declare(strict_types=1);

/**
 * gestalt - API Files Delete
 *
 * Deletes an uploaded file with pathvalidator security checks.
 *
 * The deletion — PathValidator refusals, containment, the file-lifecycle hook —
 * lives in core/files/file-service.php (PILLAR-07). This endpoint keeps the URL,
 * the gates and the request reading, and, as always, no try/catch around the
 * validator: its refusals throw through to the caller, exactly as before.
 */

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\FileService;
use gestalt\JsonResponse;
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

// Optional subdirectory: files may live in uploads/<subdir>/, the panel
// sends the directory it is currently viewing.
$subdir = trim(Sanitizer::string($request->post('_subdir', ''), 255), '/');

$result = FileService::delete(UPLOADS_DIR, $subdir, $filename);
http_response_code($result['status']);
echo json_encode($result['body']);