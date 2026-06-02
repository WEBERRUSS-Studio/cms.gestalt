<?php

declare(strict_types=1);

use gestalt\Arr;
use gestalt\Auth;
use gestalt\Cache;
use gestalt\Collection;
use gestalt\Content;
use gestalt\Csrf;
use gestalt\Entry;
use gestalt\EntryList;
use gestalt\Events;
use gestalt\Field;
use gestalt\File;
use gestalt\Headers;
use gestalt\Html;
use gestalt\Log;
use gestalt\Page;
use gestalt\PageList;
use gestalt\PathValidator;
use gestalt\Plugin;
use gestalt\PluginManager;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Response;
use gestalt\Revision;
use gestalt\Router;
use gestalt\Sanitizer;
use gestalt\Search;
use gestalt\SearchResults;
use gestalt\Site;
use gestalt\TrashedEntry;
use gestalt\Updater;
use gestalt\Validator;

/**
 * gestalt - API Bootstrap
 *
 * Common bootstrap for all API endpoints.
 * Defines constants, starts session, and loads the autoloader.
 */

// Define base path if not already defined
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

// Use PHP_SELF for reliable URL path detection
$_scriptDir = dirname($_SERVER['PHP_SELF'] ?? '/api/bootstrap.php');
if (!defined('BASE_URL')) {
    define('BASE_URL', ($_scriptDir === '/' || $_scriptDir === '\\') ? '' : rtrim($_scriptDir, '/\\'));
}
unset($_scriptDir);

// Define required directories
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

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

// Load autoloader and helpers
require_once BASE_PATH . '/core/autoloader.php';
require_once BASE_PATH . '/core/helpers.php';

// Global error handler for API endpoints: catch PHP errors and convert to JSON
// This prevents empty responses when display_errors is off and a fatal error occurs.
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) {
    // Ignore suppressed errors (@) — PHP 8+ no longer sets error_reporting() to 0
    if (!(error_reporting() & $errno)) return false;

    $levelName = match (true) {
        $errno === E_WARNING => 'Warning',
        $errno === E_NOTICE => 'Notice',
        $errno === E_DEPRECATED => 'Deprecated',
        default => 'Error',
    };

    // log the error to server logs
    error_log("[$levelName] $errstr in $errfile on line $errline");

    // Only send JSON response if headers haven't been sent yet
    if (!headers_sent()) {
        header('content-Type: Application/json', true, 500);
        echo json_encode([
            'success' => false,
            'message' => 'A server error occurred.',
            'error' => defined('DEBUG') && DEBUG ? "$errstr in $errfile on line $errline" : null,
        ]);
        exit;
    }

    return true; // Prevent default error handler
});

// Since API files are loaded directly by Apache (not through the Router),
// they run in the global namespace. Create global class aliases so
// API endpoints can reference gestalt classes without namespace prefix.
$gestaltApiAliases = [
   'Arr', 'Auth', 'Cache', 'Collection', 'Content', 'Csrf',
   'Entry', 'EntryList', 'Events', 'Field', 'File', 'Headers',
   'Html', 'Log', 'Page', 'PageList', 'PathValidator', 'Plugin',
   'PluginManager', 'RateLimiter', 'Request', 'Response', 'Revision',
   'Router', 'Sanitizer', 'Search', 'SearchResults', 'Site',
   'Str', 'TrashedEntry', 'Updater', 'Validator',
];
foreach ($gestaltApiAliases as $alias) {
   if (!class_exists($alias, false)) {
       class_alias('gestalt\\' . $alias, $alias);
   }
}
unset($gestaltApiAliases, $alias);

// Shutdown handler: catch fatal errors (E_ERROR, E_PARSE, E_CORE_ERROR, etc.)
register_shutdown_function(function () {
    $error = error_get_last();
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_CORE_WARNING, E_COMPILE_ERROR, E_COMPILE_WARNING];

    if ($error !== null && in_array($error['type'], $fatalTypes, true)) {
        error_log("[FATAL] {$error['message']} in {$error['file']} on line {$error['line']}");

        if (!headers_sent()) {
            header('content-Type: Application/json', true, 500);
            echo json_encode([
                'success' => false,
                'message' => 'A fatal server error occurred.',
                'error' => defined('DEBUG') && DEBUG ? "{$error['message']} in {$error['file']} on line {$error['line']}" : null,
            ]);
        }
    }
});
