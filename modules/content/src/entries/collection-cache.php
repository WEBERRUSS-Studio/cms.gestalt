<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - collection entry-list cache
 *
 * GODFILE-06 split: the cache-key layout and the serialize/reconstruct
 * round-trip — ck, loadCachedEntries, serializeEntries, reconstructEntries,
 * clearCache. Reason: these change when a cache key's shape changes; the
 * collection's identity and read path do not.
 *
 * The trait is the seam that moves instance-state code with ZERO
 * substitution: the cached read walks the entry accessors of whatever the
 * loader produced. GODFILE-05 EntryCache precedent. Bodies verbatim.
 */
trait CollectionCache
{
    protected function ck(string $type): string {
        $locale = Locale::current();
        return "collection:{$type}:{$this->name}:{$locale}";
    }

    protected function loadCachedEntries(string $type, callable $loader): EntryList
    {
        $cacheKey = $this->ck($type);
        if (cache_enabled()) {
            $cached = cache()->get($cacheKey);
            if (is_array($cached)) return new EntryList($this->reconstructEntries($cached));
        }
        $entries = $loader();
        if (cache_enabled()) {
            $data = is_array($entries) ? $this->serializeEntries($entries) : $this->serializeEntries($entries->toArray());
            cache()->set($cacheKey, $data);
        }
        return is_array($entries) ? new EntryList($entries) : $entries;
    }

    protected function serializeEntries(array $entries): array
    {
        // Only what reconstructEntries() reads (QUALITY-74): the entry file
        // itself is re-opened on reconstruction, so full field data in the
        // blob was dead weight — measured at the scale fixture's entry shape
        // it is ~2.5× the payload, pulling the 1 MB store ceiling down the
        // scale curve (the table and the N=3 000 numbers live with the
        // second bound: ScaleTripwireTest and docs/performance.md).
        $result = [];
        foreach ($entries as $entry) {
            $result[] = [
                'directory' => $entry->directory(),
                'filename' => $entry->filename(),
            ];
        }
        return $result;
    }

    protected function reconstructEntries(array $data): array
    {
        $entries = [];
        foreach ($data as $item) {
            $entries[] = new Entry($item['directory'], $item['filename'], $this);
        }
        return $entries;
    }

    /**
     * Invalidate the cached entry lists of a collection.
     *
     * The keys are written per locale (see ck(): "collection:{type}:{name}:{locale}"),
     * so forgetting only Locale::current() left every other language serving an
     * entry that had just been created, updated, deleted or restored — the panel
     * kept showing a row that no longer exists until another request happened to
     * run in that locale. The site caches had the same mistake before
     * Site::clearCache() was tagged.
     */
    public static function clearCache(string $name): void
    {
        // Discovery keys are dynamic; the generation covers every warm body,
        // including one written while caching was enabled before this write was made.
        Discovery::clearCache();

        if (!cache_enabled()) {
            return;
        }

        $locales = (array) config('locale.available_locales', ['en']);
        $current = Locale::current();
        if (!in_array($current, $locales, true)) {
            $locales[] = $current;
        }

        foreach ($locales as $locale) {
            cache()->forget("collection:entries:{$name}:{$locale}");
            cache()->forget("collection:published:{$name}:{$locale}");
        }
    }
}
