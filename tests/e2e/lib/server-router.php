<?php

declare(strict_types=1);

/**
 * Router script of the E2E server — an Apache look-alike for php -S.
 *
 * The router.php shipped with the project exists for pretty frontend URLs and
 * delegates every request whose path sits inside a folder with an index.php to
 * exactly that index.php. For api/<folder>/show.php that means: the LIST
 * endpoint answers instead of the detail endpoint. Under Apache (the only
 * runtime the project supports for api/) the file runs directly — this suite
 * has to see the same behaviour, otherwise it tests a stack that does not
 * exist.
 *
 * Order of resolution, same as Apache:
 *   1. existing file          → let php -S serve/execute it
 *   2. directory with index.php → rewrite into that index.php
 *   3. everything else        → the project's frontend router (index.php)
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$full = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/') . $path;

// 1.) Own file: serve it directly. php -S executes .php itself, with a correct
//     SCRIPT_NAME — exactly like Apache does.
if (is_file($full)) {
    return false;
}

// 2.) Directory with an index.php (e.g. /panel/ → /panel/index.php).
if (is_dir($full) && is_file(rtrim($full, '/') . '/index.php')) {
    $_SERVER['SCRIPT_NAME'] = rtrim($path, '/') . '/index.php';
    $_SERVER['PHP_SELF'] = rtrim($path, '/') . '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = rtrim($full, '/') . '/index.php';
    require rtrim($full, '/') . '/index.php';
    return true;
}

// 3.) Frontend route: the project's own index.php takes over the routing.
$entry = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/') . '/index.php';
if (is_file($entry)) {
    require $entry;
    return true;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo "404 Not Found\n";
return true;
