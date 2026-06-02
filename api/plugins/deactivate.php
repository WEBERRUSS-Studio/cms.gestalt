<?php

declare(strict_types=1);

/**
 * gestalt - API Plugin Deactivate
 *
 * Deactivates a plugin.
 * POST /api/plugins/{slug}/deactivate
 */

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::requirePermission('admin');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

try {
    // Extract slug from the request path
    $path = $request->path();
    $segments = array_filter(explode('/', ltrim($path, '/')));
    // Expected: api/plugins/{slug}/deactivate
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

    $manager = plugin_manager::instance();
    $result = $manager->deactivate($slug);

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
