<?php

declare(strict_types=1);

/**
 * gestalt - API Update Log
 *
 * Returns the update history log.
 * GET /api/update/log
 */

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('admin');

try {
    $updater = Updater::instance();
    $log = $updater->getUpdateLog();
    $backups = $updater->getBackups();

    echo json_encode([
        'success' => true,
        'data' => [
            'updates' => $log,
            'backups' => count($backups),
        ]
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
