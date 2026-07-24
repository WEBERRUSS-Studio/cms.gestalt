<?php
/**
 * Router script for PHP built-in server.
 * Routes all requests to index.php (except static files).
 *
 * Usage: php -S 0.0.0.0:8080 -t . router.php
 */

$url = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = $_SERVER['DOCUMENT_ROOT'] . $url;

// Serve static files directly (only if file exists and is in the same directory as index.php)
if (is_file($uri)) {
    $ext = strtolower(pathinfo($uri, PATHINFO_EXTENSION));
    $staticExts = ['css','js','png','jpg','jpeg','gif','svg','ico','webp','woff','woff2','ttf','map','html','xml','json','txt','woff2'];
    if (in_array($ext, $staticExts, true)) {
        return false;
    }
}

// Find index.php by traversing up from the requested path
// Start from the URL path, not DOCUMENT_ROOT
$requestPath = $_SERVER['DOCUMENT_ROOT'] . $url;
$scriptPath = dirname($requestPath);

// If we didn't find index.php in the request path, search from DOCUMENT_ROOT
if (!is_file($scriptPath . '/index.php')) {
    $scriptPath = $_SERVER['DOCUMENT_ROOT'];
}

// Keep searching up the directory tree
$found = false;
while ($scriptPath !== '/' && $scriptPath !== '.' && $scriptPath !== '') {
    if (is_file($scriptPath . '/index.php')) {
        $found = true;
        break;
    }
    $scriptPath = dirname($scriptPath);
}

// If still not found, use DOCUMENT_ROOT
if (!$found) {
    $scriptPath = $_SERVER['DOCUMENT_ROOT'];
}

// Calculate the base path relative to document root
$basePath = str_replace($_SERVER['DOCUMENT_ROOT'], '', $scriptPath);
// Ensure basePath starts with / if it's not empty
if ($basePath !== '' && $basePath[0] !== '/') {
    $basePath = '/' . $basePath;
}

// Calculate the path relative to the base path
// Remove the base path from the URL to get the actual route
$route = $url;
if ($basePath !== '' && strpos($url, $basePath) === 0) {
    $route = substr($url, strlen($basePath)) ?: '/';
}

// Set up server variables for index.php
$_SERVER['SCRIPT_FILENAME'] = $scriptPath . '/index.php';
$_SERVER['SCRIPT_NAME'] = $basePath . '/index.php';
$_SERVER['PHP_SELF'] = $basePath . '/index.php' . ($route === '/' ? '' : $route);

require $scriptPath . '/index.php';
