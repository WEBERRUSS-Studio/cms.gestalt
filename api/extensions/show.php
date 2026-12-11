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

use gestalt\Auth;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;
use gestalt\Request;

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_show_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_SHOW_MAX_ATTEMPTS, EXTENSION_SHOW_WINDOW)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests. Please wait before checking extension details again.'], 429);
}

try {
    $request = Request::create();
    // Extract slug from the request path
    $path = $request->path();
    $segments = array_filter(explode('/', ltrim($path, '/')));
    // Expected: api/extensions/{slug}
    if (count($segments) < 3) {
        jsonApiResponse(['success' => false, 'message' => 'Extension slug is required.'], 400);
    }

    $slug = $segments[2];

    // Validate slug - must be valid kebab-case (lowercase, numbers, and hyphens)
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
        jsonApiResponse(['success' => false, 'message' => 'Invalid extension slug. Must be kebab-case.'], 400);
    }

    $manager = ExtensionManager::instance();
    $extension = $manager->get($slug);

    if (!$extension) {
        jsonApiResponse(['success' => false, 'message' => 'Extension not found.'], 404);
    }

    // Calculate dependency and conflict status against currently active extensions
    $activeExtensions = $manager->getActivated();
    $unmetDependencies = $extension->checkDependencies($activeExtensions);
    $conflictsFound = $extension->checkConflicts($activeExtensions);

    $data = $extension->toArray();
    $data['dependencies_met'] = empty($unmetDependencies);
    $data['unmet_dependencies'] = $unmetDependencies;
    $data['conflicts_found'] = $conflictsFound;

    jsonApiSuccess($data);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
