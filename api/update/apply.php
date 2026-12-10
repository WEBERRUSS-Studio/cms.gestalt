<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Updater;

/**
 * gestalt - API Update Apply
 *
 * Applies a downloaded update.
 * POST /api/update/apply
 */

// Rate limiting constants
define('UPDATE_APPLY_MAX_ATTEMPTS', 3);
define('UPDATE_APPLY_WINDOW', 900); // 15 minutes in seconds

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'update_apply_' . $userId;
if (!RateLimiter::attempt($rateKey, UPDATE_APPLY_MAX_ATTEMPTS, UPDATE_APPLY_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before applying updates again.',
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
        // Clean up old update backups after successful update
        $cleanupResult = cleanupUpdateBackups();
        if (!empty($cleanupResult['errors'])) {
            // applyUpdate()'s shape carries no 'warnings' key, so the merge's
            // left side was always [] — the assignment is the whole story
            // (ARCH-13 batch 5).
            $result['warnings'] = ['Backup cleanup encountered some errors. Check logs for details.'];
        }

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

/**
 * Clean up old update backups using configured retention policy.
 *
 * @return array{deleted: array<int, string>, kept: array<int, string>, errors: array<int, string>}
 */
function cleanupUpdateBackups(): array
{
    $backupDir = defined('BASE_PATH')
        ? BASE_PATH . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'updates'
        : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'updates';

    // Load retention config from site config
    $maxCount = 10;
    $maxAgeDays = 30;

    if (is_file(site_config_file())) {
        $siteConfig = include site_config_file();
        if (is_array($siteConfig) && isset($siteConfig['backup_retention'])) {
            $maxCount = (int) ($siteConfig['backup_retention']['max_count'] ?? 10);
            $maxAgeDays = (int) ($siteConfig['backup_retention']['max_age_days'] ?? 30);
        }
    }

    return \gestalt\BackupCleanup::cleanupBackups($backupDir, $maxCount, $maxAgeDays);
}
