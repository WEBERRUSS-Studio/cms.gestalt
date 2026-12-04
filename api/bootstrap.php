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
use gestalt\Extension;
use gestalt\ExtensionManager;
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
use gestalt\Locale;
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

// Use PHP_SELF to detect the project root URL path.
// Find the position of '/api/' in the script path and take everything before it.
if (!defined('BASE_URL')) {
    $phpSelf = $_SERVER['PHP_SELF'] ?? '/api/index.php';
    // Sanitize: only allow safe characters to prevent path traversal via PHP_SELF
    $phpSelf = preg_replace('/[^a-zA-Z0-9_\/\.\-]/', '', $phpSelf);
    $apiPos = strpos($phpSelf, '/api/');
    $projectBase = ($apiPos !== false && $apiPos > 0) ? substr($phpSelf, 0, $apiPos) : '';
    define('BASE_URL', rtrim($projectBase, '/\\'));
    unset($phpSelf, $apiPos, $projectBase);
}

// Define required directories
if (!defined('CONTENT_DIR')) {
    define('CONTENT_DIR', BASE_PATH . '/content');
}
if (!defined('SITE_DIR')) {
    define('SITE_DIR', BASE_PATH . '/site');
}
// The site config has one address (Decision 0016); see index.php.
if (!defined('SITE_CONFIG_FILE')) {
    define('SITE_CONFIG_FILE', SITE_DIR . '/config.php');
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

// Load autoloader and helpers BEFORE any class method calls
require_once BASE_PATH . '/core/autoloader.php';
require_once BASE_PATH . '/core/version.php';
require_once BASE_PATH . '/core/helpers.php';

// Every core API endpoint answers the admin panel, so it reads the panel
// catalog. Extension endpoints that render front-end markup (a gate login page)
// ask for keys that are present in both catalogs.
\gestalt\Translator::setScope(\gestalt\Translator::SCOPE_PANEL);

// Debug mode: read from site config so production stays silent by default
if (!defined('DEBUG')) {
    define('DEBUG', (bool) config('site.debug', false));
}

// Start session with secure cookie settings
Auth::startSession();

// Reset security header state to prevent cross-request nonce leakage
Headers::reset();

// Set security headers
Headers::security();

// Enforce a pending forced password change server-side — the panel UI alone
// must not be the gate. Anonymous requests short-circuit (needsPasswordChange
// is false without a session user), so login stays reachable.
if (Auth::needsPasswordChange()
    && Auth::blocksRequestForPendingPasswordChange(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        (string) ($_SERVER['SCRIPT_NAME'] ?? '')
    )) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'code' => 'force_password_change',
        'message' => 'A password change is required before performing this action.',
    ]);
    exit;
}

// Set default Content-Type for all API responses
header('Content-Type: application/json; charset=utf-8');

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

    // Log the error to server logs
    error_log("[$levelName] $errstr in $errfile on line $errline");

    // Severity policy: only user-level/recoverable errors may abort the
    // request with a 500. Warnings, notices and deprecations are logged and
    // swallowed — an incidental warning (e.g. a momentary IO hiccup in the
    // logging layer) must never replace a healthy response. Historically an
    // unwritable .logs turned its E_WARNING into "A server error occurred."
    // on every request that logged, breaking the whole panel (2026-09-20).
    if ($errno !== E_USER_ERROR && $errno !== E_RECOVERABLE_ERROR) {
        return true;
    }

    // Only send JSON response if headers haven't been sent yet
    if (!headers_sent()) {
        header('Content-Type: application/json', true, 500);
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
   'ApiToken', 'ApiTokenManager', 'Arr', 'Auth', 'BackupCleanup', 'Cache', 'Collection', 'ConditionEvaluator', 'Content', 'Csrf',
   'Entry', 'EntryList', 'Events', 'Field', 'FieldGroupRegistry', 'FieldRegistry', 'File', 'FileUtil', 'FileUsage',
   'Headers', 'HookNames', 'Html', 'JsonResponse', 'Locale', 'Log', 'Page', 'PageList',
   'PathValidator', 'Extension', 'ExtensionManager', 'Preview', 'RateLimiter', 'Request',
   'Response', 'ResponseType', 'Revision', 'Router', 'Sanitizer', 'Search', 'SearchResults',
   'Site', 'Str', 'TrashedEntry', 'Updater', 'Validator',
];

