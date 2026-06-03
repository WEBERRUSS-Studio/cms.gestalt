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
        // site has no parent; content/ is its directory
        $this->directory = defined('CONTENT_DIR') ? CONTENT_DIR : __DIR__ . '/../../content';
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
        $locale = $GLOBALS['locale'] ?? config('site.language', 'en');

        if (cache_enabled()) {
            $cached = cache()->get('site:children:' . $locale);
            if (is_array($cached)) {
                return $this->reconstructPages($cached, null);
            }
        }

        $children = $this->scanChildren();

        if (cache_enabled()) {
            $data = $this->serializePages($children);
            cache()->set('site:children:' . $locale, $data);
        }

        return $children;
    }

    public function pages(?string $locale = null): PageList
    {
        if ($locale === null) {
            $locale = $GLOBALS['locale'] ?? config('site.language', 'en');
        }

        if (cache_enabled()) {
            $cached = cache()->get('site:pages:' . $locale);
            if (is_array($cached)) {
                return new PageList($this->reconstructPages($cached, null));
            }
        }

        $all = [];

        foreach ($this->children($locale) as $child) {
            $all[] = $child;
            foreach ($child->descendants() as $desc) {
                $all[] = $desc;
            }
        }

        if (cache_enabled()) {
            $data = $this->serializePages($all);
            cache()->set('site:pages:' . $locale, $data);
        }

        return new PageList($all);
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
     */
    public static function clearCache(): void
    {
        if (cache_enabled()) {
            cache()->forget('site:children');
            cache()->forget('site:pages');
        }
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

    public function home(): ?Page
    {
        $homepageSlug = app()->config('site.homepage', 'home');
        return $this->findBySlug($homepageSlug) ?? $this->children()->first();
    }

    public function config(): array
    {
        $configFile = defined('SITE_DIR')
            ? SITE_DIR . '/config.php'
            : __DIR__ . '/../../site/config.php';

        if (file_exists($configFile)) {
            return include $configFile;
        }

        return [
            'site'  => ['title' => 'My Website', 'description' => '', 'language' => 'en'],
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
