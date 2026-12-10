<?php

declare(strict_types=1);

use gestalt\Arr;
use gestalt\Auth;
use gestalt\Cache;
use gestalt\Collection;
use gestalt\Content;
use gestalt\Csrf;
use gestalt\Entry;
use gestalt\Events;
use gestalt\File;
use gestalt\Headers;
use gestalt\Html;
use gestalt\Log;
use gestalt\Page;
use gestalt\PathValidator;
use gestalt\Extension;
use gestalt\ExtensionManager;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Response;
use gestalt\Revision;
use gestalt\Router;
use gestalt\Sanitizer;
use gestalt\Site;
use gestalt\TrashedEntry;
use gestalt\Updater;
use gestalt\Locale;
use gestalt\Validator;

// Three `use` lines for package-owned classes (EntryList, Field, PageList) were
// deleted here on 2026-12-09 (ARCH-11): nothing in this file used them, and an
// unused import of a `modules/` class is exactly the coupling rule 7 refuses —
// it only stayed invisible because the alias seam excused the name. Imports of
// Core classes above stayed: they are legal under rule 7 and deleting them is
// churn no gate asked for. Search and SearchResults took the same exit on
// 2026-12-10 (ARCH-11 instalment 5): their names left the seam, so their dead
// `use` lines — excused only by seam membership — became the rule-7 violations
// CoreBoundaryTest refuses, and went with them.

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

// Global error handling for API endpoints — one shared implementation
// (ARCH-08): the error, shutdown and uncaught-\Throwable handlers live in
// core/log/error-handlers.php and are registered here and in index.php.
// The severity policy (only user-level/recoverable errors abort the request,
// warnings are logged and swallowed — 2026-09-20) and the log-before-answer
// rule (C41) are implemented there and pinned by UncaughtThrowableLogsTest.
require_once BASE_PATH . '/core/log/error-handlers.php';
\gestalt\ErrorHandlers::register();

// Since API files are loaded directly by Apache (not through the Router),
// they run in the global namespace. Create global class aliases so
// API endpoints can reference gestalt classes without namespace prefix.
// 2026-12-09 (ARCH-11): the 13 names no file under `api/` mentions were deleted
// — `tests/core/ApiAliasSeamTest.php` now refuses a seam name that nothing calls,
// so the list cannot refill with dead weight. The remaining names are the ones
// endpoints actually resolve through this seam; each one still retires when its
// last endpoint use goes (Decision 0038).
// ARCH-11 instalment 2 (2026-12-09): six names moved IN from uncounted direct
// `use` imports (rule 7, the ARCH-11 subtask-1 path with the reason recorded in
// tests/baselines/api-alias-seam.txt). Being in the seam is what lets the
// dead-weight rule retire them — an uncounted import never loses its last user.
// ARCH-11 instalment 4 (2026-12-10): five package-owned single-use names left
// the seam — ActivityFeed, BlueprintFields, CollectionConfig, ComponentList,
// PageBlueprint. Their last endpoint uses moved to model surfaces that absorb
// the call: Collection::saveBlueprint()/mergeConfig()/saveConfig(), the six
// blueprint members on Page, Site::activities()/stats()/components(). The
// classes stay in the content module; the endpoints no longer name them.
// ARCH-11 instalment 5 (2026-12-10): the two search names left the seam —
// Search, SearchResults. api/search.php's parse and run moved to the site
// surface — Site::searchTerm() (the empty-term probe) and Site::search() (the
// query run) — so the endpoint names no search class. The classes stay in the
// content module; SearchResults had no code user left (a dead `use` line), its
// result set now flows through Site::search()'s return type.
$gestaltApiAliases = [
   'ApiTokenManager', 'Auth', 'BackupCleanup', 'Cache', 'Collection', 'Content', 'Csrf', 'Entry', 'Events', 'File', 'FileUsage', 'JsonResponse',
   'Locale', 'Log', 'Page', 'PathValidator', 'Extension', 'ExtensionManager', 'QueryParser', 'RateLimiter', 'Request', 'Response', 'Revision', 'Sanitizer',
   'Site', 'TrashedEntry', 'Updater', 'Validator',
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

// The shutdown (fatal) handler and the uncaught-throwable handler are part of
// the set registered above by ErrorHandlers::register() — defined once, in
// core/log/error-handlers.php (ARCH-08: extract, never copy).
