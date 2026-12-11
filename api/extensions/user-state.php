<?php

declare(strict_types=1);

/**
 * gestalt - API Extension User State (A/B Testing)
 *
 * Manage per-user extension activation state for multi-user extensions.
 * GET  /api/extensions/user-state?slug=extension-slug&user_id=1 — Get user state
 * POST /api/extensions/user-state — Set user state
 */

// Rate limiting constants
define('EXTENSION_USER_STATE_MAX_ATTEMPTS', 20);
define('EXTENSION_USER_STATE_WINDOW', 900); // 15 minutes in seconds

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;
use gestalt\Request;

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_user_state_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_USER_STATE_MAX_ATTEMPTS, EXTENSION_USER_STATE_WINDOW)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests. Please wait before modifying extension user state again.'], 429);
}

$request = Request::create();
$method = $request->method();
$manager = ExtensionManager::instance();

try {
    // --- GET: Return user state for a extension ---
    if ($method === 'GET') {
        $slug = $request->get('slug', '');
        $targetUserId = $request->get('user_id', null);

        if (!is_string($slug) || trim($slug) === '') {
            jsonApiResponse(['success' => false, 'message' => 'Extension slug is required.'], 400);
        }

        $slug = trim($slug);

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            jsonApiResponse(['success' => false, 'message' => 'Invalid extension slug.'], 400);
        }

        $extension = $manager->get($slug);

        if (!$extension) {
            jsonApiResponse(['success' => false, 'message' => 'Extension not found.'], 404);
        }

        // Parse user_id if provided
        $parsedUserId = null;
        if ($targetUserId !== null && is_numeric($targetUserId)) {
            $parsedUserId = (int) $targetUserId;
        }

        // Check if extension is active for the given user
        $isActiveForUser = $manager->isExtensionActiveForUser($slug, $parsedUserId);

        // Get full user state data
        $userState = $manager->getExtensionUserState($slug);

        jsonApiSuccess([
            'slug' => $slug,
            'multi_user' => $extension->isMultiUser(),
            'allowed_roles' => $extension->getAllowedRoles(),
            'active_for_user' => $isActiveForUser,
            'user_state' => $userState,
        ]);
    }

    // --- POST: Set user state for a extension ---
    if ($method === 'POST') {
        Csrf::require();

        $slug = $request->post('slug', '');
        $targetUserId = $request->post('user_id', null);
        $active = $request->post('active', null);

        // Validate slug
        if (!is_string($slug) || trim($slug) === '') {
            jsonApiResponse(['success' => false, 'message' => 'Extension slug is required.'], 400);
        }

        $slug = trim($slug);

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            jsonApiResponse(['success' => false, 'message' => 'Invalid extension slug.'], 400);
        }

        // Validate user_id
        if ($targetUserId === null || !is_numeric($targetUserId)) {
            jsonApiResponse(['success' => false, 'message' => 'User ID is required and must be a number.'], 400);
        }

        $parsedUserId = (int) $targetUserId;

        // Validate active parameter
        if ($active === null) {
            jsonApiResponse(['success' => false, 'message' => 'Active parameter is required.'], 400);
        }

        $isActive = filter_var($active, FILTER_VALIDATE_BOOLEAN);

        // Set user state
        $result = $manager->setExtensionUserState($slug, $parsedUserId, $isActive);

        // The success envelope carries message + data — a raw shape (the
        // helpers emit either the bare success+data pair or the error trio).
        if ($result['success']) {
            jsonApiResponse([
                'success' => true,
                'message' => $result['message'],
                'data' => [
                    'slug' => $slug,
                    'user_id' => $parsedUserId,
                    'active' => $isActive,
                ],
            ], 200);
        } else {
            jsonApiResponse(['success' => false, 'message' => $result['message']], 400);
        }
    }

    // Method not allowed
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed. Use GET or POST.'], 405);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
