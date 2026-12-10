<?php

declare(strict_types=1);

/**
 * gestalt - API Extension Activate
 *
 * Activates a extension.
 * POST /api/extensions/{slug}/activate
 */

// Rate limiting constants
define('EXTENSION_ACTIVATE_MAX_ATTEMPTS', 10);
define('EXTENSION_ACTIVATE_WINDOW', 900); // 15 minutes in seconds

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
$rateKey = 'extension_activate_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_ACTIVATE_MAX_ATTEMPTS, EXTENSION_ACTIVATE_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before activating extensions again.',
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

    if (empty($slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Extension slug is required.']);
        exit;
    }

    // Validate slug
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid extension slug. Must be kebab-case.']);
        exit;
    }

    $manager = ExtensionManager::instance();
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
