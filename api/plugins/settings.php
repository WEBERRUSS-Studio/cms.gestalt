<?php

declare(strict_types=1);

/**
 * gestalt - API Plugin Settings
 *
 * Update plugin settings.
 * POST /api/plugins/{slug}/settings
 */

// Rate limiting constants
define('PLUGIN_SETTINGS_MAX_ATTEMPTS', 10);
define('PLUGIN_SETTINGS_WINDOW', 900); // 15 minutes in seconds

use gestalt\PluginManager;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'plugin_settings_' . $userId;
if (!RateLimiter::attempt($rateKey, PLUGIN_SETTINGS_MAX_ATTEMPTS, PLUGIN_SETTINGS_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before updating plugin settings again.',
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

Csrf::require();

try {
    // Extract slug from the request path
    $path = $request->path();
    $segments = array_filter(explode('/', ltrim($path, '/')));
    // Expected: api/plugins/{slug}/settings
    if (count($segments) < 4) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Plugin slug is required.']);
        exit;
    }

    $slug = $segments[2];

    // Validate slug
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid plugin slug.']);
        exit;
    }

    // Parse JSON body
    $body = json_decode(file_get_contents('php://input'), true);

    if (!is_array($body)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid JSON body.']);
        exit;
    }

    $settings = $body['settings'] ?? [];

    if (!is_array($settings)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Settings must be an object.']);
        exit;
    }

    $manager = PluginManager::instance();

    // Verify plugin exists
    $plugin = $manager->get($slug);
    if (!$plugin) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Plugin not found.']);
        exit;
    }

    $result = $manager->updateSettings($slug, $settings);

    echo json_encode($result);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
