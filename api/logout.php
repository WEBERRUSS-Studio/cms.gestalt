<?php

declare(strict_types=1);

/**
 * gestalt - API Logout
 *
 * Destroys the user session.
 */

// bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('content-Type: application/json');

// Validate CSRF token before allowing logout
if (!csrf::validateRequest()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

// Dispatch logout event before destroying session
events::dispatch('auth.logout');

auth::logout();

echo json_encode([
    'success' => true,
    'message' => 'Logged out successfully.',
    'redirect' => (defined('BASE_URL') ? BASE_URL : '') . '/panel/'
]);
