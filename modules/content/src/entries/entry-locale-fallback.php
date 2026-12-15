<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\ContentReader;

/**
 * gestalt - entry locale fallback
 *
 * QUALITY-08 split 8: the stateless half of the entry locale lifecycle —
 * which file the default-locale fallback reads, and what it parses from it.
 * Split 4 moved the filename GRAMMAR here-adjacent (EntryFilename); this class
 * moves the fallback FLOW. Both stay stateless statics taking the entry's
 * identity (directory, filename, locale) as parameters — the instance state
 * (fallbackLoaded, defaultLocaleFields) never leaves Entry: load() answers
 * null for the early-return paths and the fields array otherwise, and the
 * delegating caller in Entry applies the writes.
 *
 * The field grammar is ContentReader::read() (core/utils/content-reader.php,
 * FORMAT-01): Entry's private extractFields() was a character-identical copy
 * of the block-era read (measured 2026-12-09, normalised diff: IDENTICAL) and
 * is deleted with this move — the same class already used both parsers for
 * one grammar (fieldsOnDisk() read the shared helper,
 * loadDefaultLocaleFields() the copy). The agreement is pinned by
 * EntryLocaleFallbackTest::testLoadAgreesWithTheUnifiedReader.
 */
class EntryLocaleFallback
{
    /**
     * Resolve the file path of the default-locale variant of an entry, if any.
     *
     * Tries the suffix-less filename first (e.g. `slug.md`), then the explicit
     * default-locale suffix (e.g. `slug.en.md`) for setups where the default
     * locale is still filed with its own suffix.
     *
     * Moved from Entry::defaultLocaleFilePath() — the grammar was already
     * EntryFilename's (split 4); Entry keeps a thin private delegation because
     * the body has two call sites (the fallback loader and the translations
     * report), the parseFilename-seam pattern.
     *
     * @param string $directory The entry's directory.
     * @param string $filename  The entry's filename.
     * @return string|null Absolute file path, or null if no default-locale file exists.
     */
    public static function defaultLocaleFilePath(string $directory, string $filename): ?string
    {
        $defaultLocale = config('locale.default_locale', 'en');
        $parsed = EntryFilename::parse($filename);
        $date = $parsed['date'];
        $slug = $parsed['slug'];

        $candidate = EntryFilename::withoutLocale($date, $slug);
        $path = $directory . '/' . $candidate;
        if (is_file($path)) {
            return $path;
        }

        $candidate = EntryFilename::withLocale($date, $slug, $defaultLocale);
        $path = $directory . '/' . $candidate;
        return is_file($path) ? $path : null;
    }

    /**
     * The default-locale fields for fallback resolution, or null when no
     * default-locale file was read.
     *
     * Moved from Entry::loadDefaultLocaleFields(): the locale===default early
     * return, the missing-file return and the unreadable-file return all answer
     * null; the delegating caller in Entry sets fallbackLoaded unconditionally
     * and assigns the array only when one came back — the observable behaviour
     * is the one EntryLocaleBehaviourTest's split-8 characterisation tests pin.
     *
     * @param string      $directory The entry's directory.
     * @param string      $filename  The entry's filename.
     * @param string|null $locale    The entry's locale (null = undetected).
     * @return array<string,string>|null Field name => trimmed value, or null.
     */
    public static function load(string $directory, string $filename, ?string $locale): ?array
    {
        $defaultLocale = config('locale.default_locale', 'en');
        if ($locale === $defaultLocale) {
            return null;
        }

        $path = self::defaultLocaleFilePath($directory, $filename);
        if ($path === null) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }

        return ContentReader::read($raw, $path);
    }
}
