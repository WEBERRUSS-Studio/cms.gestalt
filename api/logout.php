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


// Validate CSRF token before allowing logout
if (!Csrf::validateRequest()) {
    jsonApiResponse(['success' => false, 'message' => 'Invalid security token'], 403);
}

// Dispatch logout event before destroying session
Events::dispatch(HookNames::AUTH_LOGOUT);

Auth::logout();

jsonApiResponse([
    'success' => true,
    'message' => 'Logged out successfully.',
    'redirect' => (defined('BASE_URL') ? BASE_URL : '') . '/panel/'
]);
