<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - collection locale view
 *
 * GODFILE-06 split: the locale grouping and the coverage counting —
 * getEntries' base-slug grouping with the default-locale fallback, and
 * getTranslationCoverage's per-locale counts. Reason: these change when a
 * locale grouping rule changes; the collection's identity and read path do
 * not.
 *
 * Pure statics over the entry data, config() read globally (the EntryView
 * precedent) — Collection keeps its two surfaces as delegators. Bodies
 * verbatim; the one dead local the original carried travels with them and
 * is named in the PR, not silently dropped.
 */
class CollectionLocaleView
{
    /**
     * The entries of this collection in one locale: the base-slug group's
     * variant of the requested locale when it exists, otherwise the
     * default-locale variant (the fallback the original carried).
     *
     * @param EntryList $entryList The collection's scanned entries.
     * @param string|null $locale The requested locale; null means the default.
     */
    public static function groupEntries(EntryList $entryList, ?string $locale = null): EntryList
    {
        if ($locale === null) {
            $locale = config('locale.default_locale', 'en');
        }

        $allEntries = $entryList->toArray();
        $grouped = [];
        $defaultLocale = config('locale.default_locale', 'en');

        foreach ($allEntries as $entry) {
            $parsed = pathinfo($entry->filename(), PATHINFO_FILENAME);
            $baseSlug = $parsed;
            if (preg_match('/^(.+)\.([a-z]{2}(?:-[a-z]{2})?)$/', $parsed, $match)) {
                $availableLocales = config('locale.available_locales', ['en']);
                if (in_array($match[2], $availableLocales)) {
                    // It is a locale variant
                } else {
                    $baseSlug = $match[1];
                }
            }
            $grouped[$baseSlug][] = $entry;
        }

        $result = [];
        foreach ($grouped as $baseSlug => $entries) {
            $found = false;
            foreach ($entries as $entry) {
                if ($entry->locale() === $locale) {
                    $result[] = $entry;
                    $found = true;
                    break;
                }
            }
            if (!$found && $locale !== $defaultLocale) {
                foreach ($entries as $entry) {
                    if ($entry->locale() === $defaultLocale) {
                        $result[] = $entry;
                        $found = true;
                        break;
                    }
                }
            }
            if ($found) continue;
        }

        usort($result, fn(Entry $a, Entry $b) => strcmp($a->id(), $b->id()));
        return new EntryList($result);
    }

    /**
     * Translation coverage counts per locale.
     *
     * Counts how many entries have a translation for each available locale.
     * Uses Entry::getAvailableLocales() for consistency with the rest of
     * the system.
     *
     * @param list<Entry> $entries The collection's scanned entries.
     * @return array Associative array keyed by locale code, each value has ['count' => int].
     */
    public static function coverage(array $entries): array
    {
        $availableLocales = config('locale.available_locales', ['en']);
        $defaultLocale = config('locale.default_locale', 'en');

        $coverage = [];
        foreach ($availableLocales as $locale) {
            $coverage[$locale] = ['count' => 0];
        }

        foreach ($entries as $entry) {
            $entryLocales = $entry->getAvailableLocales();
            foreach ($entryLocales as $loc) {
                if (isset($coverage[$loc])) {
                    $coverage[$loc]['count']++;
                }
            }
        }

        return $coverage;
    }
}
