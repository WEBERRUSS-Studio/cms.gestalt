<?php

declare(strict_types=1);

/**
 * gestalt - API Extension Settings
 *
 * Update extension settings.
 * POST /api/extensions/{slug}/settings
 */

// Rate limiting constants
define('EXTENSION_SETTINGS_MAX_ATTEMPTS', 10);
define('EXTENSION_SETTINGS_WINDOW', 900); // 15 minutes in seconds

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
$rateKey = 'extension_settings_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_SETTINGS_MAX_ATTEMPTS, EXTENSION_SETTINGS_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before updating extension settings again.',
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
    // Expected: api/extensions/{slug}/settings
    if (count($segments) < 4) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Extension slug is required.']);
        exit;
    }

    $slug = $segments[2];

    // Validate slug
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid extension slug.']);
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

    $manager = ExtensionManager::instance();

    // Verify extension exists
    $extension = $manager->get($slug);
    if (!$extension) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Extension not found.']);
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
