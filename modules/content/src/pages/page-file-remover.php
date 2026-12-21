<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - page file remover
 *
 * GODFILE-03 split: the disk mechanics of the page deletion lifecycle — the
 * pre-delete backup revision, the child recursion and the recursive
 * directory removal. Bodies moved verbatim from Page::delete() (the
 * QUALITY-08 split-8 sibling of EntryFileRemover). One adaptation the typed
 * accessor forces: $page->content() answers Content|string, so the null
 * guard becomes an instanceof guard — $this->content is a ?Content, the two
 * guard exactly the same state. The recoverability policy — when a backup is
 * worth writing, the cache invalidation order — stays in the caller's flow.
 */
class PageFileRemover
{
    /**
     * Delete one page: its children first, then its directory tree, after
     * capturing a pre-delete backup revision. Moved verbatim from
     * Page::delete() — the mechanics only.
     */
    public static function remove(Page $page): bool
    {
        // Record a backup revision before deletion (capture state from content)
        $content = $page->content();
        if ($content instanceof Content && $content->exists()) {
            $priorState = $content->toArray();
            $backupDir = CONTENT_REVISIONS_DIR . '/pages/' . $page->slug();
            if (!is_dir($backupDir)) {
                @mkdir($backupDir, 0755, true);
            }
            $backupFile = $backupDir . '/pre-delete-' . date('YmdHis') . '.json';
            @atomicFilePutContents($backupFile, json_encode($priorState, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        $success = true;
        foreach ($page->children() as $child) {
            if (!$child->delete()) {
                $success = false;
            }
        }

        $directory = $page->directory();
        if (is_dir($directory)) {
            if (!self::rmdirRecursive($directory)) {
                $success = false;
            }
        }

        if (cache_enabled()) {
            // The content-cache key form is 'page_content:<md5(directory)>:<locale>'
            // — Page::loadContent's, the loop Page::save mirrors. The
            // 'page:content:<slug>' forget this line used to carry named a
            // key nobody ever wrote (core/events/bootstrap.php records the
            // same dead form's removal) — false comfort, now the real pair.
            foreach (config('locale.available_locales', ['en']) as $loc) {
                cache()->forget('page_content:' . md5($directory) . ':' . $loc);
            }
            Site::clearCache();
        }
        PageDiscovery::clearDirectoryMap();
        // Deletion changes the sitemap URL set independently of the flag that
        // guards the older page/site cache entries.
        Discovery::clearCache();

        return $success;
    }

    /**
     * Delete one locale's index file, leaving the page and other locales intact.
     */
    public static function deleteTranslationFile(string $directory, string $locale): bool
    {
        $file = $directory . '/index.' . $locale . '.md';
        if (!is_file($file)) {
            return false;
        }

        return @unlink($file);
    }

    private static function rmdirRecursive(string $dir): bool
    {
        if (!is_dir($dir)) {
            return true;
        }

        $success = true;
        foreach (scandir($dir) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                if (!self::rmdirRecursive($path)) {
                    $success = false;
                }
            } else {
                if (!@unlink($path)) {
                    $success = false;
                }
            }
        }

        if (!@rmdir($dir)) {
            $success = false;
        }

        return $success;
    }
}
