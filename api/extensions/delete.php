<?php

declare(strict_types=1);

/**
 * gestalt - API Extension Delete
 *
 * Deletes a extension (removes settings AND extension files).
 * POST /api/extensions/delete
 *
 * The deletion lifecycle — slug shape, discovery, deactivate, containment,
 * backup, uninstall (settings + hook + event), recursive tree deletion,
 * retention cleanup — lives in ExtensionManager::delete() (PILLAR-07 subtask 2).
 * This endpoint keeps the URL, the gates and the rate limit, and answers with
 * the manager's status/message pair — the same wire shape as before the move.
 */

// Rate limiting constants
define('EXTENSION_DELETE_MAX_ATTEMPTS', 5);
define('EXTENSION_DELETE_WINDOW', 900); // 15 minutes in seconds

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;
use gestalt\Request;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_delete_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_DELETE_MAX_ATTEMPTS, EXTENSION_DELETE_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before deleting extensions again.',
    ]);
    exit;
}

$request = Request::create();
// Accept POST requests (frontend sends POST)
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

Csrf::require();

try {
    // Get slug from POST body (frontend sends it as form data)
    $slug = $request->post('slug', '');

    if (empty($slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Extension slug is required.']);
        exit;
    }

    // The manager owns the lifecycle now: 400 slug shape, 404 unknown slug,
    // 400 containment (the segment-comparing form, not the bare prefix),
    // 500 tree deletion — with the endpoint's messages verbatim.
    $manager = ExtensionManager::instance();
    $result = $manager->delete($slug);

    http_response_code($result['status']);
    echo json_encode(['success' => $result['success'], 'message' => $result['message']]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}