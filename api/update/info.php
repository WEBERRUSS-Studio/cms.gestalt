<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Updater;

/**
 * gestalt - API Update Info
 *
 * Returns current CMS version information and update status.
 * GET /api/update/info
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

try {
    $updater = Updater::instance();

    // Load site config for update notification settings
    $updateNotifications = true;
    $checkInterval = 21600; // Default: 6 hours
    if (is_file(site_config_file())) {
        $siteConfig = include site_config_file();
        if (is_array($siteConfig)) {
            $updateNotifications = $siteConfig['update_notifications'] ?? true;
            $checkInterval = (int) ($siteConfig['update_check_interval'] ?? 21600);
        }
    }

    // Check for updates using the configured interval and caching
    $updateStatus = null;
    if ($updateNotifications) {
        $updateStatus = $updater->checkForUpdatesCached($checkInterval);
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'version' => $updater->currentVersion(),
            'version_code' => $updater->currentVersionCode(),
            'release_date' => defined('CMS_RELEASE_DATE') ? CMS_RELEASE_DATE : null,
            'php_version' => PHP_VERSION,
            // Which channel this installation reads and where it comes from.
            'update_channel' => \gestalt\UpdateChannel::configuredChannel(),
            'update_platform_url' => defined('CMS_UPDATE_PLATFORM_URL') ? constant('CMS_UPDATE_PLATFORM_URL') : null,
            'update_product' => defined('CMS_UPDATE_PRODUCT_SLUG') ? constant('CMS_UPDATE_PRODUCT_SLUG') : null,
            // How many signing keys this installation trusts. 0 means the
            // self-updater will refuse every package — fail closed, by design.
            'update_trusted_keys' => array_keys(\gestalt\ArtifactVerifier::trustedKeys()),
            // Update notification fields
            'update_available' => $updateStatus['update_available'] ?? false,
            'latest_version' => $updateStatus['latest_version'] ?? null,
            'last_checked' => $updateStatus['last_checked'] ?? null,
            // Reason string when download/apply are blocked (git checkout or
            // update.enabled = false); null when self-updating is allowed.
            'self_update_blocked' => $updater->selfUpdateBlockedReason(),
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
