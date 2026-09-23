<?php

declare(strict_types=1);

/**
 * gestalt - API Plugins List
 *
 * Returns all discovered plugins with their status.
 * GET /api/plugins
 */

use gestalt\Auth;
use gestalt\PluginManager;
use gestalt\RateLimiter;

// Rate limiting constants for plugin endpoints
define('PLUGIN_INDEX_MAX_ATTEMPTS', 30);
define('PLUGIN_INDEX_WINDOW', 900); // 15 minutes in seconds

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'plugin_index_' . $userId;
if (!RateLimiter::attempt($rateKey, PLUGIN_INDEX_MAX_ATTEMPTS, PLUGIN_INDEX_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before checking the plugin list again.',
    ]);
    exit;
}

$manager = PluginManager::instance();
$plugins = $manager->getAll();

use gestalt\plugins\Rating;
$rater = new Rating();

$data = [];
foreach ($plugins as $plugin) {
    $pluginData = $plugin->toArray();
    $pluginData['user_rating'] = $rater->getRating($plugin->slug());
    // A plugin may offer a settings page (plugins/<slug>/panel.php, a real
    // file on disk — nginx constraint). The panel renders a link when set.
    $panelFile = dirname(__DIR__, 2) . '/plugins/' . $plugin->slug() . '/panel.php';
    $pluginData['panel_url'] = is_file($panelFile) ? 'plugins/' . $plugin->slug() . '/panel.php' : null;
    // License is declared in the plugin manifest (plugin.json) — surfaced for
    // the card meta line next to the author.
    $pluginData['license'] = (string) ($plugin->manifest()['license'] ?? '');
    $data[] = $pluginData;
}

echo json_encode([
    'success' => true,
    'data' => [
        'plugins' => $data,
        'count' => count($data),
        'cms_version' => defined('GESTALT_VERSION') ? GESTALT_VERSION : 'unknown',
    ]
]);
