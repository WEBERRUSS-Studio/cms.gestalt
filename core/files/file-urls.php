<?php

declare(strict_types=1);

namespace gestalt;

/**
 * FileUrls — canonical URL shapes for uploads in API responses.
 *
 * Two consumers need two different shapes:
 *
 *  - Content references (copy URL, field insertion) must be PORTABLE:
 *    root-absolute `/uploads/...` without the install-specific BASE_URL, so
 *    they survive moving the install and match portableUploadPaths(), which
 *    strips exactly that prefix from stored content.
 *
 *  - Panel DISPLAY (file grid, media picker, lightbox) must resolve from the
 *    panel document. The panel JS derives the project root proxy-proof from
 *    location.pathname (window.BASE_URL, Decision 0005) and routes portable
 *    references through it — a BASE_URL-prefixed URL would double the path
 *    behind the production proxy and 404.
 *
 * Until 2026-09-29 the files API emitted BASE_URL-prefixed URLs, which broke
 * the panel's Files view in production: the browser resolved
 * `/weberruss.studio/www/uploads/...` against `https://weberruss.studio/`,
 * producing the doubled path.
 */
final class FileUrls
{
    /**
     * Portable content reference: `/uploads/<subdir>/<filename>`.
     *
     * @param string $subdir   Upload subdirectory, '' for the uploads root.
     * @param string $filename File name inside the directory.
     * @return string
     */
    public static function portable(string $subdir, string $filename): string
    {
        return '/uploads/' . ($subdir !== '' ? $subdir . '/' : '') . $filename;
    }
}
