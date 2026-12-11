<?php

declare(strict_types=1);

/**
 * gestalt - API Extension Deactivate
 *
 * Deactivates a extension.
 * POST /api/extensions/{slug}/deactivate
 */

// Rate limiting constants
define('EXTENSION_DEACTIVATE_MAX_ATTEMPTS', 10);
define('EXTENSION_DEACTIVATE_WINDOW', 900); // 15 minutes in seconds

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;
use gestalt\Request;

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_deactivate_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_DEACTIVATE_MAX_ATTEMPTS, EXTENSION_DEACTIVATE_WINDOW)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests. Please wait before deactivating extensions again.'], 429);
}

$request = Request::create();
// Only allow POST requests
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

try {
    // Get slug from POST body (frontend sends it as form data)
    $slug = $request->post('slug');

    if (empty($slug)) {
        jsonApiResponse(['success' => false, 'message' => 'Extension slug is required.'], 400);
    }

    // Validate slug
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
        jsonApiResponse(['success' => false, 'message' => 'Invalid extension slug. Must be kebab-case.'], 400);
    }

    $manager = ExtensionManager::instance();
    $result = $manager->deactivate($slug);

    jsonApiResponse($result, $result['success'] ? 200 : 400);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
