<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Updater;

/**
 * gestalt - API Update Check
 *
 * Checks for available CMS updates.
 * POST /api/update/check
 */

// Rate limiting constants
define('UPDATE_CHECK_MAX_ATTEMPTS', 10);
define('UPDATE_CHECK_WINDOW', 900); // 15 minutes in seconds

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');
Csrf::require();

// Rate limiting
$userId = session_id();
$rateKey = 'update_check_' . $userId;
if (!RateLimiter::attempt($rateKey, UPDATE_CHECK_MAX_ATTEMPTS, UPDATE_CHECK_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before checking for updates again.',
    ]);
    exit;
}

$request = Request::create();
// Only allow POST requests
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

try {
    $updater = Updater::instance();
    $result = $updater->checkForUpdates();

    echo json_encode([
        'success' => $result['success'],
        'data' => [
            'current_version' => $result['current_version'],
            'latest_version' => $result['latest_version'],
            'update_available' => $result['update_available'],
            'channel' => $result['channel'],
            'release_id' => $result['release_id'],
            'filename' => $result['filename'],
            'signing_key_id' => $result['signing_key_id'],
            'requirements' => $result['requirements'],
            'release_notes' => $result['release_notes'],
            'published_at' => $result['published_at'],
            'last_checked' => $result['last_checked'],
            'stale' => $result['stale'],
        ],
        'message' => $result['message'],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
