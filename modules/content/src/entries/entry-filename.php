<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\ContentReader;

/**
 * The entry filename grammar, in one place.
 *
 * QUALITY-08 split 4: this grammar was written six times inside
 * modules/content/src/entries/entry.php — parseFilename(), the two locale
 * suffix regexes in getAvailableLocales(), the "{date}.{slug}.{locale}.md"
 * construction in cloneToLocale() and deleteTranslationFile(), the variant
 * pattern in deleteAllVariants() and the default-locale filenames in
 * defaultLocaleFilePath(). Same strings, six copies, one file. The move is
 * pure: every regex and construction below is byte-identical to the copy it
 * replaces; Entry keeps the behaviour (filesystem IO, state, scanning
 * orchestration) and delegates the grammar.
 *
 * The locale suffix is only recognised when it is a CONFIGURED locale —
 * "entry.fr.md" on an en/de site keeps "entry.fr" as its slug. That is
 * parse() behaviour, not a bug to fix here (pure-move rule).
 *
 * Collection::entries()/lazyFind() carry a second, config-driven spelling of
 * part of this grammar (".({available_locales}).md$"). Recorded as a finding,
 * NOT unified here: unifying would change listing behaviour, which is the
 * opposite of a pure move.
 */
final class EntryFilename
{
    /**
     * The locale suffix, spelled exactly as the copies in entry.php spelled
     * it: a two-letter pair, optionally followed by a region pair. Two
     * constants because parse() captured the pair ONLY ("entry.pt-br" matched
     * locale "pt" there), while the other two copies captured pair+region —
     * composing one constant would have silently changed that.
     */
    public const LOCALE_PAIR = '[a-z]{2}';
    public const LOCALE_REGION = '(?:-[a-z]{2})?';

