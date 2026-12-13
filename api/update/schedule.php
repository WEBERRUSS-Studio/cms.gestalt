<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ManagedMode;
use gestalt\Updater;

/**
 * gestalt - API Scheduled Update
 *
 * Endpoint for cron jobs to check for and apply updates automatically.
 * POST /api/update/schedule
 *
 * Requires a valid API token or session authentication.
 * Body: { "apply": true } to apply updates, or just check if omitted.
 */

require_once __DIR__ . '/../bootstrap.php';


// Require admin permission
Auth::requirePermission('admin');

// Decision 0060: managed mode refuses installation updates through the panel
// (E6); check/info/log stay readable — an update notice is not an act.
ManagedMode::requireOff();

try {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $applyUpdates = isset($input['apply']) && $input['apply'] === true;

	// Require CSRF token only for mutations (apply updates)
	if ($applyUpdates) {
		Csrf::require();
	}

    $updater = Updater::instance();

    // Check for updates
    $checkResult = $updater->checkForUpdates();

    if (!$checkResult['update_available']) {
        jsonApiResponse([
            'success' => true,
            'message' => 'No updates available.',
            'data' => [
                'current_version' => $checkResult['current_version'],
                'update_available' => false,
            ],
        ]);
    }

    $latestVersion = $checkResult['latest_version'];

    if ($applyUpdates) {
        // Download and apply update
        $downloadResult = $updater->downloadUpdate($latestVersion);

        if (!$downloadResult['success']) {
            jsonApiResponse([
                'success' => false,
                'message' => 'Failed to download update: ' . $downloadResult['message'],
            ]);
        }

        $applyResult = $updater->applyUpdate($latestVersion);

        if (!$applyResult['success']) {
            jsonApiResponse([
                'success' => false,
                'message' => 'Failed to apply update: ' . $applyResult['message'],
            ]);
        }

        jsonApiResponse([
            'success' => true,
            'message' => 'Update applied successfully.',
            'data' => [
                'version' => $latestVersion,
                'backup' => $applyResult['backup'] ?? null,
            ],
        ]);
    } else {
        // Just report availability
        jsonApiResponse([
            'success' => true,
            'message' => 'Update available. Send {"apply": true} to install.',
            'data' => [
                'current_version' => $checkResult['current_version'],
                'latest_version' => $latestVersion,
                'update_available' => true,
            ],
        ]);
    }
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
