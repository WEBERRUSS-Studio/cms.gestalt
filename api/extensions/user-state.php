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

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_user_state_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_USER_STATE_MAX_ATTEMPTS, EXTENSION_USER_STATE_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before modifying extension user state again.',
    ]);
    exit;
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
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Extension slug is required.',
            ]);
            exit;
        }

        $slug = trim($slug);

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid extension slug.',
            ]);
            exit;
        }

        $extension = $manager->get($slug);

        if (!$extension) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'Extension not found.',
            ]);
            exit;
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

        echo json_encode([
            'success' => true,
            'data' => [
                'slug' => $slug,
                'multi_user' => $extension->isMultiUser(),
                'allowed_roles' => $extension->getAllowedRoles(),
                'active_for_user' => $isActiveForUser,
                'user_state' => $userState,
            ],
        ]);
        exit;
    }

    // --- POST: Set user state for a extension ---
    if ($method === 'POST') {
        Csrf::require();

        $slug = $request->post('slug', '');
        $targetUserId = $request->post('user_id', null);
        $active = $request->post('active', null);

        // Validate slug
        if (!is_string($slug) || trim($slug) === '') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Extension slug is required.',
            ]);
            exit;
        }

        $slug = trim($slug);

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid extension slug.',
            ]);
            exit;
        }

        // Validate user_id
        if ($targetUserId === null || !is_numeric($targetUserId)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'User ID is required and must be a number.',
            ]);
            exit;
        }

        $parsedUserId = (int) $targetUserId;

        // Validate active parameter
        if ($active === null) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Active parameter is required.',
            ]);
            exit;
        }

        $isActive = filter_var($active, FILTER_VALIDATE_BOOLEAN);

        // Set user state
        $result = $manager->setExtensionUserState($slug, $parsedUserId, $isActive);

        if ($result['success']) {
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => $result['message'],
                'data' => [
                    'slug' => $slug,
                    'user_id' => $parsedUserId,
                    'active' => $isActive,
                ],
            ]);
        } else {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => $result['message'],
            ]);
        }
        exit;
    }

    // Method not allowed
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use GET or POST.',
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
