<?php

declare(strict_types=1);

/**
 * gestalt - API Update Apply
 *
 * Applies a downloaded update.
 * POST /api/update/apply
 */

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
    // Parse JSON body
    $body = json_decode(file_get_contents('php://input'), true);
    $version = $body['version'] ?? null;

    if (empty($version)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Version parameter is required.']);
        exit;
    }

    // Validate version format
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid version format.']);
        exit;
    }

    $updater = Updater::instance();
    $result = $updater->applyUpdate($version);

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
