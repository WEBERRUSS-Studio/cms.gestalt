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
    protected ?Page $parent = null;
    protected ?Content $content = null;
    protected array $children = [];
    protected ?array $blueprint = null;

    public function __construct(string $directory, string $slug, ?Page $parent = null)
    {
        $this->directory = rtrim($directory, '/\\');
        $this->slug = $slug;
        $this->parent = $parent;

        $this->content = $this->loadContent();
        $this->loadBlueprint();
    }

    /**
     * Load content from cache or from disk.
     */
    protected function loadContent(): Content
    {
        $cacheKey = 'page_content:' . md5($this->directory);

        // Check mtime-based cache first
        if (cache_enabled() && is_file($this->directory . '/index.md')) {
            $cached = cache()->get($cacheKey);
            if ($cached !== null && is_array($cached) && isset($cached['data'], $cached['mtime'])) {
                $fileMtime = filemtime($this->directory . '/index.md');
                if ($cached['mtime'] == $fileMtime) {
                    $content = new Content($this->directory);
                    $content->setData($cached['data']);
                    return $content;
                }
            }
        }

        $content = new Content($this->directory);

        if (cache_enabled() && is_file($this->directory . '/index.md')) {
            cache()->set($cacheKey, [
                'data' => $content->toArray(),
                'mtime' => filemtime($this->directory . '/index.md'),
            ], 3600);
        }

        return $content;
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

            if (file_exists($file->getPathname() . '/index.md')) {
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
        return [
            'slug'        => $this->slug(),
            'url'         => $this->url(),
            'template'    => $this->template(),
            'content'     => $this->content ? $this->content->toArray() : [],
            'hasChildren' => $this->hasChildren(),
        ];
    }

    public function __toString(): string
    {
        return $this->url();
    }
}
