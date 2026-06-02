<?php

declare(strict_types=1);

/**
 * gestalt - API Update Info
 *
 * Returns current CMS version information.
 * GET /api/update/info
 */

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('admin');

try {
    $updater = Updater::instance();

    echo json_encode([
        'success' => true,
        'data' => [
            'version' => $updater->currentVersion(),
            'version_code' => $updater->currentVersionCode(),
            'release_date' => defined('CMS_RELEASE_DATE') ? CMS_RELEASE_DATE : null,
            'php_version' => PHP_VERSION,
            'update_manifest_url' => defined('CMS_UPDATE_MANIFEST_URL') ? CMS_UPDATE_MANIFEST_URL : null,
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
