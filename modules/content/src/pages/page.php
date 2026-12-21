<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\FieldVersion;
use gestalt\utils\YamlParser;

/**
 * gestalt - page
 *
 * Represents a single page in the site hierarchy. Field accessors travel
 * through __call; names documented on ProviderPage.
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

        // Check the content-hash cache first (QUALITY-58): the validator is
        // the hash of the file's current bytes, not its mtime. filemtime has
        // 1-second resolution — a same-second write used to validate the stale
        // entry, and writers that bypass this door never invalidated it. An
        // entry without the validator (the legacy mtime shape) is rejected and
        // replaced by the next set.
        if (cache_enabled() && is_file($contentFile)) {
            $cached = cache()->get($cacheKey);
            if ($cached !== null && is_array($cached) && isset($cached['data'], $cached['v'])) {
                if ($cached['v'] === contentFileValidator($contentFile)) {
                    $content = new Content($this->directory, $locale);
                    $content->setData($cached['data']);
                    return $content;
                }
            }
        }

        $content = new Content($this->directory, $locale);

        // The validator hashes exactly the bytes this instance parsed
        // (Content::rawHash) — validator and data describe one read of the file.
        if (cache_enabled() && $content->rawHash() !== '') {
            cache()->set($cacheKey, [
                'data' => $content->toArray(),
                'v' => $content->rawHash(),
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

        // A locale file changes the page's discovery lastmod input even when
        // the caller bypasses the translation endpoints.
        $this->invalidateWriteCaches(true);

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
     * The mechanics live in PageDiscovery::hasContentFile() (GODFILE-03).
     */
    public static function hasContentFile(string $directory): bool
    {
        return PageDiscovery::hasContentFile($directory);
    }

    /**
     * The page directories of the content store, absolute, stable order.
     *
     * The scan and its one-hour cache key live in PageDiscovery (GODFILE-03).
     *
     * @return list<string>
     */
    public static function contentDirectories(): array
    {
        return PageDiscovery::contentDirectories();
    }

    /**
     * Extract the URL slug from a directory name, e.g. '01.home' → 'home'.
     * The resolution lives in PageDiscovery::extractSlug() (GODFILE-03).
     */
    protected function extractSlug(string $dirname): string
    {
        return PageDiscovery::extractSlug($dirname);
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

    public function save(array $data = [], ?array $precondition = null): bool|array
    {
        // Decision 0063: the revision-free refusal — a stale claim is checked
        // before anything is touched. The authoritative check runs again inside
        // Content::save()'s lock against the fresh read.
        if ($precondition !== null && $this->content) {
            $disk = $this->content->storedFields();
            $resolution = FieldVersion::resolve(
                $data,
                $precondition['fields'],
                $disk,
                FieldVersion::declaredForPage($this->blueprint()->fieldNames())
            );
            if ($resolution['conflicting'] !== []) {
                return ['conflict' => ['fields' => $resolution['conflicting'], 'disk' => $disk]];
            }
            // Write only the fields this call changed against its claim.
            $data = $resolution['changed'];
        }

        // Record revision before overwriting (only for existing pages) —
        // and remember that flag for the directory map (QUALITY-73): the
        // FIRST content write of a page changes the set the router
        // resolves through, and must invalidate it, not age it out.
        $pageExistedBefore = (bool) ($this->content && $this->content->exists());
        if ($pageExistedBefore) {
            $this->recordRevision();
        }

        foreach ($data as $key => $value) {
            $this->content()->set($key, $value);
        }

        $result = $this->content()->save($precondition, FieldVersion::declaredForPage($this->blueprint()->fieldNames()));
        if (is_array($result)) {
            // The lock answered the conflict (the window above) — no merge, no
            // success. The caller maps it to the 409.
            return $result;
        }

        if ($result) {
            $this->invalidateWriteCaches($pageExistedBefore);
        }

        return $result;
    }

    /**
     * After a successful write: forget the page's content-cache entries
     * (the key must match loadContent's 'page_content:' . md5(directory)
     * . ':' . locale — the content-hash validator would catch stale data
     * anyway (QUALITY-58), the explicit forget keeps the cache dir free
     * of dead entries), clear the site list caches, and — when this write
     * was a page's FIRST — the router's directory map (QUALITY-73: a
     * created page must resolve on the next request, not when the map's
     * one-hour TTL ages out).
     */
    private function invalidateWriteCaches(bool $pageExistedBefore): void
    {
        // Discovery bodies have dynamic sitemap keys. Rotate their generation
        // even when the flag is off: a body warmed before the flag change must
        // not survive this write, while the established page/site guard stays.
        Discovery::clearCache();

        if (cache_enabled()) {
            foreach (config('locale.available_locales', ['en']) as $loc) {
                cache()->forget('page_content:' . md5($this->directory) . ':' . $loc);
            }
            Site::clearCache();
        }

        if (!$pageExistedBefore) {
            PageDiscovery::clearDirectoryMap();
        }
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
        // The mechanics live in PageFileRemover::remove() (GODFILE-03) —
        // backup revision, child recursion, directory removal.
        return PageFileRemover::remove($this);
    }

    /**
     * Delete one locale's translation file without removing the page.
     *
     * The disk mechanics stay in PageFileRemover; a successful delete uses
     * the same write invalidation seam as Page::save(), including discovery.
     */
    public function deleteTranslationFile(string $locale): bool
    {
        $deleted = PageFileRemover::deleteTranslationFile($this->directory, $locale);
        if ($deleted) {
            $this->invalidateWriteCaches(true);
        }
        return $deleted;
    }

    public function toArray(): array
    {
        $currentLocale = $this->locale();
        $availableLocales = $this->getAvailableLocales();
        $allLocales = config('locale.available_locales', ['en']);

        // Decision 0063: the strong version pair for the page write door,
        // same contract as entries (additive keys only, PILLAR-07).
        // QUALITY-58: the claim is computed over the SAME map that answers
        // 'content' — one read, one source. A fresh disk read here (the old
        // storedFields()) mixed a cached or lagging content view with a claim
        // over state the editor never saw, which mints false 409s under 0063's
        // three-way rule. The write doors keep their fresh reads (Page::save's
        // precheck, Content::save's lock) — the check at the door stays
        // authoritative.
        $bpForVersion = $this->blueprint();
        $version = FieldVersion::compute(
            $this->content ? $this->content->toArray() : [],
            FieldVersion::declaredForPage($bpForVersion->fieldNames())
        );

        return [
            'slug'            => $this->slug(),
            'locale'          => $currentLocale,
            'url'             => $this->url(),
            'template'        => $this->template(),
            'content'         => $this->content ? $this->content->toArray() : [],
            'hasChildren'     => $this->hasChildren(),
            'available_locales' => $availableLocales,
            'version'         => $version['token'],
            'field_versions'  => $version['fields'],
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
