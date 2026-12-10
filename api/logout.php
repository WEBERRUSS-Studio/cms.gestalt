<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Events;
use gestalt\HookNames;

/**
 * gestalt - API Logout
 *
 * Destroys the user session.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json');

// Validate CSRF token before allowing logout
if (!Csrf::validateRequest()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

// Dispatch logout event before destroying session
Events::dispatch(HookNames::AUTH_LOGOUT);

Auth::logout();

echo json_encode([
    'success' => true,
    'message' => 'Logged out successfully.',
    'redirect' => (defined('BASE_URL') ? BASE_URL : '') . '/panel/'
]);
