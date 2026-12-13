<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ManagedMode;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Updater;

/**
 * gestalt — API Update Rollback
 *
 * Rolls back to a previous version using the latest backup.
 * POST /api/update/rollback
 */

// Rate limiting constants
define('UPDATE_ROLLBACK_MAX_ATTEMPTS', 3);
define('UPDATE_ROLLBACK_WINDOW', 900); // 15 minutes in seconds

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('admin');

// Decision 0060: managed mode refuses installation updates through the panel
// (E6); check/info/log stay readable — an update notice is not an act.
ManagedMode::requireOff();

// Rate limiting
$userId = session_id();
$rateKey = 'update_rollback_' . $userId;
if (!RateLimiter::attempt($rateKey, UPDATE_ROLLBACK_MAX_ATTEMPTS, UPDATE_ROLLBACK_WINDOW)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests. Please wait before rolling back updates again.'], 429);
}

$request = Request::create();

// Only allow POST requests
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

try {
    $updater = Updater::instance();

    // Check if any backups exist
    $backups = $updater->getBackups();

    if (empty($backups)) {
        jsonApiResponse(['success' => false, 'message' => 'No backups available for rollback.'], 400);
    }

    // Parse JSON body to get optional backup path
    $body = json_decode(file_get_contents('php://input'), true);
    $backupPath = $body['backup_path'] ?? null;

    if (!empty($backupPath)) {
        // Validate the provided backup path exists and is within the backups directory
        if (!is_dir($backupPath)) {
            jsonApiResponse(['success' => false, 'message' => 'Specified backup does not exist.'], 400);
        }

        // Security: ensure the path is within the allowed backup directory
        $allowedBackupDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . '.backups' : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.backups';
        $realAllowedDir = realpath($allowedBackupDir);
        $realBackupPath = realpath($backupPath);

        if ($realAllowedDir === false || $realBackupPath === false) {
            jsonApiResponse(['success' => false, 'message' => 'Invalid backup path.'], 400);
        }

        if (strpos($realBackupPath, $realAllowedDir) !== 0) {
            jsonApiResponse(['success' => false, 'message' => 'Access denied. Invalid backup path.'], 403);
        }

        // Restore from the specified backup
        $success = $updater->restoreBackup($backupPath);

        if ($success) {
            jsonApiResponse([
                'success' => true,
                'message' => 'Rolled back successfully using specified backup.',
                'backup' => $backupPath,
            ]);
        } else {
            jsonApiResponse(['success' => false, 'message' => 'Rollback failed.'], 500);
        }
    } else {
        // Use the latest backup (default behavior)
        $result = $updater->rollback($updater->currentVersion());

        if ($result['success']) {
            jsonApiResponse([
                'success' => true,
                'message' => $result['message'],
                'backup' => $backups[0],
            ]);
        } else {
            jsonApiResponse($result, 400);
        }
    }
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
