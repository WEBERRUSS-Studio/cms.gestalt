<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Updater;

/**
 * gestalt - API Update Log
 *
 * Returns the update history log.
 * GET /api/update/log
 */

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('admin');

try {
    $updater = Updater::instance();
    $log = $updater->getUpdateLog();
    $backups = $updater->getBackups();

    jsonApiSuccess([
        'updates' => $log,
        'backups' => $backups,
    ]);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
