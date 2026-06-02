<?php

declare(strict_types=1);

/**
 * gestalt - API Update Check
 *
 * Checks for available CMS updates.
 * POST /api/update/check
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

try {
    $updater = Updater::instance();
    $result = $updater->checkForUpdates();

    // Clear cache to force fresh check
    cache()->forget(Updater::class . '_manifest');

    echo json_encode([
        'success' => $result['success'],
        'data' => [
            'current_version' => $result['current_version'],
            'latest_version' => $result['latest_version'],
            'update_available' => $result['update_available'],
            'download_url' => $result['download_url'],
            'release_notes' => $result['release_notes'],
            'changelog_url' => $result['changelog_url'],
            'last_checked' => $result['last_checked'],
        ],
        'message' => $result['message'],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
