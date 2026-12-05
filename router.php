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

/**
 * Resolve a request that names an endpoint script the server must execute, or null.
 *
 * Without this, the up-traversal below finds the *directory's* index.php for a
 * request like /api/pages/show.php and runs that instead. Measured 2026-11-28 on
 * a worktree route under `php -S <addr> router.php`:
 *
 *   GET /api/pages/show.php?slug=about            -> the api/pages/index.php listing
 *   GET /api/pages/zzz-no-such-file.php           -> the api/pages/index.php listing
 *
 * So the endpoint that was asked for never ran — its authentication and resource
 * checks were skipped — and the answer looked like an ordinary API response. The
 * harness the release process boots ("php -S … router.php", then call API routes)
 * was verifying endpoints that were never executed. Production is unaffected:
 * nginx maps the URL to the file (`try_files $uri` + the `\.php$` location).
 *
 * Returning false for such a request hands it back to the built-in server, which
 * executes the named script — the same mapping nginx performs.
 *
 * Only inside the API tree, which is the only place this application exposes .php
 * URLs: the frontend is /<slug> and the panel is /panel/, and both already reach
 * the front controller through the up-traversal below. Without that limit the
 * harness would execute any internal script a request names (core/, bin/,
 * site/config.php) — files the shipped nginx deny rules and .htaccess exist to
 * keep unexecutable, and a verification route is bound to the LAN address by
 * rule, so "only the dev server" does not make looseness free.
 */
function router_named_script(string $documentRoot, string $urlPath): ?string
{
    if ($urlPath === '' || $urlPath[0] !== '/') {
        return null;
    }

    // Only a script the server can execute. Everything else keeps the existing
    // decision path (static types are router_static_file()'s business).
    if (strtolower(substr($urlPath, -4)) !== '.php') {
        return null;
    }

    // Only the API tree, where this application actually exposes .php URLs.
    // Internal scripts stay on the old path instead of becoming executable
    // because some request named them.
    if (strpos($urlPath, '/api/') !== 0) {
        return null;
    }

    $root = rtrim(router_normalize_path($documentRoot), DIRECTORY_SEPARATOR);
    if ($root === DIRECTORY_SEPARATOR) {
        return null;
    }

    // Lexical containment, the same rule as router_static_file(): a
    // percent-encoded `..` must not nominate a script outside the served tree.
    $normalized = router_normalize_path($documentRoot . $urlPath);
    if ($normalized === DIRECTORY_SEPARATOR || strpos($normalized, $root . DIRECTORY_SEPARATOR) !== 0) {
        return null;
    }

    return is_file($normalized) ? $normalized : null;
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

// A request that names an endpoint file must run that file. Returning false lets
// the server execute it; falling through would route it to the nearest
// directory's index.php and run an endpoint nobody asked for.
if (router_named_script((string) $_SERVER['DOCUMENT_ROOT'], (string) $url) !== null) {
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
