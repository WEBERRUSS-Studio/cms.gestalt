<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Headers;
use gestalt\Locale;
use gestalt\ManagedMode;

/**
 * gestalt - Admin Panel
 *
 * Administration panel for managing content.
 */

// bootstrap gestalt core so csrf and auth are available
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
// Calculate the panel's base URL from REQUEST_URI (fallback only).
// Emitted URLs are RELATIVE: reverse proxies may
// prepend the site subpath to the backend URI, so an absolute base derived
// here can be doubled and would 404 every asset (the "unstyled panel"
// defect). The document URL always ends in the panel directory, so
// relative asset/action URLs resolve correctly at any entry path.
// This block stays only to define BASE_URL for the url() helper, which
// core/extension code may still call during the panel request.
$requestUri = explode('?', $_SERVER['REQUEST_URI'] ?? '/panel/')[0];
$panelBaseUrl = preg_replace('/\/index\.php$/', '', $requestUri);
$panelBaseUrl = rtrim($panelBaseUrl, '/');

// $projectBaseUrl is the project root (strip '/panel' from panel URL).
$projectBaseUrl = str_replace('/panel', '', $panelBaseUrl);
// Ensure BASE_URL is defined for the url() helper.
// When panel/index.php is served directly (file exists → no mod_rewrite),
// index.php never runs and BASE_URL is undefined.
if (!defined('BASE_URL')) {
    define('BASE_URL', $projectBaseUrl);
}
unset($requestUri);
if (!defined('CONTENT_DIR')) {
    define('CONTENT_DIR', BASE_PATH . '/content');
}
if (!defined('SITE_DIR')) {
    define('SITE_DIR', BASE_PATH . '/site');
}
// The site config has one address ; see index.php.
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

// Load autoloader and helpers BEFORE any class method calls
require_once BASE_PATH . '/core/autoloader.php';
require_once BASE_PATH . '/core/helpers.php';

// The panel reads the panel catalog - the same table the panel JS is served
// from (api/locales/ui.php), so a string is defined once for both halves.
\gestalt\Translator::setScope(\gestalt\Translator::SCOPE_PANEL);

// Security headers for admin panel (CSP with nonces, HSTS, X-Frame-Options, etc.)
// CSP now uses per-request nonces instead of 'unsafe-inline' for script-src.
// All inline <script> tags must include the nonce attribute from Headers::getNonce().
// Inline event handlers (onclick) have been replaced with data-action + event delegation.
// Nonce is generated inside Headers::security() and stored for HTML template use.
Headers::security();
$nonce = Headers::getNonce();

// Start session with secure cookie settings (requires gestalt\Auth)
error_log("[DEBUG] Before Auth::startSession, session_status=" . session_status());
Auth::startSession();

// Initialize locale system for panel access
$panelLocaleConfig = is_file(site_config_file()) ? (include site_config_file()) : [];
Locale::init($panelLocaleConfig['locale'] ?? []);

// Generate CSRF token (requires gestalt\Csrf)
$csrfToken = Csrf::token();
$username  = Auth::check() ? (Auth::user()['username'] ?? '') : '';
$userRole  = Auth::check() ? (Auth::user()['role'] ?? 'admin') : 'user';
$needsPasswordChange = Auth::check() && Auth::needsPasswordChange();

