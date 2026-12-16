<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - site
 *
 * Represents the entire site structure.
 */

class Site extends Page
{
    public function __construct()
    {
        // site has no parent; content/ is its directory. CONTENT_DIR is the only
        // spelling: every context that constructs Site defines it (the three web
        // entry points, api/bootstrap, tests/bootstrap — measured across all
        // `new Site(` call sites), and ContentIsolationTest keeps content-path
        // fallbacks out of production code. A __DIR__-relative fallback would
        // silently point into the wrong tree once this file moves (PILLAR-04:
        // modules/content/src/pages/) — the failure mode this avoids.
        $this->directory = CONTENT_DIR;
        $this->slug = '';
        $this->loadBlueprint();
    }

    public function children(): PageList
    {
        if (empty($this->children)) {
            $this->children = $this->loadChildren();
        }

        return new PageList($this->children);
    }

    /**
     * Load children from cache or scan from disk.
     */
    protected function loadChildren(): array
    {
        $locale = Locale::current();

        if (cache_enabled()) {
            $cached = cache()->get('site:children:' . $locale);
            if (is_array($cached)) {
                return $this->reconstructPages($cached, null);
            }
        }

        $children = $this->scanChildren();

        if (cache_enabled()) {
            $data = $this->serializePages($children);
            // Tagged with "site" so clearCache() can drop every locale variant at
            // once: the keys carry a locale suffix, and forgetting bare key names
            // left all of them in place.
            cache()->setWithTags('site:children:' . $locale, $data, ['site']);
        }

        return $children;
    }

    public function pages(?string $locale = null): PageList
    {
        if ($locale === null) {
            $locale = Locale::current();
        }

        if (cache_enabled()) {
            $cached = cache()->get('site:pages:' . $locale);
            if (is_array($cached)) {
                return new PageList($this->reconstructPages($cached, null));
            }
        }

        $all = [];

        // Scan all children directories once, then create locale-aware page instances.
        foreach ($this->children() as $child) {
            // For each child directory, load the page with the requested locale if available.
            $loadedPage = $this->loadPageWithLocale($child, $locale);
            $all[] = $loadedPage;

            // Recursively handle descendants with the same locale logic.
            foreach ($loadedPage->descendants() as $desc) {
                $all[] = $this->loadPageWithLocale($desc, $locale);
            }
        }

        if (cache_enabled()) {
            $data = $this->serializePages($all);
            cache()->setWithTags('site:pages:' . $locale, $data, ['site']);
        }

        return new PageList($all);
    }

    /**
     * Load a page with locale awareness.
     *
     * If the requested locale has a translation file (index.{locale}.md),
     * creates a new Page instance with that locale. Otherwise falls back
     * to the default locale version.
     */
    protected function loadPageWithLocale(Page $page, string $locale): Page
    {
        if ($locale === config('locale.default_locale', 'en')) {
            return $page;
        }

        // Check if a translation file exists for the requested locale
        $localeFile = $page->directory() . '/index.' . $locale . '.md';
        if (file_exists($localeFile)) {
            return new Page($page->directory(), $page->slug(), $page->parent(), $locale);
        }

        // No translation for this locale — return the page as-is (default locale)
        return $page;
    }

    /**
     * Serialize an array of page objects to a cacheable structure.
     */
    protected function serializePages(array $pages): array
    {
        $result = [];
        foreach ($pages as $page) {
            $result[] = [
                'directory' => $page->directory(),
                'slug' => $page->slug(),
            ];
        }
        return $result;
    }

    /**
     * Reconstruct page objects from serialized cache data.
     * Builds parent relationships based on directory structure.
     */
    protected function reconstructPages(array $data, ?Page $parent = null): array
    {
        // First pass: create all pages with null parents
        $pages = [];
        foreach ($data as $item) {
            $page = new Page($item['directory'], $item['slug'], null);
            $pages[$item['slug']] = $page;
        }

        // Second pass: set parent relationships based on directory structure
        foreach ($pages as $slug => $page) {
            $parentDir = dirname($page->directory());
            if ($parentDir !== '.' && $parentDir !== '/') {
                $parentSlug = basename($parentDir);
                // Extract slug from parent dir name (e.g., "01.home" -> "home")
                if (preg_match('/^\d+\.(.+)$/', $parentSlug, $match)) {
                    $parentSlug = $match[1];
                }
                if (isset($pages[$parentSlug])) {
                    $page->setParent($pages[$parentSlug]);
                }
            }
        }

        // Return in original order for children list
        return array_values($pages);
    }

    /**
     * Invalidate site-level caches (children list, full page tree).
     *
     * Both caches are written per locale, so invalidation runs over the tag
     * instead of a key list — and it is not conditional on cache_enabled():
     * forgetting missing entries is free, while gating here would leave stale
     * entries behind when the flag is toggled between requests.
     */
    public static function clearCache(): void
    {
        cache()->forgetTag('site');
        // Entries written before the tag existed, and any caller that used the
        // unsuffixed key.
        cache()->forget('site:children');
        cache()->forget('site:pages');
    }

