<?php

declare(strict_types=1);

/**
 * gestalt - API Extensions List
 *
 * Returns all discovered extensions with their status.
 * GET /api/extensions
 */

use gestalt\Auth;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;

// Rate limiting constants for extension endpoints
define('EXTENSION_INDEX_MAX_ATTEMPTS', 30);
define('EXTENSION_INDEX_WINDOW', 900); // 15 minutes in seconds

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_index_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_INDEX_MAX_ATTEMPTS, EXTENSION_INDEX_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before checking the extension list again.',
    ]);
    exit;
}

$manager = ExtensionManager::instance();
$extensions = $manager->getAll();

use gestalt\extensions\Rating;
$rater = new Rating();

$data = [];
foreach ($extensions as $extension) {
    $extensionData = $extension->toArray();
    $extensionData['user_rating'] = $rater->getRating($extension->slug());
    // A extension may offer a settings page (extensions/<slug>/panel.php, a real
    // file on disk — nginx constraint). The panel renders a link when set.
    $panelFile = dirname(__DIR__, 2) . '/extensions/' . $extension->slug() . '/panel.php';
    $extensionData['panel_url'] = is_file($panelFile) ? 'extensions/' . $extension->slug() . '/panel.php' : null;
    // License is declared in the extension manifest (extension.json) — surfaced for
    // the card meta line next to the author.
    $extensionData['license'] = (string) ($extension->manifest()['license'] ?? '');
    $data[] = $extensionData;
}

echo json_encode([
    'success' => true,
    'data' => [
        'extensions' => $data,
        'count' => count($data),
        'cms_version' => defined('GESTALT_VERSION') ? GESTALT_VERSION : 'unknown',
    ]
]);
