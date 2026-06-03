<?php

declare(strict_types=1);

/**
 * gestalt - API Plugins List
 *
 * Returns all discovered plugins with their status.
 * GET /api/plugins
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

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
        'cms_version' => defined('GESTALT_VERSION') ? GESTALT_VERSION : 'unknown',
    ]
]);