// PANELUI-12 (issue #512): the pre-auth catalog subset. The login screen is
// the one screen the catalog never reached — api/locales/ui.php gates behind
// page.view, so every i18n.t() fell through to the raw key. The subset
// bootstraps inline (the recorded decision); the auth-boundary consequence is
// recorded on the ops row: this ships the login screen's strings to any
// unauthenticated visitor — the panel's front-door vocabulary; the rest of
// the catalog stays behind the auth gate. Logged-in pages never carry it.
// The subset is the login screen's measured key surface: the four markup
// keys + the three strings the login wiring reads at runtime. Rendered from
// the same catalog table (PANEL_DIR/translations), fallback-filled; the
// nesting is the shape i18n.js expects.
$preauthSeed = 'null';
if (!Auth::check()) {
    $preauthKeys = [
        'login-subtitle', 'login-username', 'login-password', 'login-sign-in',
        'login.signing_in', 'sign-in', 'error.login_failed',
        // PANELUI-14 (issue #514): the lockout happens pre-auth — the
        // subset must carry the three lockout keys or the message falls
        // through to the key.
        'login.lockout_seconds', 'login.lockout_minute', 'login.lockout_minutes',
    ];
    $preauthLocale = Locale::current();
    $preauthDefault = config('locale.default_locale', 'en');
    $preauthFallback = config('locale.fallback_locale', $preauthDefault);
    $loaded = \gestalt\Translator::catalogWithFallback(
        PANEL_DIR . '/translations/',
        $preauthLocale,
        $preauthFallback
    );
    $keyFlip = array_flip($preauthKeys);
    $preauthNested = [$preauthLocale => array_intersect_key($loaded['catalog'], $keyFlip)];
    if ($preauthLocale !== $preauthFallback) {
        $preauthNested[$preauthFallback] = array_intersect_key($loaded['fallback'], $keyFlip);
    }
    $preauthSeed = json_encode([
        'locale' => $preauthLocale,
        'translations' => $preauthNested,
        'default_locale' => $preauthDefault,
        'fallback_locale' => $preauthFallback,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

// The panel's stylesheet list — ordered, the cascade contract (GODFILE-19).
$panelCss = require __DIR__ . '/css-links.php';
?>
<!DOCTYPE html>
<html lang="<?= Locale::current() ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= \gestalt\Html::e($csrfToken) ?>">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin Panel - gestalt</title>
    <?php foreach ($panelCss as $sheet): ?>
    <link rel="stylesheet" href="css/<?= \gestalt\Html::e($sheet) ?>?v=<?= filemtime(__DIR__ . '/css/' . $sheet) ?>">
    <?php endforeach; ?>
    <!-- FOUC prevention: sync data-theme from localStorage before paint -->
    <script nonce="<?= $nonce ?>">(function(){var t=localStorage.getItem('gestalt-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t);})();</script>
</head>
<body>
    <!-- Login Screen -->
    <div id="login-screen" class="screen<?= Auth::check() ? ' is-hidden' : ' active' ?>">
        <div class="login-container">
            <div class="login-box">
                <div class="login-logo">
                    <span class="login-logo-mark" role="img" aria-label="gestalt"></span>
                </div>
                    <p class="subtitle" data-i18n="login-subtitle">Sign in to manage your content</p>

                <form id="login-form" action="../api/login" method="POST">
                    <input type="hidden" name="_csrf_token" value="<?= \gestalt\Html::e($csrfToken) ?>">
                    <div class="form-group">
                        <label for="username" data-i18n="login-username">Username</label>
                        <input type="text" id="username" name="username" required autofocus>
                    </div>

                    <div class="form-group">
                        <label for="password" data-i18n="login-password">Password</label>
                        <input type="password" id="password" name="password" required>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" data-i18n="login-sign-in">Sign In</button>
                </form>

                <div id="login-error" class="alert alert-error is-hidden" role="alert" tabindex="-1"></div>
            </div>
        </div>
    </div>

    <!-- Main App -->
    <div id="app" class="screen<?= Auth::check() ? ' active' : ' is-hidden' ?>">
        <a href="#content-area" class="skip-link" data-i18n="a11y.skip_to_content">Skip to main content</a>
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <a href="#/dashboard" class="logo" aria-label="gestalt">
                    <span class="logo-mark" aria-hidden="true"></span>
                </a>
            </div>

            <nav class="sidebar-nav">
                <ul>
                    <li class="nav-group-label" data-i18n="nav-group-content">Content</li>
                    <li><a href="#/pages" class="nav-link" data-route="pages"><i data-lucide="file-text" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-pages">Pages</span></a></li>
                    <li><a href="#/collections" class="nav-link" data-route="collections"><i data-lucide="layers" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-collections">Collections</span></a></li>
                    <li><a href="#/globals" class="nav-link" data-route="globals"><i data-lucide="globe" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-globals">Globals</span></a></li>
                    <?php if (in_array($userRole, ['admin', 'redakteur'])): ?>
                    <li><a href="#/files" class="nav-link" data-route="files"><i data-lucide="folder-open" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-files">Files</span></a></li>
                    <li><a href="#/trash" class="nav-link" data-route="trash"><i data-lucide="trash-2" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-trash">Trash</span></a></li>
                    <?php endif; ?>
                    <?php if ($userRole === 'admin'): ?>
                    <li class="nav-group-label" data-i18n="nav-group-admin">Admin</li>
                    <li><a href="#/blueprints" class="nav-link" data-route="blueprints"><i data-lucide="clipboard-edit" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-blueprints">Blueprints</span></a></li>
                    <li><a href="#/site" class="nav-link" data-route="site"><i data-lucide="cog" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-site-settings">Settings</span></a></li>
                    <li><a href="#/extensions" class="nav-link" data-route="extensions"><i data-lucide="package" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-extensions">Extensions</span></a></li>
                    <?php // Managed mode: the update actions are refused at the server —
                    // the nav item would point at a page that only explains. ?>
                    <?php if (!ManagedMode::enabled()) : ?>
                    <li><a href="#/updates" class="nav-link" data-route="updates"><i data-lucide="refresh-cw" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-updates">Updates</span></a></li>
                    <?php endif; ?>
                    <li><a href="#/users" class="nav-link" data-route="users"><i data-lucide="users" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-users">Users</span></a></li>
                    <li><a href="#/api-tokens" class="nav-link" data-route="api-tokens"><i data-lucide="key-round" width="16" height="16" aria-hidden="true"></i><span data-i18n="nav-api-tokens">API Tokens</span></a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="sidebar-footer">
                <span class="username"><?= \gestalt\Html::e($username) ?></span>
                <span class="role-badge role-<?= \gestalt\Html::e($userRole) ?>"><?= \gestalt\Html::e(ucfirst($userRole)) ?></span>
                <button id="logout-btn" class="btn btn-sm btn-outline" data-i18n="login-logout">Logout</button>
            </div>
        </aside>

        <!-- Sidebar Overlay (mobile) -->
        <div class="sidebar-overlay" id="sidebar-overlay"></div>

        <!-- Main content -->
        <main class="main-content">
            <!-- Top Bar -->
            <header class="top-bar">
                <button class="hamburger-btn" id="hamburger-btn" aria-label="Toggle navigation" data-action="toggleSidebar">
                    <i data-lucide="menu" width="24" height="24"></i>
                </button>
                <div class="top-bar-title">
                    <h2 id="page-title">Pages</h2>
                    <!-- Breadcrumbs live under the page title (designer, 2026-11-26):
                         as a strip above the content they only repeated it. -->
                    <nav class="breadcrumbs" id="breadcrumbs" aria-label="Breadcrumb" hidden></nav>
                </div>
                <div class="top-bar-search">
                    <div class="search-input-wrapper">
                        <i data-lucide="search" class="search-icon" width="16" height="16"></i>
                        <input type="text" id="global-search" class="search-input" data-i18n-attr="placeholder:search-placeholder" placeholder="search entries... (ctrl+k)" autocomplete="off" aria-label="Search entries">
                        <div id="search-results" class="search-results is-hidden"></div>
                    </div>
                </div>
                <div class="top-bar-actions">
                    <!-- Locale Switcher -->
                    <div id="locale-switcher" class="locale-switcher is-hidden" title="Switch content locale">
                        <button type="button" class="locale-switcher-btn" aria-haspopup="listbox" aria-expanded="false" aria-label="Content language">
                            <i data-lucide="globe" width="16" height="16" aria-hidden="true"></i>
                            <span class="locale-switcher-code">EN</span>
                        </button>
                        <div class="locale-switcher-dropdown is-hidden" role="listbox" aria-label="Available languages">
                        </div>
                    </div>
                    <button id="theme-toggle" class="theme-toggle-switch" aria-label="Switch to dark mode" aria-checked="false">
                        <span class="theme-toggle-track">
                            <span class="theme-toggle-thumb"></span>
                        </span>
                    </button>
                    <a href="../" target="_blank" class="btn btn-sm btn-outline" data-i18n="nav-view-site">View Site</a>
                </div>
            </header>

            <!-- content Area -->
            <div id="content-area" class="content-area" tabindex="-1">
                <!-- Dynamic content loaded here -->
            </div>
        </main>
    </div>

    <!-- Confirmation Dialog -->
    <div id="confirm-dialog" class="modal-overlay is-hidden">
        <div class="modal confirm-modal" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
            <div class="confirm-icon" id="confirm-icon">
                <i data-lucide="alert-triangle" width="48" height="48"></i>
            </div>
            <h3 id="confirm-title" data-i18n="confirm-title">Are you sure?</h3>
            <p id="confirm-message" class="confirm-message"></p>
            <div class="confirm-actions">
                <button class="btn btn-outline" id="confirm-cancel" data-i18n="action.cancel">Cancel</button>
                <button class="btn btn-danger" id="confirm-ok" data-i18n="action.confirm">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Save Conflict Dialog (Decision 0063 § 2): the three decided answers.
         Focus starts on "Keep editing"; Escape is that answer (the trap's). -->
    <div id="conflict-dialog" class="modal-overlay is-hidden">
        <div class="modal confirm-modal conflict-modal" role="dialog" aria-modal="true" aria-labelledby="conflict-title">
            <div class="confirm-icon conflict-icon">
                <i data-lucide="git-merge" width="48" height="48"></i>
            </div>
            <h3 id="conflict-title" data-i18n="conflict.title">Save conflict</h3>
            <p id="conflict-message" class="confirm-message"></p>
            <div class="confirm-actions conflict-actions">
                <button class="btn btn-outline" id="conflict-keep" data-i18n="conflict.keep_editing">Keep editing</button>
                <button class="btn btn-outline" id="conflict-load" data-i18n="conflict.load_theirs">Load their version</button>
                <button class="btn btn-danger" id="conflict-overwrite" data-i18n="conflict.overwrite">Overwrite their changes</button>
            </div>
        </div>
    </div>

    <!-- Prompt Dialog -->
    <div id="prompt-dialog" class="modal-overlay is-hidden">
        <div class="modal confirm-modal" role="dialog" aria-modal="true" aria-labelledby="prompt-title">
            <h3 id="prompt-title" data-i18n="prompt.title">Enter a value</h3>
            <p id="prompt-message" class="confirm-message"></p>
            <input type="text" id="prompt-input" class="prompt-input">
            <div class="confirm-actions">
                <button class="btn btn-outline" id="prompt-cancel" data-i18n="action.cancel">Cancel</button>
                <button class="btn btn-primary" id="prompt-ok" data-i18n="action.ok">OK</button>
            </div>
        </div>
    </div>

    <!-- Type-to-Confirm Dialog (destructive: must type the name) -->
    <div id="typeconfirm-dialog" class="modal-overlay is-hidden">
        <div class="modal confirm-modal typeconfirm-modal" role="dialog" aria-modal="true" aria-labelledby="typeconfirm-title">
            <div class="confirm-icon" id="typeconfirm-icon">
                <i data-lucide="alert-triangle" width="48" height="48"></i>
            </div>
            <h3 id="typeconfirm-title" data-i18n="confirm.type_to_confirm_title">Type to confirm</h3>
            <p id="typeconfirm-message" class="confirm-message"></p>
            <label id="typeconfirm-hint" class="typeconfirm-hint" for="typeconfirm-input"></label>
            <input type="text" id="typeconfirm-input" class="prompt-input" autocomplete="off" autocapitalize="off" spellcheck="false">
            <div class="confirm-actions">
                <button class="btn btn-outline" id="typeconfirm-cancel" data-i18n="action.cancel">Cancel</button>
                <button class="btn btn-danger" id="typeconfirm-ok" disabled data-i18n="action.delete">Delete</button>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script nonce="<?= $nonce ?>">
        // Expose server-side state to JS before any script loads.
        // BASE_URL is derived in the BROWSER from the real client path:
        // proxies may rewrite the backend URI (subpath prepended), so a
        // PHP-derived base can be wrong, while location.pathname is always
        // what the user's browser sees. The document URL always ends in
        // /panel(/index.php)? - strip that suffix to get the project root.
        window.BASE_URL              = (function () {
            var p = window.location.pathname.replace(/\/+$/, "");
            p = p.replace(/\/panel(?:\/index\.php)?$/, "");
            return p;
        })();
        window.cms_is_logged_in      = <?= Auth::check() ? 'true' : 'false' ?>;
        window.cms_username          = <?= json_encode($username) ?>;
        window.cms_role              = <?= json_encode($userRole) ?>;
        // Managed mode (Decision 0060) — a second, orthogonal condition beside
        // the role: the store carries it, routes never read this ad hoc.
        window.cms_managed             = <?= ManagedMode::enabled() ? 'true' : 'false' ?>;
        window.cms_needs_password_change = <?= $needsPasswordChange ? 'true' : 'false' ?>;
        // Permissions from PHP (single source of truth) — replaces duplicate JS permission definitions
        window.cms_permissions       = <?= json_encode(Auth::getPermissions($userRole)) ?>;
        // PANELUI-12 (issue #512): the pre-auth catalog subset — null for
        // logged-in visitors (the full catalog loads through the
        // authenticated route); the subset carries the login screen's keys
        // only, so the client applies it to the login screen alone.
        window.cms_preauth_i18n = <?= $preauthSeed ?>;
    </script>
    <script nonce="<?= $nonce ?>" src="assets/lucide.min.js?v=<?= filemtime(__DIR__ . '/assets/lucide.min.js') ?>"></script>
    <?php
    // QUALITY-43: the store slices follow the façade in load order — each
    // extends the global Store class at load time (the load contract lives
    // in panel/js/store.js's header and in every slice's header).
    $panelScripts = [
        'csrf',
        'api',
        'sessionExpiry',
        // GODFILE-13: the api.js slices follow the façade in load order —
        // each extends the global ApiClient class at load time (the load
        // contract lives in panel/js/api.js's header and every slice's
        // header; the same pattern as the store slices below).
        'api/auth',
        'api/pages',
        'api/files',
        'api/site',
        'api/collections',
        'api/entries',
        'api/trash',
        'api/revisions',
        'api/activity',
        'api/users',
        'api/search',
        'api/tokens',
        'api/mcp',
        'api/blueprints',
        'api/locales',
        'i18n',
        'store',
        'store/auth',
        'store/pages',
        'store/files',
        'store/site',
        'store/collections',
        'store/entries',
        'store/users',
        'store/tokens',
        'store/mcp',
        'store/trash',
        'store/revisions',
        'store/locales',
        'router',
        'icons',
        'theme',
        // GODFILE-22 stage 1 (issue #154): the page editor subsystem —
        // classic-script modules that publish their init on window. They
        // load BEFORE the orchestrator (they borrow nothing at load time;
        // initRoutes() calls them once, after the block editor aliases are
        // assigned — and a load before app.js keeps the readyState-else
        // branch of app.js's init guard safe too).
        'pageEditor',
        'pageLocale',
        // GODFILE-22 stage 2 (issue #158): the keyboard shortcuts subsystem —
        // same load path; initRoutes() calls its init after the aliases.
        'keyboardShortcuts',
        // GODFILE-22 stage 3 (issue #160): the blueprint form generation —
        // same load path; the four function publications land at load time,
        // initRoutes() calls initBlueprintForm({ fieldOptionRows }).
        'blueprintForm',
        'app',
        // GODFILE-22 stage 4 (issue #193): the wiring skeleton — the ctx
        // factories, the aliases, init(), initRoutes() and the boot guard.
        // Classic script AFTER the orchestrator (it borrows nothing at load
        // time; its boot guard rides the same readyState contract — the
        // scripts run at the end of the body, so the DOMContentLoaded branch
        // is the one that fires). The dynamic import paths inside initRoutes
        // stay verbatim because this is a classic script in panel/js/.
        'wiring',
    ];
    ?>
    <?php foreach ($panelScripts as $js): ?>
    <script nonce="<?= $nonce ?>" src="js/<?= $js ?>.js?v=<?= filemtime(__DIR__ . '/js/' . $js . '.js') ?>"></script>
    <?php endforeach; ?>
    <?php foreach (glob(__DIR__ . '/js/components/*.js') as $component): ?>
    <script nonce="<?= $nonce ?>" src="js/components/<?= basename($component) ?>?v=<?= filemtime($component) ?>"></script>
    <?php endforeach; ?>
</body>
</html>
