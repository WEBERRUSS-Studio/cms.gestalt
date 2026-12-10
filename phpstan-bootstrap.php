<?php

declare(strict_types=1);

/**
 * PHPStan bootstrap — the runtime context the analyser needs to see the tree
 * the way a request does (ARCH-01).
 *
 * The house autoloads with a custom PSR-4-compatible loader over
 * lowercase-hyphenated files (core/autoloader.php), and the panel/extension
 * code calls the global helpers (logger(), cache(), …) that core/helpers.php
 * defines. PHPStan reflects the scanned directories for classes, but it does
 * not run the application's bootstrap — this file gives it the safe half:
 * the autoloader, the version constants, the global helpers, and BASE_PATH.
 *
 * Deliberately NOT here: sessions, headers, rate limiting, error handlers —
 * everything api/bootstrap.php does beyond loading. Analysis must not touch
 * state. The `api/` alias seam is handled next door, in
 * phpstan-api-aliases.php, which reads the seam out of api/bootstrap.php
 * instead of copying it (ARCH-12, 2026-12-10 — the reason Decision 0038 gave
 * for keeping api/ out of the analysis was the missing mirror, and a mirror is
 * the one thing this does not need).
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

require_once __DIR__ . '/core/autoloader.php';
\gestalt\Autoloader::register();
require_once __DIR__ . '/core/version.php';
require_once __DIR__ . '/core/helpers.php';
