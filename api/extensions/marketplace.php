<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\extensions\ExtensionPlatform;
use gestalt\RateLimiter;
use gestalt\Request;

/**
 * gestalt - API Marketplace Search
 *
 * Browse or search available extensions on the marketplace.
 * GET /api/extensions/marketplace?q=searchterm&page=1&per_page=20
 */

// Rate limiting: 30 requests per 15 minutes
define('MARKETPLACE_SEARCH_MAX_ATTEMPTS', 30);
define('MARKETPLACE_SEARCH_WINDOW', 900);

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'marketplace_search_' . $userId;
if (!RateLimiter::attempt($rateKey, MARKETPLACE_SEARCH_MAX_ATTEMPTS, MARKETPLACE_SEARCH_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before searching the marketplace again.',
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

// Load Extension Platform class if not already aliased
if (!class_exists('ExtensionPlatform', false)) {
    class_exists('gestalt\\extensions\\ExtensionPlatform', true);
    if (class_exists('gestalt\\extensions\\ExtensionPlatform')) {
        class_alias('gestalt\\extensions\\ExtensionPlatform', 'ExtensionPlatform');
    }
}

$query = $request->get('q', '');
$page = max(1, (int) $request->get('page', 1));
$perPage = min(max(1, (int) $request->get('per_page', 20)), 100);

$platform = new ExtensionPlatform();
$result = $platform->search($query, $page, $perPage);

if ($result['success']) {
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'extensions' => $result['extensions'] ?? [],
        'total' => $result['total'] ?? 0,
        'page' => $result['page'] ?? $page,
        'per_page' => $result['per_page'] ?? $perPage,
    ]);
} else {
    http_response_code(502);
    echo json_encode([
        'success' => false,
        'message' => $result['error'] ?? 'Failed to search the marketplace.',
    ]);
}
