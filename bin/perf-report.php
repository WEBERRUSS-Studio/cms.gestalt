#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * bin/perf-report.php — QUALITY-49: the published face of the scale tripwire.
 *
 * `project.md` promises low latency; the README argues the shape. This command
 * puts numbers behind both, reproducibly: one named command, the environment
 * travelling with every number.
 *
 *   php bin/perf-report.php                    full report (in-process + own server)
 *   php bin/perf-report.php --base-url=URL     HTTP section against a running server
 *   php bin/perf-report.php --runs=7           median of N (default 5)
 *   php bin/perf-report.php --json             machine-readable output
 *
 * ## Method
 *
 * The in-process section is the tripwire's protocol verbatim — ScaleFixture's
 * fixture (N=300 entries, 300 pages, 240 revisions), the same calls, the same
 * cold/warm discipline (a cold path flushes the cache inside every timed run),
 * median of N — and it reports against the gate's own bounds
 * (ScaleTripwireTest::BOUND_*): a published median over a bound is a finding,
 * printed as such. The HTTP section measures the anonymous front render and the
 * panel document through a real server: by default the harness owns the server
 * (php -S on a free port, the site config seeded fresh when the install has
 * none, the runtime cache flushed between cold runs, everything cleaned up on
 * exit); with --base-url it measures a running server (typically the dev host's
 * Apache) — where the cache is not flushable from here, the cold leg is
 * reported as not measurable rather than invented.
 *
 * No benchmark framework, no second fixture: the harness extends the tripwire
 * (tests/Support/ScaleFixture.php is its generation), and the tripwire stays
 * the regression gate — this file publishes, CI enforces.
 */

// ── options ─────────────────────────────────────────────────────────────────

function perf_parse_args(array $argv): array
{
    $opts = ['runs' => 5, 'json' => false, 'base-url' => null, 'entries' => null];
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--json') {
            $opts['json'] = true;
        } elseif (str_starts_with($arg, '--runs=')) {
            $opts['runs'] = max(1, (int) substr($arg, 7));
        } elseif (str_starts_with($arg, '--base-url=')) {
            $opts['base-url'] = rtrim(substr($arg, 11), '/');
        } elseif (str_starts_with($arg, '--entries=')) {
            // QUALITY-74: the same harness at the second bound (N=3 000) —
            // the method behind the numbers in docs/performance.md.
            $opts['entries'] = max(1, (int) substr($arg, 10));
        } elseif ($arg === '--help' || $arg === '-h') {
            echo "Usage: php bin/perf-report.php [--base-url=URL] [--runs=N] [--entries=N] [--json]\n";
            exit(0);
        } else {
            fwrite(STDERR, "unknown option: {$arg}\n");
            exit(2);
        }
    }

    return $opts;
}

$opts = perf_parse_args($argv);

// ── boot: the suite's bootstrap, so the harness and the gate share one ─────
// CONTENT_DIR/CACHE_DIR point at the scratch trees (isolated from the real
// content and the live cache), the autoloader and helpers are loaded.

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/tests/bootstrap.php';
require_once BASE_PATH . '/tests/Support/ScaleFixture.php';

use gestalt\tests\Support\ScaleFixture;
use gestalt\Cache;

// ── section A: the in-process paths (the tripwire's protocol) ──────────────

