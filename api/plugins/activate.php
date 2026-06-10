<?php

declare(strict_types=1);

/**
 * gestalt - API Plugin Activate
 *
 * Activates a plugin.
 * POST /api/plugins/{slug}/activate
 */

// Rate limiting constants
define('PLUGIN_ACTIVATE_MAX_ATTEMPTS', 10);
define('PLUGIN_ACTIVATE_WINDOW', 900); // 15 minutes in seconds

use gestalt\PluginManager;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'plugin_activate_' . $userId;
if (!RateLimiter::attempt($rateKey, PLUGIN_ACTIVATE_MAX_ATTEMPTS, PLUGIN_ACTIVATE_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before activating plugins again.',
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
    // Get slug from POST body (frontend sends it as form data)
    $slug = $request->post('slug');

    // DEBUG: Log what we received
    // error_log("ACTIVATE DEBUG - Path: " . $request->path());
    // error_log("ACTIVATE DEBUG - POST data: " . json_encode($_POST));

    if (empty($slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Plugin slug is required.']);
        exit;
    }

    // Validate slug
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid plugin slug.']);
        exit;
    }

    $manager = PluginManager::instance();
    $result = $manager->activate($slug);

    if ($result['success']) {
        http_response_code(200);
    } elseif (isset($result['unmet_dependencies'])) {
        // Dependency validation failure
        http_response_code(422);
    } elseif (isset($result['conflicts'])) {
        // Conflict detection failure
        http_response_code(422);
    } else {
        http_response_code(400);
    }

    echo json_encode($result);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
