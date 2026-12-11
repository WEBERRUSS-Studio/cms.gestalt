<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\YamlParser;

/**
 * gestalt - page
 *
 * Represents a single page in the site hierarchy.
 */

class Page implements ProviderPage
{
    protected string $directory;
    protected string $slug;
    protected ?string $locale = null;
    protected ?Page $parent = null;
    protected ?Content $content = null;
    protected array $children = [];
    protected ?array $blueprint = null;

    public function __construct(string $directory, string $slug, ?Page $parent = null, ?string $locale = null)
    {
        $this->directory = rtrim($directory, '/\\');
        $this->slug = $slug;
        $this->parent = $parent;
        $this->locale = $locale;

        $this->content = $this->loadContent();
        $this->loadBlueprint();
    }

    /**
     * Get the locale for this page.
     *
     * @param string|null $locale Optional locale to set.
     * @return string|self The locale string or self for chaining.
     */
    public function locale(?string $locale = null): string|self
    {
        if ($locale === null) {
            return $this->locale ?? config('locale.default_locale', 'en');
        }
        $this->locale = $locale;
        return $this;
    }

    /**
     * The same page in another locale, loaded fresh: same directory, slug
     * and parent, the locale's own content file. locale() only re-tags an
     * instance — callers that need the locale's content (the page endpoints'
     * translation reload) reload through here instead of rebuilding the
     * constructor call themselves. ARCH-11 instalment 24 made it the surface.
     */
    public function withLocale(string $locale): self
    {
        return new self($this->directory, $this->slug, $this->parent, $locale);
    }

    /**
     * Load content from cache or from disk.
     */
    protected function loadContent(): Content
    {
        $locale = $this->locale ?? config('locale.default_locale', 'en');
        $defaultLocale = config('locale.default_locale', 'en');
        $contentFile = $this->getContentFilePath();
        $cacheKey = 'page_content:' . md5($this->directory) . ':' . $locale;

        // Fallback: if requested locale file doesn't exist and it's not the default, try default
        if (!is_file($contentFile) && $locale !== $defaultLocale) {
            $fallbackFile = $this->directory . '/index.md';
            if (is_file($fallbackFile)) {
                $locale = $defaultLocale;
                $contentFile = $fallbackFile;
                $cacheKey = 'page_content:' . md5($this->directory) . ':' . $locale;
            }
        }

        // Check mtime-based cache first
        if (cache_enabled() && is_file($contentFile)) {
            $cached = cache()->get($cacheKey);
            if ($cached !== null && is_array($cached) && isset($cached['data'], $cached['mtime'])) {
                $fileMtime = filemtime($contentFile);
                if ($cached['mtime'] == $fileMtime) {
                    $content = new Content($this->directory, $locale);
                    $content->setData($cached['data']);
                    return $content;
                }
            }
        }

        $content = new Content($this->directory, $locale);

        if (cache_enabled() && is_file($contentFile)) {
            cache()->set($cacheKey, [
                'data' => $content->toArray(),
                'mtime' => filemtime($contentFile),
            ], 3600);
        }

        return $content;
    }

    /**
     * Get the content file path, locale-aware.
     *
     * @return string The full path to the content file.
     */
    protected function getContentFilePath(): string
    {
        $locale = $this->locale ?? config('locale.default_locale', 'en');
        if ($locale !== config('locale.default_locale', 'en')) {
            return $this->directory . '/index.' . $locale . '.md';
        }
        return $this->directory . '/index.md';
    }

    /**
     * Get available locales for this page.
     *
     * Delegates to Content which handles filename pattern matching
     * and source_id-based orphan detection.
     *
     * @return array Available locale codes.
     */
    public function getAvailableLocales(): array
    {
        if ($this->content) {
            return $this->content->getAvailableLocales();
        }
        return [];
    }

    /**
     * Check if a translation exists for the given locale.
     *
     * @param string $locale Locale code to check.
     * @return bool True if translation exists.
     */
    public function hasTranslation(string $locale): bool
    {
        return in_array($locale, $this->getAvailableLocales());
    }

    /**
     * Clone this page to a target locale, creating a per-locale content file.
     *
     * Writes index.{locale}.md in the existing page directory (same approach
     * as the Entry model) instead of creating a new locale-suffixed directory.
     *
     * @param string $locale Target locale code.
     * @return self The new page instance pointing to the translated content file.
     * @throws \RuntimeException If translation already exists or source is missing.
     */
    public function cloneToLocale(string $locale): self
    {
        if ($this->hasTranslation($locale)) {
            throw new \RuntimeException("Translation already exists for locale: {$locale}");
        }

        // Clone the current content to a new locale
        $clonedContent = $this->content->cloneToLocale($locale);
        
        // Save the cloned content to disk
        if ($clonedContent->save() === false) {
            throw new \RuntimeException("Failed to create translation file.");
        }

        // Return new page instance with same directory but target locale.
        // Page's one subclass, Site, declares a constructor that takes no
        // arguments — new static on a Site would have silently ignored the
        // locale — and the four callers (api/pages/translate, bulk-translate)
        // reach this on named pages, never on the root (measured). new self is
        // the method's actual contract: the new PAGE instance (ARCH-13 batch 6).
        return new self($this->directory, $this->slug, $this->parent, $locale);
    }

