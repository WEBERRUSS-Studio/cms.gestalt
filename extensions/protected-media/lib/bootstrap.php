<?php

declare(strict_types=1);

/**
 * protected-media — engine bootstrap.
 *
 * Required by every entry point of this extension. It knows nothing about
 * HTTP beyond wiring the engine to this installation. The token service is
 * a library: the endpoint (media.php, MEDIA-04), the render rewrite hooks
 * (MEDIA-05) and the tooling (MEDIA-07) all consume it from here; nothing
 * in this file sends a header or reads a query string.
 */

require_once __DIR__ . '/token-state.php';
require_once __DIR__ . '/token-service.php';

if (!function_exists('protected_media_extension_dir')) {
    /**
     * Absolute path of the extension directory.
     *
     * @return string
     */
    function protected_media_extension_dir(): string
    {
        return dirname(__DIR__);
    }
}

if (!function_exists('protected_media_defaults')) {
    /**
     * Portable defaults — the committed config.json carries the same
     * values; this function is the floor for a fresh install that has no
     * config file at all.
     *
     * @return array<string, mixed>
     */
    function protected_media_defaults(): array
    {
        return [
            'protected_dirs' => [],
            'auth_mode' => 'signed',
            'link_ttl' => 3600,
            'audience_ttl_max' => 604800,
        ];
    }
}

if (!function_exists('protected_media_boot')) {
    /**
     * Wire the engine to this installation. Idempotent.
     *
     * @return void
     */
    function protected_media_boot(): void
    {
        \ProtectedMedia\TokenService::boot(protected_media_extension_dir());
    }
}

protected_media_boot();