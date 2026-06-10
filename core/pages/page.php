<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - page
 *
 * Represents a single page in the site hierarchy.
 */

class Page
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
     * Load content from cache or from disk.
     */
    protected function loadContent(): Content
    {
        $locale = $this->locale ?? config('locale.default_locale', 'en');
        $contentFile = $this->getContentFilePath();
        $cacheKey = 'page_content:' . md5($this->directory) . ':' . $locale;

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
     * @return array Available locale codes.
     */
    public function getAvailableLocales(): array
    {
        $locales = [];
        if (!is_dir($this->directory)) {
            return $locales;
        }

        foreach (scandir($this->directory) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            // Match index.{locale}.md
            if (preg_match('/^index\.([a-z]{2}(?:-[a-z]{2})?)\.md$/', $file, $match)) {
                $locales[] = $match[1];
            }
            // Match default index.md
            elseif ($file === 'index.md') {
                $locales[] = config('locale.default_locale', 'en');
            }
        }

        return array_values(array_unique($locales));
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

        // Read content from the current (source) locale file
        $sourceFile = $this->getContentFilePath();
        if (!file_exists($sourceFile)) {
            throw new \RuntimeException("Source content file not found: {$sourceFile}");
        }

        $sourceContent = file_get_contents($sourceFile);
        if ($sourceContent === false) {
            throw new \RuntimeException("Failed to read source content file.");
        }

        // Write new locale file in the SAME directory (no new directory created)
        $targetFile = $this->directory . '/index.' . $locale . '.md';
        if (atomicFilePutContents($targetFile, rtrim($sourceContent) . "\n", LOCK_EX) === false) {
            throw new \RuntimeException("Failed to create translation file.");
        }

        // Return new page instance with same directory but target locale
        return new static($this->directory, $this->slug, $this->parent, $locale);
    }

    protected function loadBlueprint(): void
    {
        $blueprintFile = $this->directory . '/_fields.yml';

        if (file_exists($blueprintFile)) {
            $raw = @file_get_contents($blueprintFile);
            if ($raw === false) {
                throw new \RuntimeException('Cannot read blueprint file: ' . $blueprintFile);
            }
            $this->blueprint = $this->parseYaml($raw);
        }
    }

    protected function parseYaml(string $yaml): array
    {
        $lines = explode("\n", $yaml);
        $result = [];
        $currentField = null;
        $currentSubKey = null;

        foreach ($lines as $line) {
            if (preg_match('/^\s*#/', $line)) {
                continue;
            }

            preg_match('/^(\s*)/', $line, $indentMatch);
            $indent = strlen($indentMatch[1]);

            if ($indent === 0 && preg_match('/^([a-z_]+):\s*(.*)$/i', trim($line), $matches)) {
                $currentField = strtolower($matches[1]);
                $value = trim($matches[2], "\"'");
                $result[$currentField] = $value !== '' ? ['type' => $value] : [];
                $currentSubKey = null;
                continue;
            }

            if ($currentField && preg_match('/^(\w+):\s*(.*)$/', trim($line), $matches)) {
                $key = strtolower($matches[1]);
                $value = trim($matches[2], "\"'");

                if ($value === '') {
                    $result[$currentField][$key] = [];
                    $currentSubKey = $key;
                } elseif (strpos($value, ',') !== false && $value[0] === '[') {
                    $result[$currentField][$key] = array_map('trim', explode(',', trim($value, '[]')));
                    $currentSubKey = null;
                } else {
                    $result[$currentField][$key] = $value;
                    $currentSubKey = null;
                }
            } elseif ($currentSubKey !== null && preg_match('/^\-\s+(.+)$/', trim($line), $matches)) {
                if (!is_array($result[$currentField][$currentSubKey] ?? null)) {
                    $result[$currentField][$currentSubKey] = [];
                }
                $result[$currentField][$currentSubKey][] = trim($matches[1], "\"'");
            }
        }

        return ['fields' => $result];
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

    public function field(string $name): ?field
    {
        return $this->content ? $this->content->field($name) : null;
    }

    public function slug(): string
    {
        return $this->slug;
    }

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

    public function url(): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';

        if ($this->parent && $this->parent->slug() !== '') {
            return $this->parent->url() . '/' . $this->slug;
        }

        return $base . '/' . $this->slug;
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

        usort($children, static function (Page $a, page $b) {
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
    protected static function hasContentFile(string $directory): bool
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
        // Capture prior state before overwriting
        $priorContent = null;
        if ($this->content && $this->content->exists()) {
            $priorContent = $this->content->toArray();
        }

        foreach ($data as $key => $value) {
            $this->content()->set($key, $value);
        }

        $result = $this->content()->save();

        if ($result && cache_enabled()) {
            cache()->forget('page:content:' . $this->slug);
            Site::clearCache();
        }

        return $result;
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
        ];
    }

    public function __toString(): string
    {
        return $this->url();
    }
}
