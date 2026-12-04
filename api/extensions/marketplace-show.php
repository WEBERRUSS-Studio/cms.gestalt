<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\extensions\ExtensionPlatform;
use gestalt\RateLimiter;
use gestalt\Request;

/**
 * gestalt - API Marketplace Extension Details
 *
 * Show detailed information for a specific marketplace extension.
 * GET /api/extensions/marketplace-show?slug=extension-slug
 */

// Rate limiting: 30 requests per 15 minutes
define('MARKETPLACE_SHOW_MAX_ATTEMPTS', 30);
define('MARKETPLACE_SHOW_WINDOW', 900);

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'marketplace_show_' . $userId;
if (!RateLimiter::attempt($rateKey, MARKETPLACE_SHOW_MAX_ATTEMPTS, MARKETPLACE_SHOW_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before checking extension details again.',
    ]);
    exit;
}

// Only allow GET requests
$request = Request::create();
if ($request->method() !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Check if marketplace is enabled in config
// cms.gestalt operates no extension marketplace (decision 0006), so the endpoints
// stay in the code but default to off: an installation that never touched the
// setting must not answer with a catalogue.
$marketplaceEnabled = $GLOBALS['config']['marketplace_enabled'] ?? false;
if (!$marketplaceEnabled) {
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'message' => 'The extension marketplace is currently disabled.',
    ]);
    exit;
}

// Get slug from query parameter
$slug = $request->get('slug', '');

if (empty($slug)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Extension slug is required.']);
    exit;
}

// Validate slug format
if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid extension slug.']);
    exit;
}

// Load Extension Platform class if not already aliased
if (!class_exists('ExtensionPlatform', false)) {
    class_exists('gestalt\\extensions\\ExtensionPlatform', true);
    if (class_exists('gestalt\\extensions\\ExtensionPlatform')) {
        class_alias('gestalt\\extensions\\ExtensionPlatform', 'ExtensionPlatform');
    }
}

$platform = new ExtensionPlatform();
$result = $platform->getExtensionInfo($slug);

if ($result['success']) {
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'data' => [
            'info' => $result['info'] ?? [],
            'installed' => $result['installed'] ?? false,
            'installed_version' => $result['installed_version'] ?? null,
            'needs_update' => $result['needs_update'] ?? false,
        ],
    ]);
} else {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => $result['error'] ?? 'Extension not found on the marketplace.',
    ]);
}
