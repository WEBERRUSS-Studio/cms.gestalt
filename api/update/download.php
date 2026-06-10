<?php

declare(strict_types=1);

/**
 * gestalt - API Update Download
 *
 * Downloads an update package.
 * POST /api/update/download
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');
Csrf::require();

$request = Request::create();
// Only allow POST requests
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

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
    $result = $updater->downloadUpdate($version);

    if ($result['success']) {
        unset($result['path']); // Don't expose internal paths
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
