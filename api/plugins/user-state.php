<?php

declare(strict_types=1);

/**
 * gestalt - API Plugin User State (A/B Testing)
 *
 * Manage per-user plugin activation state for multi-user plugins.
 * GET  /api/plugins/user-state?slug=plugin-slug&user_id=1 — Get user state
 * POST /api/plugins/user-state — Set user state
 */

// Rate limiting constants
define('PLUGIN_USER_STATE_MAX_ATTEMPTS', 20);
define('PLUGIN_USER_STATE_WINDOW', 900); // 15 minutes in seconds

use gestalt\PluginManager;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'plugin_user_state_' . $userId;
if (!RateLimiter::attempt($rateKey, PLUGIN_USER_STATE_MAX_ATTEMPTS, PLUGIN_USER_STATE_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before modifying plugin user state again.',
    ]);
    exit;
}

$request = Request::create();
$method = $request->method();
$manager = PluginManager::instance();

try {
    // --- GET: Return user state for a plugin ---
    if ($method === 'GET') {
        $slug = $request->get('slug', '');
        $targetUserId = $request->get('user_id', null);

        if (!is_string($slug) || trim($slug) === '') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Plugin slug is required.',
            ]);
            exit;
        }

        $slug = trim($slug);

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid plugin slug.',
            ]);
            exit;
        }

        $plugin = $manager->get($slug);

        if (!$plugin) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'Plugin not found.',
            ]);
            exit;
        }

        // Parse user_id if provided
        $parsedUserId = null;
        if ($targetUserId !== null && is_numeric($targetUserId)) {
            $parsedUserId = (int) $targetUserId;
        }

        // Check if plugin is active for the given user
        $isActiveForUser = $manager->isPluginActiveForUser($slug, $parsedUserId);

        // Get full user state data
        $userState = $manager->getPluginUserState($slug);

        echo json_encode([
            'success' => true,
            'data' => [
                'slug' => $slug,
                'multi_user' => $plugin->isMultiUser(),
                'allowed_roles' => $plugin->getAllowedRoles(),
                'active_for_user' => $isActiveForUser,
                'user_state' => $userState,
            ],
        ]);
        exit;
    }

    // --- POST: Set user state for a plugin ---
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
                'message' => 'Plugin slug is required.',
            ]);
            exit;
        }

        $slug = trim($slug);

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid plugin slug.',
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
        $result = $manager->setPluginUserState($slug, $parsedUserId, $isActive);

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
