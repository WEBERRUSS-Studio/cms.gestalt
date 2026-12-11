<?php

declare(strict_types=1);

/**
 * gestalt - API Files Upload
 *
 * Handles file uploads with MIME type validation and path security.
 *
 * The upload pipeline — validation order, SVG sanitization, unique naming,
 * thumbnail generation, the file-lifecycle hook — lives in
 * core/files/file-service.php (PILLAR-07). This endpoint keeps the URL and
 * every gate: auth, CSRF, the C22 rate limit and the request reading.
 */

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\FileService;
use gestalt\RateLimiter;
use gestalt\Request;

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


// Require authentication
Auth::requirePermission('file.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// Validate CSRF token
Csrf::require();

// Rate limit: 20 uploads per 60 seconds. C22: this runs before any request work.
// It used to be the last check in the file, so an over-limit request had already
// been read by finfo over the whole upload and (for .svg) parsed, sanitized and
// rewritten — the limit protected the disk write and not the CPU. It stays behind
// auth + CSRF so an off-site request cannot empty a real editor's bucket.
// What PHP has already done by this point is accept the bytes (SAPI level, see
// upload_max_filesize / the server's body limit); what stops here is the work —
// and since PILLAR-07 the work itself is the service call below, behind this
// limit. The tripwire reads this file for the first call-shaped mention of the
// delegation, so prose here names it without the call parentheses.
if (!RateLimiter::attempt('file-upload', 20, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
}

if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    jsonApiError('No file uploaded or upload error.', 400, ['file' => $_FILES['file']['error'] ?? 'file upload failed.']);
}

$file = $_FILES['file'];
$config = (include site_config_file())['upload'] ?? [];

// The subdir arrives through two channels and is basename'd here: one segment,
// so no traversal shape reaches the service (its own regex re-checks).
$subdir = basename($request->get('subdir', $request->post('subdir', '')));

$result = FileService::store(UPLOADS_DIR, $file, $subdir, $config);
jsonApiResponse($result['body'], $result['status']);