function perf_inprocess(int $runs, ?int $entries = null): array
{
    // Same fixture, optional larger shape (the second bound): pages scale
    // with entries, revisions stay at the 10% edit pattern.
    $fixture = $entries === null
        ? new ScaleFixture(CONTENT_COLLECTIONS_DIR, CONTENT_REVISIONS_DIR, CONTENT_DIR)
        : new ScaleFixture(CONTENT_COLLECTIONS_DIR, CONTENT_REVISIONS_DIR, CONTENT_DIR, $entries, $entries, intdiv($entries, 10));
    $fixture->generate();

    try {
        $n = $fixture->nEntries;
        $out = [];

        // Path 1 — page-list render: scan uncached, list cached, one page render.
        $out['page_scan_uncached'] = perf_measure(fn (): string => perf_route404(), $runs);
        ScaleFixture::route('/scalepage-does-not-exist'); // warm, outside the timed region
        $out['page_list_cached'] = perf_measure(fn (): string => perf_route404(), $runs);
        ScaleFixture::route('/scalepage-042'); // warm the list cache for the render
        $out['page_render_cached'] = perf_measure(function (): string {
            $response = ScaleFixture::route('/scalepage-042');
            if ($response->getStatusCode() !== 200) {
                throw new RuntimeException('fixture page must render, got ' . $response->getStatusCode());
            }

            return 'ok';
        }, $runs);

        // Path 2 — global search, cold (scan+parse+score) and warm (cached+score).
        $out['search_cold'] = perf_measure(function () use ($fixture, $n): string {
            Cache::instance()->flush();
            if ($fixture->search($n) !== $n) {
                throw new RuntimeException('cold search hit count mismatch');
            }

            return 'ok';
        }, $runs);
        Cache::instance()->flush();
        $fixture->search($n); // warm, outside the timed region
        $out['search_warm'] = perf_measure(function () use ($fixture, $n): string {
            if ($fixture->search($n) !== $n) {
                throw new RuntimeException('warm search hit count mismatch');
            }

            return 'ok';
        }, $runs);

        // Path 3 — entry list, cold and warm, plus the revision walk.
        $out['entry_list_cold'] = perf_measure(function () use ($fixture, $n): string {
            Cache::instance()->flush();
            if ($fixture->listEntries() !== $n) {
                throw new RuntimeException('cold entry list count mismatch');
            }

            return 'ok';
        }, $runs);
        Cache::instance()->flush();
        $fixture->listEntries(); // warm, outside the timed region
        $out['entry_list_warm'] = perf_measure(function () use ($fixture, $n): string {
            if ($fixture->listEntries() !== $n) {
                throw new RuntimeException('warm entry list count mismatch');
            }

            return 'ok';
        }, $runs);
        $out['revision_walk'] = perf_measure(function () use ($fixture): string {
            $expected = $fixture->revEntries * ScaleFixture::REVS_PER_ENTRY;
            if ($fixture->revisionWalk() !== $expected) {
                throw new RuntimeException('revision walk count mismatch');
            }

            return 'ok';
        }, $runs);

        return $out;
    } finally {
        $fixture->remove();
        Cache::instance()->flush();
    }
}

function perf_route404(): string
{
    Cache::instance()->forget('content_directories');
    $response = ScaleFixture::route('/scalepage-does-not-exist');
    if ($response->getStatusCode() !== 404) {
        throw new RuntimeException('unresolved slug must answer 404, got ' . $response->getStatusCode());
    }

    return 'ok';
}

/** @return array{median: float, min: float} */
function perf_measure(callable $op, int $runs): array
{
    return ScaleFixture::measure($op, $runs);
}

// ── section B: the HTTP paths ───────────────────────────────────────────────

/** One GET, timed; a non-2xx is a broken measurement, never a number. */
function perf_http_time(string $url): float
{
    $context = stream_context_create([
        'http' => ['ignore_errors' => true, 'timeout' => 15, 'header' => "User-Agent: perf-report\r\n"],
    ]);
    $t0 = hrtime(true);
    $body = @file_get_contents($url, false, $context);
    $ms = (hrtime(true) - $t0) / 1e6;
    if ($body === false) {
        throw new RuntimeException("request failed: {$url}");
    }
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
        }
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException("{$url} answered {$status} — a bound measured over an error page gates nothing");
    }

    return $ms;
}

/** Median of N GETs, flushing the runtime cache between runs (true cold). */
function perf_http_cold_median(string $url, int $runs, string $cacheDir): float
{
    $times = [];
    for ($i = 0; $i < $runs; $i++) {
        perf_clear_cache($cacheDir);
        $times[] = perf_http_time($url);
    }
    sort($times);

    return $times[intdiv($runs, 2)];
}

