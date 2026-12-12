<?php

declare(strict_types=1);

/**
 * protected-media — extension bootstrap.
 *
 * The CMS extension loader requires this file when the extension is
 * activated/deactivated (the lifecycle hooks live here) and by every entry
 * point that consumes the token service. This slice ships the library only
 * (MEDIA-03): the endpoint (media.php, MEDIA-04) is the first runtime
 * consumer; the render-rewrite hooks (MEDIA-05) arrive with the manifest's
 * hooks block.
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

if (!function_exists('protected_media_activate')) {
    /**
     * Activation hook — called when the extension is activated in the panel.
     * Nothing to arm: the service is lazy, the runtime tree (with its
     * travelling guard) is created at first use.
     *
     * @return void
     */
    function protected_media_activate(): void
    {
        \ProtectedMedia\TokenService::log('info', 'activated — the token service is lazy; the endpoint arrives with MEDIA-04');
    }
}

if (!function_exists('protected_media_deactivate')) {
    /**
     * Deactivation hook — deactivated means inert: the loader stops reaching
     * this lib, and the endpoint answers 404 without it (the switch
     * contract, Decision 0019 rule 1).
     *
     * @return void
     */
    function protected_media_deactivate(): void
    {
        \ProtectedMedia\TokenService::log('info', 'deactivated — protected media serving stops');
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