    protected function loadBlueprint(): void
    {
        $blueprintFile = $this->directory . '/_fields.yml';

        if (file_exists($blueprintFile)) {
            $raw = @file_get_contents($blueprintFile);
            if ($raw === false) {
                throw new \RuntimeException('Cannot read blueprint file: ' . $blueprintFile);
            }
            $this->blueprint = YamlParser::parse($raw);
        }
    }

    /**
     * Returns the Blueprint for this page.
     * Reads from _fields.yml if present, otherwise returns an empty blueprint.
     */
    public function blueprint(): Blueprint
    {
        if ($this->blueprint === null) {
            return new Blueprint();
        }
        $fields = $this->blueprint['fields'] ?? [];
        $bp = new Blueprint();
        if (!empty($fields)) {
            $bp->parse(['fields' => $fields]);
        }
        return $bp;
    }

    /**
     * Returns the form schema derived from the page blueprint.
     * Used by the panel to render structured editing forms.
     */
    public function formSchema(): array
    {
        return $this->blueprint()->formSchema();
    }

    // The page-blueprint rules and write surface — the six members the
    // blueprint editor needs, on the page they act on. The rules themselves
    // are PageBlueprint's, in the content module (the editor's validation,
    // the round-trip guard, the write and its cache consequences); these are
    // the page's surface for them: callers hold a Page and never name the
    // rules class (ARCH-11 instalment 4 — the endpoint-side absorption). The
    // wire is pinned by ContentBundleEndpointsTest, which drives
    // api/pages/blueprint.php through every one of them.

    /** The stored `_fields.yml` structure, unexpanded. */
    public function rawBlueprintFields(): array
    {
        return PageBlueprint::rawFields($this);
    }

    /** The field types the blueprint editor accepts. */
    public function allowedBlueprintTypes(): array
    {
        return PageBlueprint::ALLOWED_TYPES;
    }

    /**
     * Validate a field map against the editor's rules.
     *
     * @return array<string, string> field => message, empty when valid
     */
    public function validateBlueprintFields(array $fields): array
    {
        return PageBlueprint::validate($fields);
    }

    /**
     * The round-trip guard: the field map as it survives a serialize → parse
     * cycle, null when a value cannot make it back.
     *
     * @return array<string, mixed>|null
     */
    public function serializeSafeBlueprintFields(array $fields): ?array
    {
        return PageBlueprint::serializeSafe($fields);
    }

    /** Write the field map to this page's `_fields.yml`. */
    public function saveBlueprintFields(array $fields): bool
    {
        return PageBlueprint::save($this, $fields);
    }

    /** Drop the caches that embed the blueprint-driven form schema. */
    public function clearBlueprintCache(): void
    {
        PageBlueprint::clearCache($this);
    }

    /**
     * Get the content object, or a specific field value when $field is given.
     */
    public function content(?string $field = null): Content|string
    {
        if ($field !== null) {
            $value = $this->content ? $this->content->get($field, '') : '';
            return is_string($value) ? $value : (string)$value;
        }
        return $this->content;
    }