function perf_http_warm_median(string $url, int $runs): float
{
    $times = [];
    for ($i = 0; $i < $runs; $i++) {
        $times[] = perf_http_time($url);
    }
    sort($times);

    return $times[intdiv($runs, 2)];
}

function perf_clear_cache(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
}

/** A free loopback port, taken and released. */
function perf_free_port(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        throw new RuntimeException("cannot probe a free port: {$errstr}");
    }
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int) substr($name, (int) strrpos($name, ':') + 1);

    return $port;
}

/**
 * Undo what the local seeding did: the seeded config goes (PHPUnit requires
 * site/config.php absent) and the preserved extension settings come back.
 */
function perf_http_local_undo(string $configFile, bool $seeded, string $extSettings, ?string $extSettingsBackup): void
{
    if ($seeded && is_file($configFile)) {
        @unlink($configFile);
    }
    if ($extSettingsBackup !== null && is_file($extSettingsBackup)) {
        @rename($extSettingsBackup, $extSettings);
    }
}

/**
 * Seed the site config when the install has none, so the HTTP section
 * measures a real site rather than an installer redirect. seed.php starts an
 * instance "freshly installed": it removes extensions/.settings.json
 * (gitignored local state) — preserve it.
 *
 * @return array{0: bool, 1: ?string} [seeded, backup path of the settings]
 */
function perf_seed_config(string $basePath): array
{
    $configFile = $basePath . '/site/config.php';
    $extSettings = $basePath . '/extensions/.settings.json';
    $extSettingsBackup = null;
    if (is_file($configFile)) {
        return [false, null];
    }

    if (is_file($extSettings)) {
        $extSettingsBackup = $extSettings . '.perf-backup';
        copy($extSettings, $extSettingsBackup);
    }
    $tmp = sys_get_temp_dir() . '/perf-report-' . getmypid();
    @mkdir($tmp, 0777, true);
    file_put_contents($tmp . '/users.json', json_encode([
        'admin' => ['username' => 'perf_admin', 'password' => 'PerfReport!Passwort1', 'role' => 'admin'],
    ]));
    file_put_contents($tmp . '/locales.json', json_encode(['en', 'de']));
    $res = proc_open(
        ['php', $basePath . '/tests/e2e/lib/seed.php', $basePath, $tmp . '/users.json', $tmp . '/locales.json'],
        [1 => ['file', $tmp . '/seed.log', 'w'], 2 => ['file', $tmp . '/seed.log', 'a']],
        $pipes,
    );
    if (is_resource($res)) {
        proc_close($res);
    }
    if (!is_file($configFile)) {
        perf_http_local_undo($configFile, false, $extSettings, $extSettingsBackup);
        throw new RuntimeException('seeding the site config failed — see ' . $tmp . '/seed.log');
    }

    return [true, $extSettingsBackup];
}

/**
 * The harness owns the server: php -S on a free port, the site config seeded
 * when the install has none (removed again on exit — PHPUnit requires it
 * absent), the runtime cache flushed between cold runs.
 */
