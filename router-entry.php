<?php

declare(strict_types=1);

/**
 * gestalt - Router Entry Point
 *
 * Generic entry point for frontend routes.
 * Provides a real .php file on disk so nginx can serve the URL.
 *
 * Usage: Create a route file (e.g. portfolio.php) that contains only:
 *   <?php require_once __DIR__ . '/router-entry.php';
 */

if (!isset($_SERVER['PHP_SELF'])) {
    $_SERVER['PHP_SELF'] = '/index.php';
}

// Replace the route filename with index.php so the base path stripping
// logic in Request/index.php works correctly.
// e.g. /gestalt-dev/portfolio.php → /gestalt-dev/index.php
$_SERVER['PHP_SELF'] = preg_replace('#/[^/]+\.php$#', '/index.php', $_SERVER['PHP_SELF']);
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'];

// Strip the .php extension from REQUEST_URI so routing sees the clean route.
// e.g. /gestalt-dev/portfolio.php → /gestalt-dev/portfolio
// e.g. /gestalt-dev/portfolio.php?foo=bar → /gestalt-dev/portfolio?foo=bar
if (isset($_SERVER['REQUEST_URI']) && preg_match('#\.php(\?.*)?$#', $_SERVER['REQUEST_URI'])) {
    $_SERVER['REQUEST_URI'] = preg_replace('#/([^/]+)\.php(\?.*)?$#', '/$1$2', $_SERVER['REQUEST_URI']);
}

require_once __DIR__ . '/index.php';
