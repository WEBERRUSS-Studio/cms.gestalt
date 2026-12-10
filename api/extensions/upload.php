<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\extensions\ExtensionInstaller;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Response;

/**
 * gestalt - API Extension Upload (ZIP)
 *
 * POST /api/extensions/upload.php   multipart field "extension" = the extension ZIP
 *
 * Installing a ZIP writes executable code into extensions/, so the gate is
 * `admin` only (audit 2026-09-22, P1-2). Decision 0006: there is no marketplace
 * — an upload (or a manual copy into extensions/) is the install path.
 *
 * Two defects fixed 2026-11-28 (security audit, finding 8):
 *  - the CSRF call had no argument and its result was thrown away, so the gate
 *    that protects every other mutation was, here, a no-op.
 *  - the class it instantiated did not exist in this codebase, so the endpoint
 *    threw a fatal error before installing anything. The installer is
 *    gestalt\extensions\ExtensionInstaller — the local ZIP pipeline that
 *    decision 0031 §5 kept when the marketplace half was deleted.
 */

// Installation writes code into the document root: the tightest budget in the
// API (decision 0006 — ZIP upload is the one install path).
define('EXTENSION_UPLOAD_MAX_ATTEMPTS', 5);
define('EXTENSION_UPLOAD_WINDOW', 900);

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::require();
// Extension uploads write executable code into extensions/ — admin only (audit 2026-09-22, P1-2).
Auth::requirePermission('admin');

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use POST with a multipart form.',
    ]);
    exit;
}

// Csrf::require() answers 419 by itself and hands the next token back; the panel
// adopts it and replays once (panel/js/api.js).
Csrf::require();

// Rate limit after auth + CSRF — an off-site request must not be able to spend
// an admin's bucket (the C22 order rule, see tests/api/UploadRateLimitOrderTest)
// — and before any file work, because the reject must not cost the disk or CPU.
$rateKey = 'extension_upload_' . session_id();
if (!RateLimiter::attempt($rateKey, EXTENSION_UPLOAD_MAX_ATTEMPTS, EXTENSION_UPLOAD_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before uploading extensions again.',
    ]);
    exit;
}

if (!isset($_FILES['extension']) || !is_array($_FILES['extension'])) {
    Response::json(['success' => false, 'message' => 'No extension file uploaded.'])->send();
    exit;
}

$file = $_FILES['extension'];

// A failed upload can carry a partial tmp_name; the error code says what happened
// (2 = over upload_max_filesize, 1 = over post_max_size for the whole request).
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    Response::json([
        'success' => false,
        'message' => 'File upload error: ' . $file['error'],
    ])->send();
    exit;
}

if (empty($file['name']) || pathinfo((string) $file['name'], PATHINFO_EXTENSION) !== 'zip') {
    Response::json(['success' => false, 'message' => 'Only ZIP files are allowed.'])->send();
    exit;
}

// The documented guard for a path that came from a browser: installFromZip()
// opens this file, so it must be a file PHP received in this request and nothing
// the caller pointed at on disk.
if (!is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
    Response::json(['success' => false, 'message' => 'The uploaded file could not be verified.'])->send();
    exit;
}

$installer = new ExtensionInstaller();
$result = $installer->installFromZip((string) $file['tmp_name']);

// Application-level rejections (bad archive, oversized package, manifest
// invalid) stay 200 with success=false: panel/js/components/extensions.js shows
// res.message, and api.js throws on any non-2xx, which would replace the
// specific reason with a generic transport error. installFromZip()'s contract
// answers the shape below — the non-array fallback this used to carry was dead
// (ARCH-13 batch 5).
Response::json($result)->send();
