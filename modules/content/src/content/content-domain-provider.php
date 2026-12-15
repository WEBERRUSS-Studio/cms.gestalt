<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The content module's implementation of the Core ContentProvider contract
 * (PILLAR-08 Groups B+C). Declared in module.json ("content-provider");
 * ModuleRegistry resolves it, and the router/renderer use it instead of
 * naming Page/Site/Collection/Entry themselves.
 *
 * Every method is a thin delegation to this module's own classes — the
 * behaviour the router and renderer had when Core named them directly is
 * unchanged; only the names left Core. Return types are narrowed to the
 * concrete classes (the interface declares `object`; PHP checks the
 * covariance when this class loads).
 */
class ContentDomainProvider implements ContentProvider
{
    public function site(): Site
    {
        return new Site();
    }

    public function collectionByName(string $name): ?Collection
    {
        return Collection::findByName($name);
    }

    public function hasContentFile(string $directory): bool
    {
        return PageDiscovery::hasContentFile($directory);
    }

    public function page(string $directory, string $slug, ?string $locale): Page
    {
        return new Page($directory, $slug, null, $locale);
    }

    public function pageDirectories(): array
    {
        return PageDiscovery::contentDirectories();
    }

    /**
     * DES-09 — the discovery path's URL set. The pages come first in the
     * store's own stable order (the homepage is the router's first content
     * directory), then the published entries of every non-globals collection
     * (the globals singleton holds page-wide values — it is not a page).
     * lastmod is the content file's mtime, the module's own file knowledge.
     *
     * @return list<array{path: string, lastmod: int|null}>
     */
    public function sitemapUrls(): array
    {
        $urls = [];
        $first = true;
        foreach ($this->pageDirectories() as $dir) {
            $parts = explode('.', basename($dir), 2);
            if (!isset($parts[1]) || !$this->hasContentFile($dir)) {
                continue;
            }
            $urls[] = [
                'path' => $first ? '' : '/' . $parts[1],
                'lastmod' => $this->dirLastModified($dir),
            ];
            $first = false;
        }

        foreach (Collection::all() as $collection) {
            if ($collection->isGlobals() || !$collection->exists()) {
                continue;
            }
            foreach ($collection->getEntries()->published() as $entry) {
                $path = $entry->getFilePath();
                $urls[] = [
                    'path' => '/' . $collection->slug() . '/' . $entry->slug(),
                    'lastmod' => is_file($path) ? (filemtime($path) ?: null) : null,
                ];
            }
        }

        return $urls;
    }

    /**
     * DES-09 — one collection's feed items, newest first, published only.
     * The excerpt rides verbatim (the entry's own excerpt field); the
     * serializer escapes it. An entry without a date field falls back to
     * its file's mtime — the feed always names a date.
     *
     * @return list<array{slug: string, title: string, date: string, excerpt: string}>
     */
    public function feedItems(string $collectionSlug, ?string $locale): array
    {
        $collection = $this->collectionByName($collectionSlug);
        if ($collection === null || $collection->isGlobals() || !$collection->exists()) {
            return [];
        }

        $items = [];
        foreach ($collection->getEntries($locale)->published()->sortByDate('desc') as $entry) {
            $date = $entry->date('c');
            if ($date === '') {
                $path = $entry->getFilePath();
                $date = is_file($path) ? gmdate('c', (int) filemtime($path)) : '';
            }
            $items[] = [
                'slug' => $entry->slug(),
                'title' => (string) $entry->title(),
                'date' => (string) $date,
                'excerpt' => (string) $entry->get('excerpt', ''),
            ];
        }

        return $items;
    }

    /** The newest mtime among a directory's markdown files, null when unmeasurable. */
    private function dirLastModified(string $dir): ?int
    {
        $latest = null;
        foreach (glob($dir . '/*.md') ?: [] as $file) {
            $mtime = filemtime($file);
            if ($mtime !== false && ($latest === null || $mtime > $latest)) {
                $latest = $mtime;
            }
        }

        return $latest;
    }
}