function perf_http_local(string $basePath, int $runs): array
{
    $configFile = $basePath . '/site/config.php';
    $extSettings = $basePath . '/extensions/.settings.json';
    [$seeded, $extSettingsBackup] = perf_seed_config($basePath);

    $port = perf_free_port();
    $descriptors = [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
    $process = proc_open(
        ['php', '-d', 'display_errors=0', '-d', 'opcache.enable_cli=0', '-S', "127.0.0.1:{$port}", '-t', $basePath, $basePath . '/router.php'],
        $descriptors,
        $pipes,
    );
    if (!is_resource($process)) {
        perf_http_local_undo($configFile, $seeded, $extSettings, $extSettingsBackup);
        throw new RuntimeException('cannot start the report server');
    }

    $cleanup = function () use ($process, $configFile, $seeded, $extSettings, $extSettingsBackup): void {
        // Idempotent: the shutdown hook re-runs this after the finally block.
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
        perf_http_local_undo($configFile, $seeded, $extSettings, $extSettingsBackup);
    };
    register_shutdown_function($cleanup);

    $base = "http://127.0.0.1:{$port}";
    perf_wait_ready("{$base}/index.php");
    $cacheDir = $basePath . '/.cache';

    try {
        return [
            'mode' => 'harness-owned php -S (port ' . $port . ')',
            'anon_cold' => perf_http_cold_median("{$base}/index.php", $runs, $cacheDir),
            'anon_warm' => perf_http_warm_median("{$base}/index.php", $runs),
            'panel_first' => perf_http_cold_median("{$base}/panel/", 1, $cacheDir),
            'panel_warm' => perf_http_warm_median("{$base}/panel/", $runs),
        ];
    } finally {
        $cleanup();
    }
}

function perf_wait_ready(string $url, int $timeoutMs = 10000): void
{
    $deadline = microtime(true) + $timeoutMs / 1000;
    while (microtime(true) < $deadline) {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 2]]);
        $body = @file_get_contents($url, false, $context);
        if ($body !== false) {
            return;
        }
        usleep(100000);
    }
    throw new RuntimeException("the report server never became ready at {$url}");
}

/** --base-url: measure a running server; the cold leg needs a flushable cache. */
function perf_http_remote(string $baseUrl, int $runs): array
{
    return [
        'mode' => "running server at {$baseUrl} (cache state: server-managed)",
        'anon_cold' => null,
        'anon_warm' => perf_http_warm_median("{$baseUrl}/index.php", $runs),
        'panel_first' => perf_http_time("{$baseUrl}/panel/"),
        'panel_warm' => perf_http_warm_median("{$baseUrl}/panel/", $runs),
    ];
}

// ── environment + output ────────────────────────────────────────────────────

function perf_env(): array
{
    $opcache = 'not loaded';
    if (function_exists('opcache_get_status')) {
        $status = @opcache_get_status(false);
        $opcache = ($status && ($status['opcache_enabled'] ?? false)) ? 'enabled' : 'loaded, disabled';
    }
    $commit = trim((string) @shell_exec('git -C ' . escapeshellarg(BASE_PATH) . ' rev-parse --short HEAD 2>/dev/null'));

    return [
        'date' => gmdate('Y-m-d H:i:s') . ' UTC',
        'machine' => php_uname('s') . ' ' . php_uname('r') . ' (' . php_uname('m') . ')',
        'php' => PHP_VERSION . ' (' . PHP_SAPI . ')',
        'opcache' => $opcache,
        'tree' => $commit !== '' ? $commit : 'unknown',
    ];
}