// Config is loaded via autoloader (utils/config.php)
if (!class_exists('Config', false)) {
    class_exists('gestalt\Config', true);
    if (class_exists('gestalt\Config')) {
        class_alias('gestalt\Config', 'Config');
    }
}
foreach ($gestaltApiAliases as $alias) {
   if (!class_exists($alias, false)) {
       // Trigger autoloading to load the class first, then create alias
       class_exists('gestalt\\' . $alias, true);
       if (class_exists('gestalt\\' . $alias)) {
           class_alias('gestalt\\' . $alias, $alias);
       }
   }
}

// Extension Platform lives in gestalt\extensions namespace — alias manually
if (!class_exists('ExtensionPlatform', false)) {
    class_exists('gestalt\\extensions\\ExtensionPlatform', true);
    if (class_exists('gestalt\\extensions\\ExtensionPlatform')) {
        class_alias('gestalt\\extensions\\ExtensionPlatform', 'ExtensionPlatform');
    }
}
unset($gestaltApiAliases, $alias);

// Apply rate limiting to all API endpoints (unless already handled in the endpoint)
// This provides defense-in-depth against abuse and DDoS attacks.
if (!defined('RATE_LIMITING_DISABLED')) {
    $requestUri = $_SERVER['REQUEST_URI'] ?? '';
    $basePath = defined('BASE_URL') ? BASE_URL : '';
    // Strip query string BEFORE keying: otherwise every unique query string
    // (e.g. ?page=1, ?q=abc) gets its own unlimited bucket, making the limit
    // trivially bypassable.
    $requestUri = strtok($requestUri, '?#');
    // Sanitize: strip non-safe characters to prevent path manipulation
    $requestUri = preg_replace('/[^a-zA-Z0-9_\/\.\-]/', '', $requestUri);
    $path = str_replace($basePath, '', $requestUri);
    // Normalize: collapse multiple slashes, remove trailing slash
    $path = preg_replace('#/+#', '/', $path);
    $path = rtrim($path, '/');

    // Determine if this is a write operation
    $isWrite = in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'PATCH', 'DELETE'], true);

    // Skip rate limiting for endpoints that already have their own rate limiting
    $skipEndpoints = [
        '/api/login.php',
        '/api/logout.php',
    ];

    if (!in_array($path, $skipEndpoints, true)) {
        $rateInfo = RateLimiter::check($path, $isWrite);
        RateLimiter::applyHeaders($rateInfo);

        if (!$rateInfo['allowed']) {
            RateLimiter::handleExceeded($path, $isWrite);
        }
    }
}

// Shutdown handler: catch fatal errors (E_ERROR, E_PARSE, E_CORE_ERROR, etc.)
register_shutdown_function(function () {
    $error = error_get_last();
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_CORE_WARNING, E_COMPILE_ERROR, E_COMPILE_WARNING];

    if ($error !== null && in_array($error['type'], $fatalTypes, true)) {
        error_log("[FATAL] {$error['message']} in {$error['file']} on line {$error['line']}");

        if (!headers_sent()) {
            header('Content-Type: application/json', true, 500);
            echo json_encode([
                'success' => false,
                'message' => 'A fatal server error occurred.',
                'error' => defined('DEBUG') && DEBUG ? "{$error['message']} in {$error['file']} on line {$error['line']}" : null,
            ]);
        }
    }
});

// Global exception handler for API endpoints: catch uncaught exceptions
// and return a consistent JSON error response, so individual endpoint
// files no longer need try-catch blocks around every operation.
set_exception_handler(function (\Throwable $e) {
    $debug = defined('DEBUG') && DEBUG;

    // Log before answering, in BOTH cases. The headers-not-sent branch is the
    // normal one, and it used to be the silent one: an uncaught Throwable
    // answered the generic 500 and left no trace anywhere, so the cause was
    // only reachable by flipping site.debug on (C41 - measured in the
    // weberruss.studio snapshot, where one such door stayed closed for eight
    // commits with an empty .logs/). The error handler and the shutdown handler
    // above already log unconditionally; this is the same policy.
    error_log("[UNCAUGHT EXCEPTION] {$e->getMessage()} in {$e->getFile()} on line {$e->getLine()}");

    if (!headers_sent()) {
        header('Content-Type: application/json', true, 500);
        echo json_encode([
            'success' => false,
            'message' => $debug ? $e->getMessage() : 'An internal error occurred.',
            'error' => $debug ? $e->getMessage() : null,
        ]);
    }
});
