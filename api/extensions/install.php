<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\extensions\ExtensionPlatform;
use gestalt\RateLimiter;
use gestalt\Request;

/**
 * gestalt - API Extension Install (Marketplace)
 *
 * Download and install a extension from the marketplace.
 * POST /api/extensions/install  {"slug": "extension-slug", "version": "latest"}
 */

// Rate limiting: 5 requests per 15 minutes (strict — installation is expensive)
define('EXTENSION_INSTALL_MAX_ATTEMPTS', 5);
define('EXTENSION_INSTALL_WINDOW', 900);

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_install_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_INSTALL_MAX_ATTEMPTS, EXTENSION_INSTALL_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before installing extensions again.',
    ]);
    exit;
}

// Only allow POST requests
$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

Csrf::require();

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

// Parse JSON body
$body = $request->json();
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request body.']);
    exit;
}

$slug = $body['slug'] ?? '';
$version = $body['version'] ?? 'latest';

if (empty($slug)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Extension slug is required.']);
    exit;
}

// Validate slug format (kebab-case)
if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid extension slug.']);
    exit;
}

// Validate version if not "latest"
if ($version !== 'latest' && !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+/', $version)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid version format.']);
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
$result = $platform->install($slug, $version);

if ($result['success']) {
    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => $result['message'] ?? 'Extension installed successfully.',
        'data' => [
            'slug' => $result['slug'] ?? $slug,
            'version' => $result['version'] ?? null,
        ],
    ]);
} else {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => $result['error'] ?? 'Failed to install extension.',
    ]);
}