    /**
     * Split an entry filename into date, slug and locale.
     *
     * Supports YYYY-MM-DD.slug and YYYY-MM-DD-slug forms, with or without a
     * configured-locale suffix. Moved verbatim from Entry::parseFilename().
     *
     * @param string $filename The filename, with or without .md.
     * @return array{date: string, slug: string, locale: string|null}
     */
    public static function parse(string $filename): array
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);

        // Support both YYYY-MM-DD.slug and YYYY-MM-DD-slug formats
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[.\-](.+)$/', $name, $match)) {
            $slug = $match[2];
            $locale = null;
            // Check for locale suffix: slug.de or slug.en
            if (preg_match('/^(.+)\.(' . self::LOCALE_PAIR . ')' . self::LOCALE_REGION . '$/', $slug, $localeMatch)) {
                $availableLocales = config('locale.available_locales', ['en']);
                if (in_array($localeMatch[2], $availableLocales)) {
                    $slug = $localeMatch[1];
                    $locale = $localeMatch[2];
                }
            }
            return ['date' => $match[1], 'slug' => $slug, 'locale' => $locale];
        }
        // For non-dated filenames, check for locale suffix
        $locale = null;
        if (preg_match('/^(.+)\.(' . self::LOCALE_PAIR . ')' . self::LOCALE_REGION . '$/', $name, $localeMatch)) {
            $availableLocales = config('locale.available_locales', ['en']);
            if (in_array($localeMatch[2], $availableLocales)) {
                $name = $localeMatch[1];
                $locale = $localeMatch[2];
            }
        }
        return ['date' => '', 'slug' => $name, 'locale' => $locale];
    }

    /**
     * The locale-variant filename: "{date}.{slug}.{locale}.md" or
     * "{slug}.{locale}.md". The construction cloneToLocale() and
     * deleteTranslationFile() each wrote inline.
     */
    public static function withLocale(string $date, string $slug, string $locale): string
    {
        return $date !== '' ? "{$date}.{$slug}.{$locale}.md" : "{$slug}.{$locale}.md";
    }

    /**
     * The suffix-less filename: "{date}.{slug}.md" or "{slug}.md".
     * The construction defaultLocaleFilePath() wrote inline.
     */
    public static function withoutLocale(string $date, string $slug): string
    {
        return $date !== '' ? "{$date}.{$slug}.md" : "{$slug}.md";
    }

    /**
     * The pattern matching EVERY locale variant of one entry (dated or not),
     * as deleteAllVariants() built it inline.
     */
    public static function variantPattern(string $date, string $slug): string
    {
        if ($date !== '') {
            // Dated entries: YYYY-MM-DD.slug.md or YYYY-MM-DD-slug.md (with optional .locale)
            return '/^' . preg_quote($date, '/') . '[.\-]' . preg_quote($slug, '/')
                . '(?:\.(' . self::LOCALE_PAIR . self::LOCALE_REGION . ')?)?\.md$/';
        }
        // Non-dated entries: slug.md (with optional .locale)
        return '/^' . preg_quote($slug, '/') . '(?:\.(' . self::LOCALE_PAIR . self::LOCALE_REGION . ')?)?\.md$/';
    }

    /**
     * The locales an entry file family has on disk.
     *
     * Moved verbatim from Entry::getAvailableLocales(): the primary scan matches
     * the filename grammar, the secondary scan finds translations whose slug
     * changed by looking for their source_id. $stableId is what the body used
     * to read via $this->get('___id') behind a $this->has('___id') guard.
     *
     * @param string $directory The collection directory.
     * @param string $filename  This entry's filename.
     * @param mixed  $stableId  The ___id field value, or null when the entry has
     *                          none. Mixed, not ?string: the moved body read it
     *                          through get() (mixed) and interpolated it — same
     *                          value, same interpolation, no new coercion.
     * @return string[] Distinct locale codes, default locale included for the base file.
     */
    public static function availableLocales(string $directory, string $filename, mixed $stableId): array
    {
        // The moved body opened with `$baseName = pathinfo($filename, ...)` —
        // assigned and never read anywhere in the file (measured: one
        // occurrence). Dead local, deleted with this record, not carried into
        // the new home.
        $parsed = self::parse($filename);

        $locales = [];
        if (is_dir($directory)) {
            $locales = self::scanByFilename($directory, $parsed['slug'], $parsed['date']);
        }

        // Secondary scan: If this entry has a stable ID, search for any file that references it as source_id.
        // This prevents "orphaned" translations if the slug/filename changed.
        if ($stableId !== null) {
            $locales = array_merge($locales, self::scanByStableId($directory, $stableId));
        }

        return array_values(array_unique($locales));
    }

    /**
     * The primary scan of availableLocales(): the directory walk answering an
     * entry's locales from filenames alone — dated variants, undated variants,
     * and the base file ("date.slug", "date-slug" and "slug" shapes). Extracted
     * because availableLocales() measured 55 lines once the undated base file
     * contributed the default locale (EXIT-10 — the date used to be required,
     * so an undated entry answered [] and the manifest's route inventory
     * dropped it while the router served it): the same split shape
     * scanByStableId() took, back under the 50-line method rule.
     *
     * @return string[] Locale codes found by filename.
     */
    private static function scanByFilename(string $directory, string $slug, string $date): array
    {
        $locales = [];
        foreach (scandir($directory) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            if (pathinfo($file, PATHINFO_EXTENSION) !== 'md') {
                continue;
            }

            $fileName = pathinfo($file, PATHINFO_FILENAME);

            // Match dated entries: 2024-07-05.slug.{locale} or 2024-07-05-slug.{locale}
            if ($date !== '' && preg_match('/^' . preg_quote($date, '/') . '[.\-]' . preg_quote($slug, '/') . '\.(' . self::LOCALE_PAIR . self::LOCALE_REGION . ')$/', $fileName, $match)) {
                $locales[] = $match[1];
            }
            // Match non-dated entries: slug.{locale}
            elseif ($date === '' && preg_match('/^' . preg_quote($slug, '/') . '\.(' . self::LOCALE_PAIR . self::LOCALE_REGION . ')$/', $fileName, $match)) {
                $locales[] = $match[1];
            }
            // Match the base file — the entry's own file, dated or undated.
            // The file's presence is the default-locale contribution, not the
            // date (EXIT-10).
            elseif (
                ($date !== '' && preg_match('/^' . preg_quote($date, '/') . '[.\-]' . preg_quote($slug, '/') . '$/', $fileName))
                || ($date === '' && $fileName === $slug)
            ) {
                $locales[] = config('locale.default_locale', 'en');
            }
        }

        return $locales;
    }

    /**
     * The secondary scan of availableLocales(), extracted because the moved body
     * with it measured 59 lines (over the 50-line rule; the baseline may only
     * shrink, so the body is split instead of listed).
     *
     * A file references the stable id when its fields carry
     * source_id = the id — checked with ContentReader::read(), the reader
     * Entry::load itself uses, so the reference grammar lives in one place
     * (QUALITY-25 unified the writers, QUALITY-26 the reference check). The
     * scan used to search for the literal "source_id: {$id}" — a shape no CMS
     * writer ever produced, which is why the orphaned-translation protection
     * its comment promised never worked (row QUALITY-26). The literal shape
     * is deliberately NOT answered to any more: one grammar, no string luck.
     * The JSON hash line ("source_id":"{id}") is not scanned either —
     * cloneToLocale() always writes the field, so a reference file always
     * carries it; a second shape here would be a second grammar for a case
     * that does not occur on the path.
     *
     * @param string $directory The collection directory.
     * @param mixed  $stableId  The ___id value to look for.
     * @return string[] Locale codes found via source_id references.
     */
    private static function scanByStableId(string $directory, mixed $stableId): array
    {
        $locales = [];
        foreach (scandir($directory) as $file) {
            if ($file === '.' || $file === '..') continue;
            if (pathinfo($file, PATHINFO_EXTENSION) !== 'md') continue;

            $filePath = $directory . '/' . $file;
            $content = @file_get_contents($filePath);
            $fields = $content ? ContentReader::read($content, $filePath) : [];
            if (($fields['source_id'] ?? null) === (string) $stableId) {
                $parsedFile = self::parse($file);
                if ($parsedFile['locale']) {
                    $locales[] = $parsedFile['locale'];
                } else {
                    $locales[] = config('locale.default_locale', 'en');
                }
            }
        }

        return $locales;
    }
}
