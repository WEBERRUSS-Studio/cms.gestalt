#!/usr/bin/env php
<?php

declare(strict_types=1);

use gestalt\ExportHtmlRewriter;
use gestalt\Router;

/**
 * render-route — the per-route render runner of export:static (EXIT-03).
 *
 * One route per process, the web's own seam. A fresh process is a fresh
 * Request, a fresh include table and a fresh Locale/Translator state — and
 * it has to be: the router renders templates with require_once, so a second
 * route sharing a template inside one process would render an empty body
 * (measured 2026-12-13: run 1 — 15266 bytes, run 2 — 0 bytes, same
 * process). The web never meets this because every web request is its own
 * process; the export meets it honestly by giving every route one.
 *
 * Contract with the parent (cli/commands/export-static-command.php):
 *   argv[1]  the route URL, e.g. /de/news/x/
 *   argv[2]  the absolute target file inside the export staging tree
 *   stdout   "OK <bytes>" on success; "FAIL <status>" for a non-200
 *            answer; "FAIL 0 <reason>" for a raised Throwable. A non-zero
 *            exit without the marker means the process died — the parent
 *            names the route and aborts the export.
 *
 * The installation's constants ride the environment as one JSON blob
 * (GESTALT_EXPORT_INSTALL) plus the base override (GESTALT_EXPORT_BASE_URL)
 * — the runner renders the tree the parent inventoried, never a second
 * source of truth. The blob carries the CONTENT_* names by prefix scan on
 * the parent side, so neither file spells a content-directory constant.
 *
 * display_errors goes to stderr, never stdout: a warning must not corrupt
 * the marker line the parent parses (the FrontendThrowableParityTest
 * runner's discipline, carried into the product).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$routeUrl = $argv[1] ?? '';
$target = $argv[2] ?? '';
if ($routeUrl === '' || $target === '') {
    fwrite(STDERR, "usage: render-route.php <route-url> <target-file>\n");
    exit(64);
}

// DES-07 guard four, at the runner's own door: a route is a PATH — the
// inventory's sentence — and a query string is refused before any
// rendering. The one query the export must never act on is
// `design_preview`: an exported site can never contain a frozen preview,
// and the refusal is query-general (the route inventory never emits a
// '?', so this costs nothing and covers every future parameter).
if (str_contains($routeUrl, '?')) {
    echo "FAIL 0 a route URL must be a bare path — the runner refuses a query string (no preview parameter ever reaches the freeze)\n";
    exit(1);
}

$install = getenv('GESTALT_EXPORT_INSTALL');
if (is_string($install) && $install !== '') {
    $decoded = json_decode($install, true);
    if (is_array($decoded)) {
        foreach ($decoded as $name => $value) {
            if (is_string($value) && $value !== '' && !defined((string) $name)) {
                define((string) $name, $value);
            }
        }
    }
}
$base = getenv('GESTALT_EXPORT_BASE_URL');
if (is_string($base) && $base !== '' && !defined('BASE_URL')) {
    define('BASE_URL', $base);
}

require_once dirname(__DIR__) . '/cli/bootstrap.php';

// The frontend's own boot lines, mirrored: the export renders site
// requests, so it reads the site catalog and the locale policy. The policy
// rides the environment from the parent — one source of truth: the export
// renders the installation the parent inventoried, never a second config
// read (index.php's own lines, fed the parent's resolved policy).
\gestalt\Translator::setScope(\gestalt\Translator::SCOPE_SITE);
$localePolicy = getenv('GESTALT_EXPORT_LOCALE');
$localeConfig = is_string($localePolicy) ? json_decode($localePolicy, true) : null;
\gestalt\Locale::init(is_array($localeConfig) ? $localeConfig : []);

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = $routeUrl;
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';

try {
    $response = (new Router())->dispatch();
    $status = $response->getStatusCode();
    if ($status !== 200) {
        echo 'FAIL ' . $status . "\n";
        exit(1);
    }

    $body = ExportHtmlRewriter::relativize($response->body(), $routeUrl, defined('BASE_URL') ? BASE_URL : '');

    $dir = dirname($target);
    if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
        echo 'FAIL 0 the target directory could not be created: ' . $dir . "\n";
        exit(1);
    }
    if (@file_put_contents($target, $body) === false) {
        echo 'FAIL 0 the target file could not be written: ' . $target . "\n";
        exit(1);
    }

    echo 'OK ' . strlen($body) . "\n";
    exit(0);
} catch (Throwable $e) {
    // The contract holds on every failure path: a template that raised
    // inside an open buffer must not leak its partial body into the marker
    // stream — the buffers die here, the marker rides alone.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo 'FAIL 0 ' . $e->getMessage() . "\n";
    exit(1);
}
