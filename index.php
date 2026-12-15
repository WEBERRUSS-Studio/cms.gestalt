<?php

declare(strict_types=1);

use gestalt\Headers;
use gestalt\Locale;
use gestalt\ExtensionManager;
use gestalt\Request;
use gestalt\Router;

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
// The site config has one address (Decision 0016). Readers and writers use
// site_config_file(); the test suite redefines the constant to a scratch copy.
if (!defined('SITE_CONFIG_FILE')) {
    define('SITE_CONFIG_FILE', SITE_DIR . '/config.php');
}
if (!defined('SITE_MANAGED_FILE')) {
    define('SITE_MANAGED_FILE', SITE_DIR . '/managed.php');
}
if (!defined('SITE_UPDATE_TRUST_FILE')) {
    define('SITE_UPDATE_TRUST_FILE', SITE_DIR . '/update-trust.php');
}
if (!defined('PANEL_DIR')) {
    define('PANEL_DIR', BASE_PATH . '/panel');
}
if (!defined('UPLOADS_DIR')) {
    define('UPLOADS_DIR', BASE_PATH . '/uploads');
}
if (!defined('MEDIA_DIR')) {
    define('MEDIA_DIR', BASE_PATH . '/media');
}
if (!defined('CONTENT_COLLECTIONS_DIR')) {
    define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');
}
if (!defined('CONTENT_TRASH_DIR')) {
    define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');
}
if (!defined('CONTENT_REVISIONS_DIR')) {
    define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');
}
if (!defined('SITE_TEMPLATES_DIR')) {
    define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');
}
if (!defined('SITE_COMPONENTS_DIR')) {
    define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');
}

// Detect the URL base directory (e.g. '/cms-latest' when running in a subdirectory)
// Use PHP_SELF which always contains the full URL path (e.g. '/cms-latest/index.php')
// Strip /index.php prefix to handle clean URLs like /index.php/about
$phpSelf = $_SERVER['PHP_SELF'] ?? '/index.php';
// Remove /index.php and everything after it to get the base path
$phpSelf = preg_replace('#/index\.php.*$#', '', $phpSelf);
// Handle edge cases: empty string means root, "/" means root
$scriptDir = $phpSelf === '' || $phpSelf === '/' ? '' : $phpSelf;
if (!defined('BASE_URL')) {
    define('BASE_URL', ($scriptDir === '/' || $scriptDir === '\\') ? '' : rtrim($scriptDir, '/\\'));
}
unset($scriptDir);

// Configure and start session with secure cookie settings
if (session_status() === PHP_SESSION_NONE) {
    // Determine if connection is secure (including behind proxies)
    $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
        || isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https';

    $sameSite = defined('SESSION_SAMESITE') ? SESSION_SAMESITE : 'Lax';

    // Ensure the session save path is usable. Dev servers can inherit a
    // TMPDIR (e.g. from a sandboxed shell) that no longer exists; a broken
    // save path makes sessions non-persistent, which breaks CSRF token
    // validation across requests.
    $savePath = (string) ini_get('session.save_path');
    if ($savePath === '' || !is_dir($savePath) || !is_writable($savePath)) {
        $fallback = sys_get_temp_dir();
        if ($fallback !== '' && is_dir($fallback) && is_writable($fallback)) {
            ini_set('session.save_path', $fallback);
        }
    }

    // Session cookie path MUST always be '/' so that panel, API, and frontend
    // all share the same session. Using sub-paths (e.g. '/gestalt-dev') causes
    // the browser to send different cookies to different endpoints, breaking
    // authentication across requests.
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => $sameSite,
    ]);

    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    // QUALITY-76 / Decision 0088: the session layer stops speaking cache.
    // The default 'nocache' limiter emits Expires/Pragma headers that fight
    // the router's per-response-class posture — Pragma no-cache alone is the
    // HTTP/1.0 door that makes a cacheable answer uncachable. The limiter
    // shapes response headers only: session data, the shared cookie and the
    // panel's CSRF flow are untouched (the panel/API entries are separate).
    session_cache_limiter('');
    session_start();
}

// Load autoloader
require_once BASE_PATH . '/core/autoloader.php';

// Load global helper functions
require_once BASE_PATH . '/core/helpers.php';

// A site request reads the site catalog. The panel catalog exists beside it and
// is not loaded here: it holds 629 admin UI strings, the site catalog 104.
\gestalt\Translator::setScope(\gestalt\Translator::SCOPE_SITE);

// Initialize the locale system with site configuration
$localeConfig = is_file(site_config_file()) ? (include site_config_file()) : [];
Locale::init($localeConfig['locale'] ?? []);

// Load version constants
require_once BASE_PATH . '/core/version.php';

// Load application container
require_once BASE_PATH . '/core/application.php';

// Load events bootstrap (registers default gestalt event listeners)
require_once BASE_PATH . '/core/events/bootstrap.php';

// Initialize extension system (must be after events bootstrap)
require_once BASE_PATH . '/core/extensions/extension-manager.php';
ExtensionManager::instance()->discover();
ExtensionManager::instance()->loadActivated();

// Set security headers
require_once BASE_PATH . '/core/security/headers.php';
// QUALITY-76 / Decision 0088: the frontend posture — no nonce source (the
// templates ship no inline scripts) and no Cache-Control floor here; the
// router applies the page answer's cache posture where the response class
// is known. The panel and the API keep the app posture (their entries call
// security() unchanged).
Headers::security('frontend');

// Configure error reporting based on site/config.php debug flag
if (!defined('DEBUG')) {
    $cfg = file_exists(site_config_file()) ? (include site_config_file()) : [];
    define('DEBUG', is_array($cfg) && !empty($cfg['site']['debug']));
    unset($cfg);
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

// One shared handler set for both entry points (ARCH-08). api/bootstrap.php
// registers the same class; the handlers are defined exactly once.
require_once BASE_PATH . '/core/log/error-handlers.php';
\gestalt\ErrorHandlers::register();

try {
    // Create request and router instances
    $request = Request::create();
    $router = new Router($request);
    
    // Dispatch the request
    $response = $router->dispatch();
    $response->send();
    
} catch (\Throwable $e) {
    // \Throwable, not just \Exception: a render-time TypeError used to escape
    // this catch and answer as a half-sent fatal (audit 2026-12-08, F6).
    // The envelope shape (message + DEBUG-gated error/file/line) is unchanged.
    \gestalt\ErrorHandlers::respond($e);
}
