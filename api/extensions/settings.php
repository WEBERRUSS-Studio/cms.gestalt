<?php

declare(strict_types=1);

/**
 * gestalt - API Extension Settings
 *
 * Update extension settings.
 * POST /api/extensions/settings.php  — body JSON: { slug, settings }
 * (or ?slug= on the query). The old docblock spelling
 * /api/extensions/{slug}/settings named a URL no file answers — see the
 * slug-extraction comment below.
 */

// Rate limiting constants
define('EXTENSION_SETTINGS_MAX_ATTEMPTS', 10);
define('EXTENSION_SETTINGS_WINDOW', 900); // 15 minutes in seconds

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;
use gestalt\Request;

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_settings_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_SETTINGS_MAX_ATTEMPTS, EXTENSION_SETTINGS_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before updating extension settings again.',
    ]);
    exit;
}

$request = Request::create();
// Only allow POST requests
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

Csrf::require();

try {
    // Parse the JSON body; fall back to POST fields when there is no JSON
    // body. The panel sends typed JSON (postJson), but a form-encoded
    // client hits the same contract — and the CSRF layer already speaks
    // $_POST, so both transports have to be answered the same way.
    $body = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($body)) {
        $body = $_POST;
    }

    // Extract the slug from the request (body or query) — v1.3 TASK-13.
    // The docblock used to promise `POST /api/extensions/{slug}/settings`;
    // measured 2026-12-11 that URL answers 404 "API endpoint not found"
    // (no file on disk carries a slug segment — deployment rule 1: every
    // URL maps to a real file), while the file's own URL reached the code
    // and answered 400 because the old extraction demanded four path
    // segments. The endpoint was unreachable in both spellings; the slug
    // now travels with the request that is actually reachable.
    $slug = trim((string) ($body['slug'] ?? $request->get('slug', '')));

    // Validate slug
    if ($slug === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'A valid extension slug is required (body "slug" or query ?slug=).']);
        exit;
    }

    $settings = $body['settings'] ?? [];

    if (!is_array($settings)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Settings must be an object.']);
        exit;
    }

    $manager = ExtensionManager::instance();

    // Verify extension exists
    $extension = $manager->get($slug);
    if (!$extension) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Extension not found.']);
        exit;
    }

    $result = $manager->updateSettings($slug, $settings);

    // A validation refusal from the manifest schema is a bad request, not
    // a success-shaped 200 (the wire lesson of the schedule.php row).
    if (empty($result['success'])) {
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
