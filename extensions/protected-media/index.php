<?php

declare(strict_types=1);

/**
 * protected-media — extension bootstrap.
 *
 * The CMS extension loader requires this file when the extension is
 * activated/deactivated (the lifecycle hooks live here) and by every entry
 * point that consumes the token service. The slice ships the library
 * (MEDIA-03) and the endpoint (media.php, MEDIA-04); the render-rewrite
 * hooks (MEDIA-05) arrive with the manifest's hooks block.
 *
 * The lifecycle hook names are derived as {slug}_{hook} with the slug's
 * dashes turned into underscores — the core normalizes them (the password
 * extension's index.php names the history).
 */

// Prevent direct access (this file is meant to be loaded by the CMS flow).
if (!defined('BASE_PATH')) {
    exit;
}

require_once __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/media-endpoint.php';

if (!function_exists('protected_media_activate')) {
    /**
     * Activation hook — called when the extension is activated in the panel.
     * The service itself is lazy (the runtime tree is created at first use),
     * but the protected tree's travelling guard arms HERE (MEDIA-04
     * criterion 5, the C23 lesson): the deny layer exists the moment the
     * extension arms, not only once the endpoint has been hit.
     *
     * @return void
     */
    function protected_media_activate(): void
    {
        $guard = \ProtectedMedia\MediaEndpoint::ensureProtectedGuard(BASE_PATH . '/uploads/protected');
        if (!$guard['ok']) {
            \ProtectedMedia\TokenService::log('warning', 'protected-tree guard not armed at activation: ' . ($guard['message'] ?? ''));
        }

        \ProtectedMedia\TokenService::log('info', 'activated — the endpoint (media.php) is the door; the guard is armed');
    }
}

if (!function_exists('protected_media_deactivate')) {
    /**
     * Deactivation hook — deactivated means inert: the loader stops reaching
     * this lib, and the endpoint answers 404 (the switch contract, Decision
     * 0019 rule 1). The guard STAYS: inert means the files stay unreachable,
     * never that they become public (MEDIA-04 criterion 6).
     *
     * @return void
     */
    function protected_media_deactivate(): void
    {
        \ProtectedMedia\TokenService::log('info', 'deactivated — protected media serving stops; the guard stays');
    }
}

if (!function_exists('protected_media_uninstall')) {
    /**
     * Uninstall hook — called when the extension is removed. The runtime
     * tree (signing key, audience hashes) is machine-local state and stays
     * with the installation; removal does not reach it.
     *
     * @return void
     */
    function protected_media_uninstall(): void
    {
        \ProtectedMedia\TokenService::log('info', 'uninstalled — runtime state left to the installation');
    }
}