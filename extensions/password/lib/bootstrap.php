<?php

declare(strict_types=1);

/**
 * password — engine bootstrap.
 *
 * Required by every entry point of this extension: the frontend bootstrap
 * (index.php), the login/logout endpoints and the API endpoint. It knows
 * nothing about HTTP beyond wiring the engine to this installation.
 */

require_once __DIR__ . '/gate.php';
// GODFILE-20: the engine's three domain classes (one class per file);
// gate.php is the facade that keeps the public API.
require_once __DIR__ . '/gate-state.php';
require_once __DIR__ . '/gate-guard.php';
require_once __DIR__ . '/gate-view.php';
require_once __DIR__ . '/../settings.php';

if (!function_exists('password_extension_dir')) {
    /**
     * Absolute path of the extension directory.
     *
     * @return string
     */
    function password_extension_dir(): string
    {
        return dirname(__DIR__);
    }
}

if (!function_exists('password_boot')) {
    /**
     * Wire the engine to this installation. Idempotent.
     *
     * @return void
     */
    function password_boot(): void
    {
        \PasswordGate\Gate::boot(password_extension_dir());
    }
}

password_boot();
