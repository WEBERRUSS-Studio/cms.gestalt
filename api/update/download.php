<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ManagedMode;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Updater;

/**
 * gestalt - API Update Download
 *
 * Downloads an update package.
 * POST /api/update/download
 */

// Rate limiting constants
define('UPDATE_DOWNLOAD_MAX_ATTEMPTS', 5);
define('UPDATE_DOWNLOAD_WINDOW', 900); // 15 minutes in seconds

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('admin');

// Decision 0060: managed mode refuses installation updates through the panel
// (E6); check/info/log stay readable — an update notice is not an act.
ManagedMode::requireOff();

// Rate limiting
$userId = session_id();
$rateKey = 'update_download_' . $userId;
if (!RateLimiter::attempt($rateKey, UPDATE_DOWNLOAD_MAX_ATTEMPTS, UPDATE_DOWNLOAD_WINDOW)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests. Please wait before downloading updates again.'], 429);
}

Csrf::require();

$request = Request::create();
// Only allow POST requests
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

try {
    // Parse JSON body
    $body = json_decode(file_get_contents('php://input'), true);
    $version = $body['version'] ?? null;

    if (empty($version)) {
        jsonApiResponse(['success' => false, 'message' => 'Version parameter is required.'], 400);
    }

    // Validate version format
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
        jsonApiResponse(['success' => false, 'message' => 'Invalid version format.'], 400);
    }

    $updater = Updater::instance();
    $result = $updater->downloadUpdate($version);

    if ($result['success']) {
        unset($result['path']); // Don't expose internal paths
    }

    jsonApiResponse($result);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
