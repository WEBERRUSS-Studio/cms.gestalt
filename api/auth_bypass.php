<?php

declare(strict_types=1);

/**
 * gestalt - Auth Bypass (Dev Only)
 *
 * Bypasses authentication for local development.
 * WARNING: This endpoint is restricted to debug mode only.
 * NEVER expose this in production.
 */

require_once __DIR__ . '/../bootstrap.php';

// Hard gate: only allowed when debug is enabled
if (!defined('DEBUG') || !DEBUG) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Access denied.']);
    exit;
}

Auth::startSession();
$_SESSION['auth_user'] = [
    'username' => 'admin',
    'role' => 'admin',
    'logged_in_at' => time(),
    'last_activity' => time(),
];

header('Location: ' . (defined('BASE_URL') ? BASE_URL : '') . '/panel/');
exit;