    /**
     * Find a page by URL path, e.g. 'about' or 'blog/post-slug'.
     */
    public function find(string $url): ?Page
    {
        $url = trim($url, '/');

        if ($url === '') {
            return null;
        }

        $segments = explode('/', $url);
        $page = null;

        foreach ($segments as $segment) {
            if ($segment === '') {
                continue;
            }

            if ($page === null) {
                $page = $this->findBySlug($segment);
            } else {
                $page = $page->find($segment);
                if ($page === null) {
                    return null;
                }
            }
        }

        return $page;
    }

    /**
     * Find a direct child page by its slug.
     */
    public function findBySlug(string $slug): ?Page
    {
        foreach ($this->children() as $child) {
            if ($child->slug() === $slug) {
                return $child;
            }
        }

        return null;
    }

    // QUALITY-97 (issue #526): the dead reader is gone. Site::home() read
    // site.homepage — the key the example config carried — and had zero
    // callers; the router serves "first directory in content/" at `/`
    // (core/router.php). The config no longer promises a door it does not
    // have; the directory-order rule is documented in site/config.example.php.

    /**
     * A page instance for a directory that already exists — the surface
     * api/pages/create.php's own constructor call became (ARCH-11
     * instalment 24, Page left the alias seam). The endpoint owns the
     * gate, the input and the directory; this owns the model object.
     */
    public function newPage(string $directory, string $slug): Page
    {
        return new Page($directory, $slug);
    }

    /**
     * All revisions of one page, sorted by version descending — the read
     * surface the revisions endpoints use (ARCH-11 instalment 7: Revision
     * left the api/ alias seam; the history itself is unchanged). Keyed by
     * slug, not by a Page instance: it answers whether or not the page
     * directory still exists, exactly as the Page statics it replaced did
     * when Page left the seam in instalment 24.
     *
     * @return list<Revision>
     */
    public function pageRevisionHistory(string $pageSlug): array
    {
        return Revision::getPageHistory($pageSlug);
    }

    /** One revision version of one page, or null when it does not exist. */
    public function pageRevision(string $pageSlug, int $version): ?Revision
    {
        return Revision::getPageVersion($pageSlug, $version);
    }

    // Site-level queries whose scans live in the content module's own
    // services (ARCH-11 instalment 4 — the endpoint-side absorption):
    // ActivityFeed walks the content tree (revisions, trash, page mtimes,
    // media counts), ComponentList scans site/components against the template
    // tree. Callers hold the site surface and never name the services. The
    // wire is pinned by ContentBundleEndpointsTest, which drives
    // api/activity/index.php and api/components/index.php through them.

    /** The merged activity list, newest first — unpaginated. */
    public static function activities(): array
    {
        return ActivityFeed::activities();
    }

    /** Real content counts for the dashboard header. */
    public static function stats(): array
    {
        return ActivityFeed::stats();
    }

    /** Every component file, sorted by path, each with the templates using it. */
    public static function components(): array
    {
        return ComponentList::all();
    }

    // Site-level search surface (ARCH-11 instalment 5 — the endpoint-side
    // absorption): the query parse and the search run are the content
    // module's own, behind its search service. Callers hold the site surface
    // and never name the search classes. The wire is pinned by
    // tests/e2e/specs/80-search-ui.spec.js, which drives api/search.php
    // directly — empty-term 400, filter-only 400 and a real term's hits.

    /**
     * The parsed search term of a raw query — '' when the query carries none.
     *
     * This is the probe the search endpoint runs before it resolves
     * collections, so the empty-term 400 still answers before an unknown
     * collection's 404 (the measured order the endpoint keeps).
     */
    public static function searchTerm(string $rawQuery): string
    {
        $probe = new Search([]);
        $probe->fromQuery($rawQuery);

        return $probe->getTerm();
    }

    /**
     * Run the search over the given collections, applying the field filter
     * and the date range. Returns the raw result set — pagination is the
     * caller's response shaping, not the model's.
     *
     * $publishedOnly carries the standing default (EDT-11: the search
     * endpoint's authenticated path flips it to false, scoped to the
     * caller's permissions — the boundary is the endpoint's decision, the
     * surface carries the flag through).
     */
    public static function search(
        array $collections,
        string $rawQuery,
        string $field,
        string $dateFrom,
        string $dateTo,
        int $limit,
        bool $publishedOnly = true
    ): SearchResults {
        $search = new Search($collections);
        $search->fromQuery($rawQuery)->limit($limit)->publishedOnly($publishedOnly);

        if ($field !== '') {
            $search->whereField($field, '');
        }

        if ($dateFrom !== '' || $dateTo !== '') {
            $search->dateRange($dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null);
        }

        return $search->results();
    }

    public function config(): array
    {
        $configFile = site_config_file();

        if (file_exists($configFile)) {
            return include $configFile;
        }

        return [
            'site'  => ['title' => 'My Website', 'description' => ''],
            'users' => [],
        ];
    }

    public function option(string $key, mixed $default = null): mixed
    {
        $config = $this->config();
        return Arr::get($config, $key, $default);
    }

    /**
     * site has no content file — title comes from config.
     */
    public function title(): string
    {
        return $this->option('site.title', 'My Website');
    }
}