    /**
     * Magic method: $page->title() → content->get('title')
     * Falls back to empty string so templates can safely check truthiness.
     */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->content ? $this->content->get($name, '') : '';
    }

    public function field(string $name): ?Field
    {
        return $this->content ? $this->content->field($name) : null;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    /**
     * Serialisation detail of the file driver (Decision 0055) — a page's
     * identity is its slug/locale, never this directory.
     */
    public function directory(): string
    {
        return $this->directory;
    }

    public function parent(): ?Page
    {
        return $this->parent;
    }

    /**
     * Set the parent page (used for cache reconstruction).
     */
    protected function setParent(Page $parent): void
    {
        $this->parent = $parent;
    }

    /**
     * Get the URL for this page.
     *
     * @param string|null $locale Optional locale for URL generation.
     * @return string The page URL.
     */
    public function url(?string $locale = null): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';

        if ($this->parent && $this->parent->slug() !== '') {
            $path = $this->parent->url() . '/' . $this->slug;
        } else {
            $path = '/' . $this->slug;
        }

        if ($locale !== null) {
            return $base . Locale::urlFor($path, $locale);
        }

        return $base . $path;
    }

    public function template(): string
    {
        return $this->content ? $this->content->get('template', 'default') : 'default';
    }

    public function children(): PageList
    {
        if (empty($this->children)) {
            $this->children = $this->scanChildren();
        }

        return new PageList($this->children);
    }

    protected function scanChildren(): array
    {
        $children = [];

        if (!is_dir($this->directory)) {
            return $children;
        }

        $dirIterator = new \DirectoryIterator($this->directory);

        foreach ($dirIterator as $file) {
            // Skip dots and hidden/system directories (prefixed with _)
            if (!$file->isDir() || $file->isDot() || $file->getFilename()[0] === '_') {
                continue;
            }

            // Check for any content file: index.md or index.{locale}.md
            if (self::hasContentFile($file->getPathname())) {
                $childSlug = $this->extractSlug($file->getFilename());
                $children[] = new Page($file->getPathname(), $childSlug, $this);
            }
        }

        usort($children, static function (Page $a, Page $b) {
            preg_match('/^(\d+)\./', basename($a->directory()), $aMatch);
            preg_match('/^(\d+)\./', basename($b->directory()), $bMatch);

            return ((int)($aMatch[1] ?? 999)) - ((int)($bMatch[1] ?? 999));
        });

        return $children;
    }

    /**
     * Check if a directory contains any page content file.
     *
     * Detects both the default locale file (index.md) and per-locale files
     * (index.{locale}.md), so directories with only translated versions are
     * still recognized as valid pages.
     *
     * @param string $directory Full path to the directory.
     * @return bool True if a content file exists.
     */
    public static function hasContentFile(string $directory): bool
    {
        // Check for default locale file first (fast path)
        if (file_exists($directory . '/index.md')) {
            return true;
        }

        // Check for any per-locale content file (index.{locale}.md)
        foreach (scandir($directory) as $file) {
            if (preg_match('/^index\.[a-z]{2}(?:-[a-z]{2})?\.md$/', $file)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The page directories of the content store, absolute, stable order
     * (scandir's sort — "NN.slug" prefixes make that order the page order),
     * cached one hour under this module's own key (ARCH-02).
     *
     * This listing moved out of `core/router.php` because the directory
     * layout is content-domain knowledge: Core asks `pageDirectories()`, it
     * no longer scans CONTENT_DIR or names the cache key —
     * `CoreBoundaryTest` rule 2c refuses the key in Core from now on.
     *
     * @return list<string>
     */
    public static function contentDirectories(): array
    {
        $cacheKey = 'content_directories';
        $cached = Cache::instance()->get($cacheKey);
        if (is_array($cached) && self::areAbsolutePaths($cached)) {
            return $cached;
        }

        // Cache miss or corrupted/legacy data (e.g., a JSON string from an
        // old writer) — rebuild. Semantics kept identical to the Core-era
        // scan this replaces: same scandir order, same 1-hour TTL.
        $pages = [];
        $contentDir = CONTENT_DIR;
        if (is_dir($contentDir)) {
            foreach (scandir($contentDir) as $dirName) {
                if ($dirName[0] !== '.' && is_dir($contentDir . '/' . $dirName)) {
                    $pages[] = $contentDir . '/' . $dirName;
                }
            }
        }
        Cache::instance()->set($cacheKey, $pages, 3600);

        return $pages;
    }

    /**
     * The key outlives its own format change: entries written before this
     * move hold bare directory NAMES, the reader expects absolute paths, and
     * a one-hour TTL must not spend itself 404-ing pages. A cached list that
     * is not a list of absolute paths rebuilds.
     *
     * @param array<array-key, mixed> $list
     */
    private static function areAbsolutePaths(array $list): bool
    {
        foreach ($list as $entry) {
            if (!is_string($entry) || $entry === '' || $entry[0] !== '/') {
                return false;
            }
        }

        return true;
    }

    /**
     * Extract the URL slug from a directory name, e.g. '01.home' → 'home'.
     */
    protected function extractSlug(string $dirname): string
    {
        if (preg_match('/^\d+\.(.+)$/', $dirname, $match)) {
            return $match[1];
        }
        return $dirname;
    }

    public function siblings(): PageList
    {
        if ($this->parent) {
            return $this->parent->children();
        }

        return (new Site())->children();
    }

    public function next(): ?Page
    {
        $siblings = $this->siblings()->toArray();

        foreach ($siblings as $i => $sibling) {
            if ($sibling->slug() === $this->slug) {
                return $siblings[$i + 1] ?? null;
            }
        }

        return null;
    }

    public function prev(): ?Page
    {
        $siblings = $this->siblings()->toArray();

        foreach ($siblings as $i => $sibling) {
            if ($sibling->slug() === $this->slug) {
                return $i > 0 ? $siblings[$i - 1] : null;
            }
        }

        return null;
    }

    public function hasChildren(): bool
    {
        return count($this->children()) > 0;
    }

    public function descendants(): PageList
    {
        $all = [];

        foreach ($this->children() as $child) {
            $all[] = $child;
            foreach ($child->descendants() as $desc) {
                $all[] = $desc;
            }
        }

        return new PageList($all);
    }

    public function find(string $segment): ?Page
    {
        foreach ($this->children() as $child) {
            if ($child->slug() === $segment) {
                return $child;
            }
        }

        return null;
    }

    public function save(array $data = []): bool
    {
        // Record revision before overwriting (only for existing pages)
        if ($this->content && $this->content->exists()) {
            $this->recordRevision();
        }

        foreach ($data as $key => $value) {
            $this->content()->set($key, $value);
        }

        $result = $this->content()->save();

        if ($result && cache_enabled()) {
            // Key must match content(): 'page_content:' . md5(directory) . ':' . locale.
            // The mtime check in content() would catch stale data anyway, but an
            // explicit forget keeps the cache dir from accumulating dead entries.
            foreach (config('locale.available_locales', ['en']) as $loc) {
                cache()->forget('page_content:' . md5($this->directory) . ':' . $loc);
            }
            Site::clearCache();
        }

        return $result;
    }

    /**
     * Record a revision of this page's current state.
     *
     * Captures all current field values before a change so they
     * can be rolled back later if needed.
     *
     * @param string $by Username who made the change.
     * @param string $summary Human-readable summary.
     * @return Revision|null The revision instance or null if failed.
     */
    public function recordRevision(string $by = 'admin', string $summary = ''): ?Revision
    {
        if (!$this->content || !$this->content->exists()) {
            return null;
        }

        try {
            $fields = $this->content->toArray();
            return Revision::saveForPage($this->slug, $fields, $by, $summary);
        } catch (\Exception $e) {
            error_log('[gestalt] Failed to record page revision: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Record the given fields as a new revision version of this page. The
     * write form of recordRevision() for callers that already hold the
     * fields (a restore writes the revision's own fields back first).
     */
    public function saveRevision(array $fields, string $by = 'admin', string $summary = ''): Revision
    {
        return Revision::saveForPage($this->slug, $fields, $by, $summary);
    }

    public function delete(): bool
    {
        // Record a backup revision before deletion (capture state from content)
        if ($this->content && $this->content->exists()) {
            $priorState = $this->content->toArray();
            $backupDir = CONTENT_REVISIONS_DIR . '/pages/' . $this->slug;
            if (!is_dir($backupDir)) {
                @mkdir($backupDir, 0755, true);
            }
            $backupFile = $backupDir . '/pre-delete-' . date('YmdHis') . '.json';
            @atomicFilePutContents($backupFile, json_encode($priorState, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        $success = true;
        foreach ($this->children() as $child) {
            if (!$child->delete()) {
                $success = false;
            }
        }

        if (is_dir($this->directory)) {
            if (!$this->rmdirRecursive($this->directory)) {
                $success = false;
            }
        }

        if (cache_enabled()) {
            cache()->forget('page:content:' . $this->slug);
            Site::clearCache();
        }

        return $success;
    }

    protected function rmdirRecursive(string $dir): bool
    {
        if (!is_dir($dir)) {
            return true;
        }

        $success = true;
        foreach (scandir($dir) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                if (!$this->rmdirRecursive($path)) {
                    $success = false;
                }
            } else {
                if (!@unlink($path)) {
                    $success = false;
                }
            }
        }

        if (!@rmdir($dir)) {
            $success = false;
        }

        return $success;
    }

    public function toArray(): array
    {
        $currentLocale = $this->locale();
        $availableLocales = $this->getAvailableLocales();
        $allLocales = config('locale.available_locales', ['en']);

        return [
            'slug'            => $this->slug(),
            'locale'          => $currentLocale,
            'url'             => $this->url(),
            'template'        => $this->template(),
            'content'         => $this->content ? $this->content->toArray() : [],
            'hasChildren'     => $this->hasChildren(),
            'available_locales' => $availableLocales,
            'translations'    => array_reduce($allLocales, function ($carry, $locale) use ($availableLocales) {
                $displayName = config("locale.display_names.{$locale}", $locale);
                $carry[$locale] = [
                    'exists' => in_array($locale, $availableLocales),
                    'display_name' => $displayName,
                ];
                return $carry;
            }, []),
            'formSchema'      => $this->formSchema(),
        ];
    }

    public function __toString(): string
    {
        return $this->url();
    }
}
