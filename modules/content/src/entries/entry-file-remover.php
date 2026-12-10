<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - entry file remover
 *
 * QUALITY-08 split 8: the disk mechanics of the entry deletion lifecycle —
 * which files match an entry's grammar, and their removal. The recoverability
 * policy stays in Entry (the row's seam logic): trash routing, the
 * revision-before-destructive-delete order, the `exists` write and the cache
 * invalidation. This class changes for grammar/filesystem reasons only, never
 * for recoverability reasons — it answers whether anything was removed, and
 * the delegating caller in Entry applies the entry's own state changes.
 *
 * The grammar is EntryFilename's (split 4): variantPattern() and withLocale().
 */
class EntryFileRemover
{
    /**
     * Delete all locale variants of one entry from disk.
     *
     * Finds files matching the base slug (e.g., "2024-03-15.my-entry.md",
     * "2024-03-15.my-entry.en.md", "2024-03-15.my-entry.de.md") and removes
     * them all to prevent orphaned translation files.
     *
     * Moved from Entry::deleteAllVariants() — the mechanics verbatim, including
     * the pinned-as-is contracts: a missing directory answers true (nothing
     * left to delete), a directory without matching variants answers false,
     * and the Log warning fires only when every removal failed.
     *
     * @param string $directory The entry's directory.
     * @param string $filename  The entry's filename.
     * @return bool True when at least one file was removed.
     */
    public static function deleteAllVariants(string $directory, string $filename): bool
    {
        $parsed = EntryFilename::parse($filename);
        $date = $parsed['date'];
        $slug = $parsed['slug'];

        // Build regex to match all locale variants of this entry
        // (grammar: EntryFilename::variantPattern, QUALITY-08 split 4)
        $pattern = EntryFilename::variantPattern($date, $slug);

        if (!is_dir($directory)) {
            return true;
        }

        $deleted = false;
        $scanErrors = 0;
        foreach (scandir($directory) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            if (preg_match($pattern, $file)) {
                $filePath = $directory . '/' . $file;
                if (@unlink($filePath)) {
                    $deleted = true;
                } else {
                    $scanErrors++;
                }
            }
        }

        if ($scanErrors > 0 && !$deleted) {
            Log::warning('Failed to delete all entry variants', [
                'directory' => $directory,
                'filename' => $filename,
                'scanErrors' => $scanErrors,
            ]);
        }

        return $deleted;
    }

    /**
     * Delete a single locale's translation file for one entry.
     *
     * Unlike deleteAllVariants(), which removes ALL locale variants, this
     * removes only the "{slug}.{locale}.md" variant file (same naming scheme as
     * cloneToLocale()), leaving the default-locale file and all other
     * translations untouched.
     *
     * Moved from Entry::deleteTranslationFile() — the mechanics verbatim; the
     * cache invalidation stays in the delegating caller (it is the entry's
     * state, not the disk's).
     *
     * @param string $directory The entry's directory.
     * @param string $filename  The entry's filename.
     * @param string $locale    The translation's locale.
     * @return bool True when the file existed and was removed.
     */
    public static function deleteTranslationFile(string $directory, string $filename, string $locale): bool
    {
        $parsed = EntryFilename::parse($filename);
        $date = $parsed['date'];
        $slug = $parsed['slug'];

        $translationFilename = EntryFilename::withLocale($date, $slug, $locale);

        $filePath = $directory . '/' . $translationFilename;
        if (!is_file($filePath)) {
            return false;
        }

        return @unlink($filePath);
    }
}
