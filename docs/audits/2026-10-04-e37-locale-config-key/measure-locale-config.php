#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * E37 measurement harness: what does the configured default locale actually resolve to?
 *
 * Boots the core of a given checkout with SITE_DIR pointing at a throwaway site
 * directory whose config.php carries one of three shapes:
 *
 *   A  locale.default_locale = 'de'              the canonical key
 *   B  locale.default        = 'de'              the spelling site/config.example.php
 *                                                 (and the old test fixtures) wrote
 *   C  both: canonical 'en', legacy 'de'         precedence
 *
 * and prints what config('locale.default_locale') returns — the key every reader
 * in core/* and api/locales/* uses. Each shape runs in its own process because
 * Application is a singleton and SITE_DIR is define-once.
 *
 * Usage:
 *   php measure-locale-config.php /path/to/checkout
 */
if ($argc < 2) {
    fwrite(STDERR, "usage: php measure-locale-config.php <checkout-path> [--shape <A|B|C>]\n");
    exit(1);
}

$checkout = rtrim($argv[1], '/');
$shape = null;
for ($i = 2; $i < $argc; $i++) {
    if ($argv[$i] === '--shape' && isset($argv[$i + 1])) {
        $shape = $argv[$i + 1];
    }
}

$shapes = [
    'A' => ['label' => 'canonical  locale.default_locale = de', 'locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'de']],
    'B' => ['label' => 'legacy     locale.default = de        ', 'locale' => ['available_locales' => ['en', 'de'], 'default' => 'de']],
    'C' => ['label' => 'both       canonical en / legacy de   ', 'locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'en', 'default' => 'de']],
];

if ($shape === null) {
    foreach (array_keys($shapes) as $key) {
        $cmd = sprintf(
            '%s %s %s --shape %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(__FILE__),
            escapeshellarg($checkout),
            escapeshellarg($key)
        );
        passthru($cmd);
    }
    exit(0);
}

if (!isset($shapes[$shape])) {
    fwrite(STDERR, "unknown shape {$shape}\n");
    exit(1);
}

$tmp = sys_get_temp_dir() . '/e37-locale-' . $shape . '-' . getmypid();
@mkdir($tmp . '/site', 0755, true);
file_put_contents(
    $tmp . '/site/config.php',
    "<?php\n\nreturn " . var_export([
        'site' => ['title' => 'E37 harness', 'debug' => true],
        'locale' => $shapes[$shape]['locale'],
    ], true) . ";\n"
);

define('BASE_PATH', $checkout);
define('SITE_DIR', $tmp . '/site');
define('CONTENT_DIR', $tmp . '/content');
define('CORE_DIR', $checkout . '/core');

require_once $checkout . '/core/autoloader.php';
require_once $checkout . '/core/helpers.php';

$resolved = config('locale.default_locale', 'en');
$legacy = config('locale.default', null);

printf("%s  ->  config('locale.default_locale') = %s   (raw locale.default = %s)\n",
    $shapes[$shape]['label'],
    var_export($resolved, true),
    $legacy === null ? 'absent' : var_export($legacy, true)
);

$rm = null;
$rm = static function (string $dir) use (&$rm): void {
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $path = $dir . '/' . $entry;
        is_dir($path) ? $rm($path) : @unlink($path);
    }
    @rmdir($dir);
};
$rm($tmp);
