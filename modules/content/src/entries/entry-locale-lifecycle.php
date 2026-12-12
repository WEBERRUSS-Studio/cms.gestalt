<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - entry locale lifecycle
 *
 * GODFILE-05 split: the locale lifecycle operation the baseline's own
 * history named — cloneToLocale. QUALITY-08 splits 4 and 8 already took
 * the filename grammar (EntryFilename) and the stateless fallback/deletion
 * mechanics (EntryLocaleFallback, EntryFileRemover) out; this is the
 * instance-side remainder.
 *
 * Two adaptations the public surface forces, both pinned by the net:
 *  - the raw field set arrives as the parameter (the source's protected
 *    `$fields`; Entry::cloneToLocale() hands it over), and the copy loop
 *    writes through the public set() instead of the direct property write.
 *    Equivalent, measured: the target file does not exist yet, so the
 *    write path merges the whole loaded field set anyway (the `$onDisk ===
 *    []` arm), dirty keys are re-applied with the same values, and save()
 *    clears dirty — the end state is identical.
 *  - the filename parse reaches EntryFilename::parse() directly (the
 *    Entry-side method is itself a delegation, QUALITY-08 split 4).
 */
class EntryLocaleLifecycle
{
    /**
     * Clone an entry to a new locale: a new file with the locale suffix,
     * carrying every field except those the blueprint excludes from
     * cloning (default: date, slug).
     */
    public static function cloneTo(Entry $entry, string $locale, array $fields): Entry
    {
        if ($entry->hasTranslation($locale)) {
            throw new \RuntimeException("Translation already exists for locale: {$locale}");
        }

        $parsed = EntryFilename::parse($entry->filename());
        $date = $parsed['date'];
        $slug = $parsed['slug'];

        // Build new filename with locale suffix (grammar: EntryFilename)
        $newFilename = EntryFilename::withLocale($date, $slug, $locale);

        // Get clone excludes from blueprint
        $excludes = ['date', 'slug'];
        $collection = $entry->collection();
        if ($collection !== null) {
            $blueprint = $collection->blueprint();
            $blueprintExcludes = $blueprint->cloneExcludes();
            if (is_array($blueprintExcludes)) {
                $excludes = $blueprintExcludes;
            }
        }

        // Create new entry with same fields (minus excluded ones)
        $newEntry = new Entry($entry->directory(), $newFilename, $collection, $locale);

        // Propagate stable ID for i18n stability
        if ($entry->has('___id')) {
            $newEntry->set('source_id', $entry->get('___id'));
        }

        foreach ($fields as $key => $value) {
            if (!in_array($key, $excludes, true)) {
                $newEntry->set($key, $value);
            }
        }

        // Save to disk to actually create the translation
        if ($newEntry->save() === false) {
            throw new \RuntimeException("Failed to create translation file for locale: {$locale}");
        }

        return $newEntry;
    }
}
