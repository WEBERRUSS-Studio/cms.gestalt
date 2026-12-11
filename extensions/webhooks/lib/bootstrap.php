<?php

declare(strict_types=1);

/**
 * webhooks — lib bootstrap (namespace wiring for the package engine).
 *
 * The extensions/password pattern: one require entry for the package's own
 * namespaced classes, safe under repeated requires.
 */

require_once __DIR__ . '/conf.php';
require_once __DIR__ . '/url-guard.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/dispatcher.php';
require_once __DIR__ . '/listener.php';
