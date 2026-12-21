<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - entry cache invalidation
 *
 * GODFILE-05 split: the cache-key layout — getCollectionName,
 * invalidateCache, invalidateTemplateCaches. Reason: these change when a
 * cache key's shape changes; the entry itself does not.
 *
 * The trait is the seam that moves instance-state code with ZERO
 * substitution: the invalidation reads protected filename/collection.
 * Bodies verbatim.
 */
trait EntryCache
{
    protected function getCollectionName(): string
    {
        return $this->collection ? $this->collection->slug() : 'unknown';
    }

    protected function invalidateCache(): void
    {
        // Discovery bodies have dynamic sitemap and per-locale feed keys.
        // Generation invalidation covers the complete set and is not gated by
        // the cache flag: a body cached before a write must not survive it.
        Discovery::clearCache();

        // Keep the entry/list cache's established disabled-cache behavior;
        // discovery above still invalidates a body warmed before a flag change.
        if (!cache_enabled()) {
            return;
        }

        $collectionName = $this->getCollectionName();
        $locale = $this->locale();
        cache()->forget('entry:' . $collectionName . ':' . $this->filename . ':' . $locale);
        // Invalidate collection-level caches for ALL locale variants
        $locales = config('locale.available_locales', ['en']);
        foreach ($locales as $loc) {
            cache()->forget('collection:entries:' . $collectionName . ':' . $loc);
            cache()->forget('collection:published:' . $collectionName . ':' . $loc);
        }
        // Invalidate template caches for this entry
        $this->invalidateTemplateCaches();
    }

    /**
     * Invalidate template caches for this entry.
     * Uses targeted cache invalidation instead of O(n*m) file scanning.
     */
    protected function invalidateTemplateCaches(): void
    {
        if (!cache_enabled()) {
            return;
        }

        $collectionName = $this->getCollectionName();

        $slug = $this->slug();

        // Invalidate all cache entries for this entry and collection
        // This is O(1) per key instead of O(n*m) file scanning
        $cache = cache();

        // Entry-specific cache keys
        $cache->forget('entry:' . $collectionName . ':' . $slug);
        $cache->forget('entry:published:' . $collectionName . ':' . $slug);

        // Collection cache keys
        $cache->forget('collection:entries:' . $collectionName);
        $cache->forget('collection:published:' . $collectionName);

        // Template cache for this entry (all templates). BASE_PATH-anchored
        // fallback: a __DIR__-relative path would silently point into the wrong
        // tree if this file ever moves (PILLAR-04: modules/content/src/entries/).
        $templateDir = defined('SITE_TEMPLATES_DIR') ? SITE_TEMPLATES_DIR : BASE_PATH . '/site/templates';
        foreach (glob($templateDir . '/*.php') as $templateFile) {
            $templateKey = md5($templateFile);
            $cache->forget('template:' . $templateKey . ':' . $slug);
        }
    }
}
