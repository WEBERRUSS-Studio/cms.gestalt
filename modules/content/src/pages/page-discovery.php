<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - page discovery
 *
 * GODFILE-03 split: the page layer's directory knowledge — which directories
 * under the content store are page directories, which ones carry content,
 * and how a 'NN.slug' directory name becomes a URL slug. Bodies moved verbatim
 * from Page (the baseline's own named seam: numbered-prefix scandir, TTL
 * cache, slug resolution); Page keeps per-call delegators, and the module's
 * content provider calls this class directly.
 */
class PageDiscovery
{
    /**
     * The page directories of the content store, absolute, stable order
     * (scandir's sort — "NN.slug" prefixes make that order the page order),
     * cached one hour under this module's own key (ARCH-02).
     *
     * This listing moved out of `core/router.php` because the directory
     * layout is content-domain knowledge: Core asks `pageDirectories()`, it
     * no longer scans CONTENT_DIR or names the cache key —
     * `CoreBoundaryTest` rule 2c refuses the key in Core from now on.
     *
     * @return list<string>
     */
    public static function contentDirectories(): array
    {
        $cacheKey = 'content_directories';
        $cached = Cache::instance()->get($cacheKey);
        if (is_array($cached) && self::areAbsolutePaths($cached)) {
            return $cached;
        }

        // Cache miss or corrupted/legacy data (e.g., a JSON string from an
        // old writer) — rebuild. Semantics kept identical to the Core-era
        // scan this replaces: same scandir order, same 1-hour TTL.
        $pages = [];
        $contentDir = CONTENT_DIR;
        if (is_dir($contentDir)) {
            foreach (scandir($contentDir) as $dirName) {
                if ($dirName[0] !== '.' && is_dir($contentDir . '/' . $dirName)) {
                    $pages[] = $contentDir . '/' . $dirName;
                }
            }
        }
        Cache::instance()->set($cacheKey, $pages, 3600);

        return $pages;
    }

    /**
     * Forget the directory map (QUALITY-73) — the module's own
     * invalidation door for the key above. A page directory that appears
     * or disappears must change what the router resolves on the NEXT
     * request, not when the one-hour TTL ages out. Called by the mutation
     * points (the first content write in Page::save, PageFileRemover);
     * the git-deploy case — a pull that adds or removes content
     * directories — stays on the runbook's `clear:cache` step, the named
     * cheap half (a validator over the map would need a scandir per read
     * and defeat the cache's purpose).
     */
    public static function clearDirectoryMap(): void
    {
        Cache::instance()->forget('content_directories');
    }

    /**
     * Check if a directory contains any page content file.
     *
     * Detects both the default locale file (index.md) and per-locale files
     * (index.{locale}.md), so directories with only translated versions are
     * still recognized as valid pages.
     *
     * @param string $directory Full path to the directory.
     * @return bool True if a content file exists.
     */
    public static function hasContentFile(string $directory): bool
    {
        // Check for default locale file first (fast path)
        if (file_exists($directory . '/index.md')) {
            return true;
        }

        // Check for any per-locale content file (index.{locale}.md)
        foreach (scandir($directory) as $file) {
            if (preg_match('/^index\.[a-z]{2}(?:-[a-z]{2})?\.md$/', $file)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extract the URL slug from a directory name, e.g. '01.home' → 'home'.
     */
    public static function extractSlug(string $dirname): string
    {
        if (preg_match('/^\d+\.(.+)$/', $dirname, $match)) {
            return $match[1];
        }
        return $dirname;
    }

    /**
     * The key outlives its own format change: entries written before this
     * move hold bare directory NAMES, the reader expects absolute paths, and
     * a one-hour TTL must not spend itself 404-ing pages. A cached list that
     * is not a list of absolute paths rebuilds.
     *
     * @param array<array-key, mixed> $list
     */
    private static function areAbsolutePaths(array $list): bool
    {
        foreach ($list as $entry) {
            if (!is_string($entry) || $entry === '' || $entry[0] !== '/') {
                return false;
            }
        }

        return true;
    }
}
