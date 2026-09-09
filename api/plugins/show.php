<?php

declare(strict_types=1);

/**
 * gestalt - API Plugin Details
 *
 * Returns details for a single plugin.
 * GET /api/plugins/{slug}
 */

// Rate limiting constants
define('PLUGIN_SHOW_MAX_ATTEMPTS', 30);
define('PLUGIN_SHOW_WINDOW', 900); // 15 minutes in seconds

use gestalt\PluginManager;
use gestalt\plugins\Rating;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'plugin_show_' . $userId;
if (!RateLimiter::attempt($rateKey, PLUGIN_SHOW_MAX_ATTEMPTS, PLUGIN_SHOW_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before checking plugin details again.',
    ]);
    exit;
}

try {
    $request = Request::create();
    // Extract slug from the request path
    $path = $request->path();
    $segments = array_filter(explode('/', ltrim($path, '/')));
    // Expected: api/plugins/{slug}
    if (count($segments) < 3) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Plugin slug is required.',
        ]);
        exit;
    }

    $slug = $segments[2];

    // Validate slug - must be valid kebab-case (lowercase, numbers, and hyphens)
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid plugin slug. Must be kebab-case.',
        ]);
        exit;
    }

    $manager = PluginManager::instance();
    $plugin = $manager->get($slug);

    if (!$plugin) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Plugin not found.',
        ]);
        exit;
    }

    // Calculate dependency and conflict status against currently active plugins
    $activePlugins = $manager->getActivated();
    $unmetDependencies = $plugin->checkDependencies($activePlugins);
    $conflictsFound = $plugin->checkConflicts($activePlugins);

    $data = $plugin->toArray();
    $data['dependencies_met'] = empty($unmetDependencies);
    $data['unmet_dependencies'] = $unmetDependencies;
    $data['conflicts_found'] = $conflictsFound;

    // Add user rating
    $rater = new Rating();
    $data['user_rating'] = $rater->getRating($slug);

    echo json_encode([
        'success' => true,
        'data' => $data,
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
