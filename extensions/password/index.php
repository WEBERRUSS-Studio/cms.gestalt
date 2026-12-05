<?php

declare(strict_types=1);

/**
 * password — extension bootstrap (the gate itself).
 *
 * The CMS extension loader (ExtensionManager::loadActivated, called from index.php)
 * requires this file ONCE PER FRONTEND REQUEST — before the router dispatches.
 * That single property is what makes a whole-site gate possible without any
 * core change: if the gate is armed and the visitor has not passed it,
 * \PasswordGate\Gate::enforce() sends the 401 challenge page and stops the
 * request. When the gate is off or the visitor is unlocked, enforce() is a
 * cheap no-op and the request continues exactly as before this extension
 * existed.
 *
 * Deliberate scope:
 *  - /panel and /api are separate entry points that never load this file —
 *    the owner keeps their own logins there and can always switch the gate
 *    off again (lockout safety net).
 *  - Static files (css/js/images) are served by the web server itself; they
 *    stay reachable, which keeps the challenge page and the logged-in pages
 *    renderable.
 *
 * The lifecycle hook name is derived as {slug}_{hook} with the slug's dashes
 * turned into underscores — PHP function names cannot contain dashes, and the
 * core normalizes them (before 2026-12-04 dashed slugs silently skipped every
 * lifecycle hook; that is fixed in the core, not worked around here).
 *
 * One exception, by design: the manager also loads this file when the panel
 * activates or deactivates the extension, because the lifecycle hooks live here.
 * That moment is not a page request. Gate::enforce() returns immediately in it
 * (ExtensionManager::inLifecycleBootstrap()) — otherwise the gate answers 401 inside
 * the very request that arms it, the activation state is never saved, and the gate
 * can never be switched on again once a password exists (0.1.3).
 */

// Prevent direct access (this file is meant to be loaded by the CMS flow).
if (!defined('BASE_PATH')) {
    exit;
}

require_once __DIR__ . '/lib/bootstrap.php';

\PasswordGate\Gate::enforce();

if (!function_exists('password_activate')) {
    /**
     * Activation hook — called when the extension is activated in the panel.
     * The gate only arms once a password is set; nothing to prepare here.
     *
     * @return void
     */
    function password_activate(): void
    {
        \PasswordGate\Gate::log('info', 'activated — gate armed once a password is set');
    }
}

if (!function_exists('password_deactivate')) {
    /**
     * Deactivation hook — called when the extension is deactivated.
     *
     * @return void
     */
    function password_deactivate(): void
    {
        \PasswordGate\Gate::log('info', 'deactivated — public pages open');
    }
}

if (!function_exists('password_uninstall')) {
    /**
     * Uninstall hook — called when the extension is removed.
     *
     * @return void
     */
    function password_uninstall(): void
    {
        \PasswordGate\Gate::log('info', 'uninstalled — persisted config removed');
    }
}
