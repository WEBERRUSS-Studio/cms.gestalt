<?php

declare(strict_types=1);

/**
 * gestalt - API Plugin Details
 *
 * Returns details for a single plugin.
 * GET /api/plugins/{slug}
 */

use gestalt\PluginManager;

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('admin');

try {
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

    // Validate slug - only allow alphanumeric, hyphens, underscores
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid plugin slug.',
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

    echo json_encode([
        'success' => true,
        'data' => $plugin->toArray(),
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
