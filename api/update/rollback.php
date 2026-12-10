<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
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

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'update_rollback_' . $userId;
if (!RateLimiter::attempt($rateKey, UPDATE_ROLLBACK_MAX_ATTEMPTS, UPDATE_ROLLBACK_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before rolling back updates again.',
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
    $updater = Updater::instance();

    // Check if any backups exist
    $backups = $updater->getBackups();

    if (empty($backups)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'No backups available for rollback.']);
        exit;
    }

    // Parse JSON body to get optional backup path
    $body = json_decode(file_get_contents('php://input'), true);
    $backupPath = $body['backup_path'] ?? null;

    if (!empty($backupPath)) {
        // Validate the provided backup path exists and is within the backups directory
        if (!is_dir($backupPath)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Specified backup does not exist.']);
            exit;
        }

        // Security: ensure the path is within the allowed backup directory
        $allowedBackupDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . '.backups' : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.backups';
        $realAllowedDir = realpath($allowedBackupDir);
        $realBackupPath = realpath($backupPath);

        if ($realAllowedDir === false || $realBackupPath === false) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid backup path.']);
            exit;
        }

        if (strpos($realBackupPath, $realAllowedDir) !== 0) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access denied. Invalid backup path.']);
            exit;
        }

        // Restore from the specified backup
        $success = $updater->restoreBackup($backupPath);

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'Rolled back successfully using specified backup.',
                'backup' => $backupPath,
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Rollback failed.']);
        }
    } else {
        // Use the latest backup (default behavior)
        $result = $updater->rollback($updater->currentVersion());

        if ($result['success']) {
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => $result['message'],
                'backup' => $backups[0],
            ]);
        } else {
            http_response_code(400);
            echo json_encode($result);
        }
    }
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
