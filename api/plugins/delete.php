<?php

declare(strict_types=1);

/**
 * gestalt - API Plugin Uninstall
 *
 * Uninstalls a plugin (removes settings, does not delete files).
 * DELETE /api/plugins/{slug}
 */

use gestalt\PluginManager;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

$request = Request::create();
// Only allow DELETE requests
if ($request->method() !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

Csrf::require();

try {
    // Extract slug from the request path
    $path = $request->path();
    $segments = array_filter(explode('/', ltrim($path, '/')));
    // Expected: api/plugins/{slug}
    if (count($segments) < 3) {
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

    $manager = PluginManager::instance();
    $result = $manager->uninstall($slug);

    if ($result['success']) {
        http_response_code(200);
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
