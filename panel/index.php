<?php

declare(strict_types=1);

/**
 * gestalt - Admin Panel
 *
 * Administration panel for managing content.
 */

// bootstrap gestalt core so csrf and auth are available
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
// Calculate the panel's base URL from REQUEST_URI (most reliable under mod_rewrite).
// REQUEST_URI contains the full URL path as requested by the browser,
// e.g. '/cms-latest/panel/' or '/cms-latest/panel/index.php'.
// Strip query string, then take dirname to get the directory.
// IMPORTANT: dirname('/cms-latest/panel/') returns '/cms-latest' (wrong!),
// so we append a dummy filename when the URI ends with '/' first.
$_requestUri = explode('?', $_SERVER['REQUEST_URI'] ?? '/panel/')[0];
if (substr($_requestUri, -1) === '/') {
    $_requestUri .= 'index.php';
}
$_webPath = dirname($_requestUri);
// Use $panelBaseUrl instead of BASE_URL constant because the main index.php
// may have already defined BASE_URL to the project root (e.g. '/cms-latest')
// and PHP constants cannot be redefined. The panel needs its own directory
// (e.g. '/cms-latest/panel') so that asset paths resolve correctly.
$panelBaseUrl = ($_webPath === '/') ? '' : $_webPath;
// $projectBaseUrl is the project root (strip '/panel' from panel URL).
// Used for API calls and links to the frontend site.
$projectBaseUrl = str_replace('/panel', '', $panelBaseUrl);
// Ensure BASE_URL is defined for the url() helper.
// When panel/index.php is served directly (file exists → no mod_rewrite),
// index.php never runs and BASE_URL is undefined.
if (!defined('BASE_URL')) {
    define('BASE_URL', $projectBaseUrl);
}
unset($_requestUri, $_webPath);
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

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

require_once BASE_PATH . '/core/autoloader.php';
require_once BASE_PATH . '/core/helpers.php';

$csrfToken = csrf::token();
$username  = auth::check() ? (auth::user()['username'] ?? '') : '';
$userRole  = auth::check() ? (auth::user()['role'] ?? 'admin') : 'user';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
    <title>Admin Panel - gestalt</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Martian+Mono:wght@300&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars($panelBaseUrl . '/css/admin.css', ENT_QUOTES) ?>">
</head>
<body>
    <!-- Login Screen -->
    <div id="login-screen" class="screen" style="display: none;">
        <div class="login-container">
            <div class="login-box">
                <div class="login-logo">
                    <img src="<?= htmlspecialchars($panelBaseUrl . '/assets/gestalt.svg', ENT_QUOTES) ?>" alt="gestalt" />
                </div>
                <p class="subtitle">Sign in to manage your content</p>

                <form id="login-form" action="<?= htmlspecialchars(url('api/login'), ENT_QUOTES) ?>" method="POST">
                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" required autofocus>
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" required>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Sign In</button>
                </form>

                <div id="login-error" class="alert alert-error" style="display: none;"></div>
            </div>
        </div>
    </div>

    <!-- Main App -->
    <div id="app" class="screen" style="display: none;">
        <a href="#content-area" class="skip-link">Skip to main content</a>
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <a href="#/dashboard" class="logo">
                    <img src="<?= htmlspecialchars($panelBaseUrl . '/assets/gestalt.svg', ENT_QUOTES) ?>" alt="gestalt" />
                </a>
            </div>

            <nav class="sidebar-nav">
                <ul>
                    <li><a href="#/dashboard" class="nav-link active" data-route="dashboard">Dashboard</a></li>
                    <li><a href="#/pages" class="nav-link" data-route="pages">Pages</a></li>
                    <li><a href="#/collections" class="nav-link" data-route="collections">Collections</a></li>
                    <?php if (in_array($userRole, ['admin', 'redakteur'])): ?>
                    <li><a href="#/files" class="nav-link" data-route="files">Files</a></li>
                    <li><a href="#/trash" class="nav-link" data-route="trash">Trash</a></li>
                    <?php endif; ?>
                    <?php if ($userRole === 'admin'): ?>
                    <li><a href="#/blueprints" class="nav-link" data-route="blueprints">Blueprints</a></li>
                    <li><a href="#/site" class="nav-link" data-route="site">Site Settings</a></li>
                    <li><a href="#/plugins" class="nav-link" data-route="plugins">Plugins</a></li>
                    <li><a href="#/updates" class="nav-link" data-route="updates">Updates</a></li>
                    <li><a href="#/users" class="nav-link" data-route="users">Users</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="sidebar-footer">
                <span class="username"><?= htmlspecialchars($username, ENT_QUOTES) ?></span>
                <span class="role-badge role-<?= htmlspecialchars($userRole, ENT_QUOTES) ?>"><?= htmlspecialchars(ucfirst($userRole), ENT_QUOTES) ?></span>
                <button id="logout-btn" class="btn btn-sm btn-outline">Logout</button>
            </div>
        </aside>

        <!-- Sidebar Overlay (mobile) -->
        <div class="sidebar-overlay" id="sidebar-overlay"></div>

        <!-- Main content -->
        <main class="main-content">
            <!-- Top Bar -->
            <header class="top-bar">
                <button class="hamburger-btn" id="hamburger-btn" aria-label="Toggle navigation" onclick="window.toggleSidebar()">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <h2 id="page-title">Pages</h2>
                <div class="top-bar-search">
                    <div class="search-input-wrapper">
                        <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="global-search" class="search-input" placeholder="Search entries... (Ctrl+K)" autocomplete="off">
                        <div id="search-results" class="search-results" style="display:none;"></div>
                    </div>
                </div>
                <div class="top-bar-actions">
                    <a href="<?= htmlspecialchars(url(''), ENT_QUOTES) ?>" target="_blank" class="btn btn-sm btn-outline">View site</a>
                </div>
            </header>

            <!-- Breadcrumbs -->
            <nav class="breadcrumbs" id="breadcrumbs" aria-label="Breadcrumb" hidden></nav>

            <!-- content Area -->
            <div id="content-area" class="content-area">
                <!-- Dynamic content loaded here -->
            </div>
        </main>
    </div>

    <!-- Confirmation Dialog -->
    <div id="confirm-dialog" class="modal-overlay" style="display:none;">
        <div class="modal confirm-modal">
            <div class="confirm-icon" id="confirm-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="48" height="48"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </div>
            <h3 id="confirm-title">Are you sure?</h3>
            <p id="confirm-message" class="confirm-message"></p>
            <div class="confirm-actions">
                <button class="btn btn-outline" id="confirm-cancel">Cancel</button>
                <button class="btn btn-danger" id="confirm-ok">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script>
        // Expose server-side state to JS before any script loads.
        window.BASE_URL        = <?= json_encode($projectBaseUrl) ?>;
        window.cms_is_logged_in = <?= auth::check() ? 'true' : 'false' ?>;
        window.cms_username    = <?= json_encode($username) ?>;
        window.cms_role        = <?= json_encode($userRole) ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
    <?php foreach (['api', 'store', 'router', 'app'] as $js): ?>
    <script src="<?= htmlspecialchars($panelBaseUrl . '/js/' . $js . '.js', ENT_QUOTES) ?>"></script>
    <?php endforeach; ?>
</body>
</html>
