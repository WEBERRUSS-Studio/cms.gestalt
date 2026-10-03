<?php
/**
 * Router script for PHP built-in server.
 * Routes all requests to index.php (except static files).
 *
 * Usage: php -S 0.0.0.0:8080 -t . router.php
 */

/**
 * Collapse "." and ".." segments lexically - no filesystem access, no symlink
 * resolution.
 *
 * Containment has to be decided on the *request path*, not on what the
 * filesystem resolves it to: a deployment that symlinks uploads/ out of the
 * served tree is normal (and nginx/apache serve it), while `realpath()` would
 * report such a file as "outside the document root" and refuse it. Measured
 * 2026-10-03 in a worktree whose uploads/.image-variants was a symlink: every
 * `%40slot` rung answered 404 again - the same symptom this fix was for.
 */
function router_normalize_path(string $path): string
{
    $segments = [];
    foreach (explode('/', $path) as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..') {
            array_pop($segments);
            continue;
        }
        $segments[] = $segment;
    }

    return DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments);
}

/**
 * Resolve a request path to a static file the server may serve, or null.
 *
 * Three things this has to get right, all measured in the live stack:
 *
 * 1. `parse_url(..., PHP_URL_PATH)` does **not** decode percent-encoding, and
 *    derivative URLs are encoded per segment (image-variants names its slot
 *    directories `@slot`, which arrives as `%40slot`). Checking the raw path
 *    asks the filesystem for a file named `%40slot` — the real file exists and
 *    still answers 404. So the decoded path is checked as well.
 * 2. Decoding also unlocks `%2e%2e` traversal, and the extension list contains
 *    readable types (`.txt`, `.json`, `.xml`, `.html`). A candidate is therefore
 *    only served when its normalized path stays inside the document root.
 * 3. That containment is lexical on purpose (see router_normalize_path): it
 *    blocks `..` in both encodings and still serves symlinked asset trees.
 *
 * @return string|null path of the file to serve, null if none
 */
function router_static_file(string $documentRoot, string $urlPath): ?string
{
    /** Extensions the built-in server may answer directly. */
    static $extensions = ['css','js','png','jpg','jpeg','gif','svg','ico','webp','avif','woff','woff2','ttf','map','html','xml','json','txt'];

    if ($urlPath === '' || $urlPath[0] !== '/') {
        return null;
    }

    $root = rtrim(router_normalize_path($documentRoot), DIRECTORY_SEPARATOR);
    if ($root === DIRECTORY_SEPARATOR) {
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

        $normalized = router_normalize_path($candidate);
        if ($normalized !== DIRECTORY_SEPARATOR && strpos($normalized, $root . DIRECTORY_SEPARATOR) !== 0) {
            continue;
        }
        if (!is_file($normalized)) {
            continue;
        }

        return $normalized;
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
