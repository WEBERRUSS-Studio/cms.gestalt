<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ManagedMode;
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


Auth::requirePermission('admin');

// Decision 0060: managed mode refuses installation updates through the panel
// (E6); check/info/log stay readable — an update notice is not an act.
ManagedMode::requireOff();

// Rate limiting
$userId = session_id();
$rateKey = 'update_apply_' . $userId;
if (!RateLimiter::attempt($rateKey, UPDATE_APPLY_MAX_ATTEMPTS, UPDATE_APPLY_WINDOW)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests. Please wait before applying updates again.'], 429);
}

$request = Request::create();
// Only allow POST requests
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

try {
    // Parse JSON body
    $body = json_decode(file_get_contents('php://input'), true);
    $version = $body['version'] ?? null;

    if (empty($version)) {
        jsonApiResponse(['success' => false, 'message' => 'Version parameter is required.'], 400);
    }

    // Validate version format
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
        jsonApiResponse(['success' => false, 'message' => 'Invalid version format.'], 400);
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
    }

    jsonApiResponse($result, $result['success'] ? 200 : 400);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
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
