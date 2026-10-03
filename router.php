<?php
/**
 * Router script for PHP built-in server.
 * Routes all requests to index.php (except static files).
 *
 * Usage: php -S 0.0.0.0:8080 -t . router.php
 */

/**
 * Resolve a request path to a static file the server may serve, or null.
 *
 * Two things this has to get right, both measured in the live stack:
 *
 * 1. `parse_url(..., PHP_URL_PATH)` does **not** decode percent-encoding, and
 *    derivative URLs are encoded per segment (image-variants names its slot
 *    directories `@slot`, which arrives as `%40slot`). Checking the raw path
 *    asks the filesystem for a file named `%40slot` — the real file exists and
 *    still answers 404. So the decoded path is checked as well.
 * 2. Decoding also unlocks `%2e%2e` traversal, and the extension list contains
 *    readable types (`.txt`, `.json`, `.xml`, `.html`). A resolved path is
 *    therefore only served when it stays inside the document root.
 *
 * @return string|null absolute path of the file to serve, null if none
 */
function router_static_file(string $documentRoot, string $urlPath): ?string
{
    /** Extensions the built-in server may answer directly. */
    static $extensions = ['css','js','png','jpg','jpeg','gif','svg','ico','webp','avif','woff','woff2','ttf','map','html','xml','json','txt'];

    $root = realpath($documentRoot);
    if ($root === false || $urlPath === '' || $urlPath[0] !== '/') {
        return null;
    }

    $candidates = [$documentRoot . $urlPath];
    $decoded = urldecode($urlPath);
    if ($decoded !== $urlPath) {
        $candidates[] = $documentRoot . $decoded;
    }

    foreach ($candidates as $candidate) {
        $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
        if (!in_array($ext, $extensions, true)) {
            continue;
        }
        if (!is_file($candidate)) {
            continue;
        }
        $resolved = realpath($candidate);
        if ($resolved === false || strpos($resolved, $root . DIRECTORY_SEPARATOR) !== 0) {
            continue;
        }
        return $resolved;
    }

    return null;
}

// Included (e.g. by the test suite) instead of run as the server router: the
// decision function above is the whole point, the request handling is not.
if (PHP_SAPI !== 'cli-server') {
    return;
}

$url = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Serve static files directly (only if file exists and is in the same directory as index.php)
if (router_static_file((string) $_SERVER['DOCUMENT_ROOT'], (string) $url) !== null) {
    return false;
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
