<?php

declare(strict_types=1);

use Gestalt\Headers;
use Gestalt\PluginManager;
use Gestalt\Request;
use Gestalt\Router;

/**
 * gestalt - Main entry Point
 *
 * bootstraps gestalt and dispatches the request.
 */

// Define the base path
if (!defined('BASE_PATH')) {
    define('BASE_PATH', __DIR__);
}
if (!defined('CONTENT_DIR')) {
    define('CONTENT_DIR', BASE_PATH . '/content');
}
if (!defined('SITE_DIR')) {
    define('SITE_DIR', BASE_PATH . '/site');
}
if (!defined('UPLOADS_DIR')) {
    define('UPLOADS_DIR', BASE_PATH . '/uploads');
}
if (!defined('MEDIA_DIR')) {
    define('MEDIA_DIR', BASE_PATH . '/media');
}

// Detect the URL base directory (e.g. '/cms-latest' when running in a subdirectory)
// Use PHP_SELF which always contains the full URL path (e.g. '/cms-latest/index.php')
$_scriptDir = dirname($_SERVER['PHP_SELF'] ?? '/index.php');
if (!defined('BASE_URL')) {
    define('BASE_URL', ($_scriptDir === '/' || $_scriptDir === '\\') ? '' : rtrim($_scriptDir, '/\\'));
}
unset($_scriptDir);

// Start session if not started
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

// Load autoloader
require_once BASE_PATH . '/core/autoloader.php';

// Load global helper functions
require_once BASE_PATH . '/core/helpers.php';

// Load version constants
require_once BASE_PATH . '/core/version.php';

// Load application container
require_once BASE_PATH . '/core/application.php';

// load events bootstrap (registers default gestalt event listeners)
require_once BASE_PATH . '/core/events/bootstrap.php';

// Initialize plugin system (must be after events bootstrap)
require_once BASE_PATH . '/core/plugins/plugin_manager.php';
PluginManager::instance()->discover();
PluginManager::instance()->loadActivated();

// Set security headers
require_once BASE_PATH . '/core/security/headers.php';
Headers::security();

// Configure error reporting based on site/config.php debug flag
if (!defined('DEBUG')) {
    $_cfg = file_exists(BASE_PATH . '/site/config.php') ? (include BASE_PATH . '/site/config.php') : [];
    define('DEBUG', is_array($_cfg) && !empty($_cfg['site']['debug']));
    unset($_cfg);
}
if (DEBUG) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

try {
    // Create request and router instances
    $request = Request::create();
    $router = new Router($request);
    
    // Dispatch the request
    $response = $router->dispatch();
    $response->send();
    
} catch (\Exception $e) {
    // Error handling
    http_response_code(500);
    header('Content-Type: application/json');
    
    $debug = defined('DEBUG') && DEBUG;
    
    echo json_encode([
        'success' => false,
        'message' => 'Internal server error.',
        'error' => $debug ? $e->getMessage() : null,
        'file' => $debug ? $e->getFile() : null,
        'line' => $debug ? $e->getLine() : null
    ], JSON_PRETTY_PRINT);
}
