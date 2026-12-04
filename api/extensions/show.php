<?php

declare(strict_types=1);

/**
 * gestalt - API Extension Details
 *
 * Returns details for a single extension.
 * GET /api/extensions/{slug}
 */

// Rate limiting constants
define('EXTENSION_SHOW_MAX_ATTEMPTS', 30);
define('EXTENSION_SHOW_WINDOW', 900); // 15 minutes in seconds

use gestalt\ExtensionManager;
use gestalt\extensions\Rating;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_show_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_SHOW_MAX_ATTEMPTS, EXTENSION_SHOW_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before checking extension details again.',
    ]);
    exit;
}

try {
    $request = Request::create();
    // Extract slug from the request path
    $path = $request->path();
    $segments = array_filter(explode('/', ltrim($path, '/')));
    // Expected: api/extensions/{slug}
    if (count($segments) < 3) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Extension slug is required.',
        ]);
        exit;
    }

    $slug = $segments[2];

    // Validate slug - must be valid kebab-case (lowercase, numbers, and hyphens)
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid extension slug. Must be kebab-case.',
        ]);
        exit;
    }

    $manager = ExtensionManager::instance();
    $extension = $manager->get($slug);

    if (!$extension) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Extension not found.',
        ]);
        exit;
    }

    // Calculate dependency and conflict status against currently active extensions
    $activeExtensions = $manager->getActivated();
    $unmetDependencies = $extension->checkDependencies($activeExtensions);
    $conflictsFound = $extension->checkConflicts($activeExtensions);

    $data = $extension->toArray();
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