function perf_render_markdown(array $inprocess, array $http, array $env, int $runs): void
{
    // The bounds come from the gate itself (autoload-dev maps gestalt\tests\ →
    // tests/), so the report can never drift from the enforced thresholds.
    $bound = class_exists('gestalt\tests\core\ScaleTripwireTest')
        ? 'gestalt\tests\core\ScaleTripwireTest'
        : null;
    $rows = [
        ['Page-list scan (uncached)', $inprocess['page_scan_uncached']['median'],
            $bound ? $bound::BOUND_PAGE_SCAN_UNCACHED_MS : 8.0],
        ['Page-list (cached)', $inprocess['page_list_cached']['median'],
            $bound ? $bound::BOUND_PAGE_LIST_CACHED_MS : 2.0],
        ['Page render (cached list)', $inprocess['page_render_cached']['median'],
            $bound ? $bound::BOUND_PAGE_RENDER_CACHED_MS : 4.0],
        ['Search (cold: scan + parse)', $inprocess['search_cold']['median'],
            $bound ? $bound::BOUND_SEARCH_COLD_MS : 400.0],
        ['Search (warm: cached + score)', $inprocess['search_warm']['median'],
            $bound ? $bound::BOUND_SEARCH_WARM_MS : 35.0],
        ['Entry list (cold)', $inprocess['entry_list_cold']['median'],
            $bound ? $bound::BOUND_ENTRY_LIST_COLD_MS : 400.0],
        ['Entry list (warm)', $inprocess['entry_list_warm']['median'],
            $bound ? $bound::BOUND_ENTRY_LIST_WARM_MS : 25.0],
        ['Revision history (30 × 8)', $inprocess['revision_walk']['median'],
            $bound ? $bound::BOUND_REVISION_HISTORY_MS : 15.0],
    ];

    echo "# cms.gestalt performance report\n\n";
    echo "Generated {$env['date']} by `php bin/perf-report.php` (QUALITY-49).\n\n";
    echo "## Environment\n\n";
    echo "| | |\n| --- | --- |\n";
    echo "| Machine | {$env['machine']} |\n";
    echo "| PHP | {$env['php']} |\n";
    echo "| Opcache | {$env['opcache']} |\n";
    echo "| Tree | {$env['tree']} |\n";
    echo "| Runs | median of {$runs} per path |\n";
    echo "| Fixture | N=300 entries, 300 pages, 240 revisions (ScaleFixture) |\n\n";
    echo "## In-process paths — the tripwire's protocol (median of {$runs}, ms)\n\n";
    echo "| Path | Median | Tripwire bound | Headroom |\n| --- | --- | --- | --- |\n";
    foreach ($rows as [$label, $median, $bound]) {
        $headroom = $bound > 0 ? sprintf('%.1f×', $bound / max($median, 0.001)) : '—';
        $flag = $median > $bound ? ' ⚠ **OVER BOUND**' : '';
        printf("| %s | %.2f | %.0f | %s%s |\n", $label, $median, $bound, $headroom, $flag);
    }
    echo "\n## HTTP paths (median of {$runs}, ms)\n\n";
    echo "Server: {$http['mode']}\n\n";
    echo "| Path | Cold | Warm |\n| --- | --- | --- |\n";
    $cold = $http['anon_cold'] === null ? 'n/a (remote cache not flushable)' : sprintf('%.1f', $http['anon_cold']);
    printf("| Anonymous page render (`/`, fresh install) | %s | %.1f |\n", $cold, $http['anon_warm']);
    printf("| Panel document (`/panel/`) | %.1f (first load) | %.1f |\n", $http['panel_first'], $http['panel_warm']);
    echo "\nThe panel number is the server-side document; static assets are the web\n";
    echo "server's leg. The tripwire bounds are the regression thresholds — CI\n";
    echo "re-checks them on every run (ScaleTripwireTest); these numbers are the claim.\n";
    if ($bound !== null) {
        echo "\n(Bounds reported from ScaleTripwireTest's own constants.)\n";
    }
}

function perf_render_json(array $inprocess, array $http, array $env, int $runs, ?int $entries = null): void
{
    echo json_encode([
        'env' => $env,
        'runs' => $runs,
        'fixture' => [
            'entries' => $entries ?? ScaleFixture::N_ENTRIES,
            'pages' => $entries ?? ScaleFixture::N_PAGES,
            'revisions' => ($entries !== null && $entries > ScaleFixture::N_ENTRIES
                ? intdiv($entries, 10)
                : ScaleFixture::REV_ENTRIES) * ScaleFixture::REVS_PER_ENTRY,
        ],
        'inprocess' => $inprocess,
        'http' => $http,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
}

// ── run ─────────────────────────────────────────────────────────────────────

$inprocess = perf_inprocess($opts['runs'], $opts['entries']);
$http = $opts['base-url'] !== null
    ? perf_http_remote($opts['base-url'], $opts['runs'])
    : perf_http_local(BASE_PATH, $opts['runs']);
$env = perf_env();

if ($opts['json']) {
    perf_render_json($inprocess, $http, $env, $opts['runs'], $opts['entries']);
} else {
    perf_render_markdown($inprocess, $http, $env, $opts['runs']);
}
