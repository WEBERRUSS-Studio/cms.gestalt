<?php

declare(strict_types=1);

/**
 * gestalt - API Plugin Deactivate
 *
 * Deactivates a plugin.
 * POST /api/plugins/{slug}/deactivate
 */

use gestalt\PluginManager;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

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
    // error_log("DEACTIVATE DEBUG - Path: " . $request->path());
    // error_log("DEACTIVATE DEBUG - POST data: " . json_encode($_POST));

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
