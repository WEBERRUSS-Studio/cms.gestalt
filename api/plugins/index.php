<?php

declare(strict_types=1);

/**
 * gestalt - API Plugins List
 *
 * Returns all discovered plugins with their status.
 * GET /api/plugins
 */

use gestalt\PluginManager;

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('admin');

try {
    $manager = PluginManager::instance();
    $plugins = $manager->getAll();

    $data = [];
    foreach ($plugins as $plugin) {
        $data[] = $plugin->toArray();
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'plugins' => $data,
            'count' => count($data),
            'cms_version' => defined('CMS_VERSION') ? CMS_VERSION : 'unknown',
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
