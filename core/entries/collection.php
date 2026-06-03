<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - collection
 *
 * Manages content collections and their configuration.
 */

class Collection
{
    protected string $name;
    protected string $directory;
    protected array $config = [];
    protected ?array $siteConfig = null;

    public function __construct(string $name)
    {
        $this->name = $name;
        $this->directory = CONTENT_COLLECTIONS_DIR . '/' . $name;
        $this->loadConfig();
    }

    public static function fromConfig(string $name, array $config): self
    {
        $collection = new self($name);
        $collection->config = array_merge($collection->config, $config);
        return $collection;
    }

    protected function loadConfig(): void
    {
        $configFile = $this->directory . '/_config.yml';
        if (file_exists($configFile)) {
            $raw = @file_get_contents($configFile);
            if ($raw === false) {
                throw new \RuntimeException('Cannot read collection config file: ' . $configFile);
            }
            $this->config = $this->parseYaml($raw);
        }

        // Load standalone blueprint from _fields.yml (written by the blueprint editor).
        // This takes precedence over any inline blueprint in _config.yml so that
        // editor changes are always reflected.
        $fieldsFile = $this->directory . '/_fields.yml';
        if (file_exists($fieldsFile)) {
            $raw = @file_get_contents($fieldsFile);
            if ($raw === false) {
                throw new \RuntimeException('Cannot read fields file: ' . $fieldsFile);
            }
            $fieldsConfig = $this->parseYaml($raw);
            if (isset($fieldsConfig['fields']) && is_array($fieldsConfig['fields'])) {
                $this->config['blueprint']['fields'] = $fieldsConfig['fields'];
            }
        }

        $siteCollections = $this->getSiteCollections();
        if (isset($siteCollections[$this->name])) {
            $this->config = array_merge($this->config, $siteCollections[$this->name]);
        }
        $this->config['name'] = $this->config['name'] ?? ucfirst($this->name);
        $this->config['template'] = $this->config['template'] ?? $this->name;
        $this->config['entryTemplate'] = $this->config['entryTemplate'] ?? Str::singular($this->name) . '.php';
        $this->config['fields'] = $this->config['fields'] ?? ['title', 'date', 'excerpt', 'content'];
    }

    protected function getSiteCollections(): array
    {
        if ($this->siteConfig === null) {
            $configFile = SITE_DIR . '/config.php';
            $this->siteConfig = file_exists($configFile) ? include $configFile : [];
        }
        return $this->siteConfig['collections'] ?? [];
    }

    protected function parseYaml(string $yaml): array
    {
        $lines = [];
        foreach (explode("\n", $yaml) as $rawLine) {
            $trimmed = trim($rawLine);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) continue;

            preg_match('/^(\s*)/', $rawLine, $match);
            $indent = strlen($match[1]);
            $level = $indent > 0 ? intdiv($indent, 2) : 0;

            if (str_starts_with($trimmed, '- ')) {
                $value = trim(substr($trimmed, 2));
                $lines[] = ['type' => 'list', 'level' => $level, 'value' => $this->parseScalar($value)];
            } elseif (str_contains($trimmed, ':')) {
                $colonPos = strpos($trimmed, ':');
                $key = trim(substr($trimmed, 0, $colonPos));
                $rest = trim(substr($trimmed, $colonPos + 1));
                if ($rest === '') {
                    $lines[] = ['type' => 'key', 'level' => $level, 'key' => $key];
                } else {
                    $lines[] = ['type' => 'keyvalue', 'level' => $level, 'key' => $key, 'value' => $this->parseScalar($rest)];
                }
            }
        }

        $pos = [0];
        return $this->parseYamlBlock($lines, $pos, 0);
    }

    /**
     * Recursively parse a block of YAML lines at a given indentation level.
     * Handles both mappings (key-value) and sequences (lists).
     */
    protected function parseYamlBlock(array $lines, array &$pos, int $level): array
    {
        $result = [];

        if ($pos[0] >= count($lines)) {
            return $result;
        }

        // Determine if this block is a list or a mapping by peeking at the first line
        $isList = $lines[$pos[0]]['type'] === 'list' && $lines[$pos[0]]['level'] === $level;

        while ($pos[0] < count($lines)) {
            $line = $lines[$pos[0]];

            if ($line['level'] < $level) {
                break;
            }
            if ($line['level'] > $level) {
                break;
            }

            if ($isList && $line['type'] === 'list') {
                $result[] = $line['value'];
                $pos[0]++;
            } elseif (!$isList && $line['type'] === 'keyvalue') {
                $result[$line['key']] = $line['value'];
                $pos[0]++;
            } elseif (!$isList && $line['type'] === 'key') {
                $pos[0]++;
                $result[$line['key']] = $this->parseYamlBlock($lines, $pos, $level + 1);
            } else {
                break;
            }
        }

        return $result;
    }

    /**
     * Parse a scalar YAML value into its PHP equivalent.
     * Handles booleans, numbers, quoted strings, and null.
     */
    protected function parseScalar(string $value): mixed
    {
        // Remove surrounding quotes
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, '\'') && str_ends_with($value, '\''))) {
            return substr($value, 1, -1);
        }

        $lower = strtolower($value);
        if ($lower === 'true') return true;
        if ($lower === 'false') return false;
        if ($lower === 'null' || $value === '~') return null;

        if (is_numeric($value)) {
            return filter_var($value, FILTER_VALIDATE_INT) !== false
                ? (int) $value
                : (float) $value;
        }

        return $value;
    }

    /**
     * Get the collection slug.
     *
     * @return string Collection name/slug.
     */
    public function slug(): string { return $this->name; }

    /**
     * Get the human-readable collection name.
     *
     * @return string Display name.
     */
    public function name(): string { return $this->config['name'] ?? ucfirst($this->name); }

    /**
     * Get the collection template.
     *
     * @return string Template name.
     */
    public function template(): string { return $this->config['template'] ?? $this->name; }

    /**
     * Get the entry template for this collection.
     *
     * @return string Entry template filename.
     */
    public function entryTemplate(): string { return $this->config['entryTemplate'] ?? Str::singular($this->name) . '.php'; }

    /**
     * Get the collection directory path.
     *
     * @return string Absolute directory path.
     */
    public function directory(): string { return $this->directory; }

    /**
     * Get the list of field names for this collection.
     * If a blueprint is defined, extracts field names from it.
     * Falls back to the simple 'fields' list for backward compatibility.
     */
    public function fields(): array
    {
        if (isset($this->config['blueprint']['fields'])) {
            return array_keys($this->config['blueprint']['fields']);
        }
        return $this->config['fields'] ?? [];
    }

    /**
     * Get the blueprint instance for this collection.
     * Returns field schema definitions for form generation and validation.
     */
    public function blueprint(): Blueprint
    {
        if (isset($this->config['blueprint']) && is_array($this->config['blueprint'])) {
            return new Blueprint($this->config['blueprint']);
        }

        $fields = $this->config['fields'] ?? ['title', 'date', 'excerpt', 'content'];
        return Blueprint::fromSimpleFields($fields);
    }

    public function get(string $key, mixed $default = null): mixed { return $this->config[$key] ?? $default; }

    public function entries(): EntryList
    {
        return $this->loadCachedEntries('entries', function () {
            $entries = [];
            if (!is_dir($this->directory)) return $entries;
            $dirIterator = new \DirectoryIterator($this->directory);
            foreach ($dirIterator as $file) {
                if ($file->isDot() || $file->isDir()) continue;
                $filename = $file->getFilename();
                // Support both dated entries (YYYY-MM-DD.slug.md) and simple entries (slug.md)
                if (preg_match('/^\d{4}-\d{2}-\d{2}\..+\.md$/', $filename) || preg_match('/^[a-z0-9_-]+\.md$/', $filename)) {
                    $entries[] = new Entry($this->directory, $filename, $this);
                }
            }
            usort($entries, fn(entry $a, entry $b) => strcmp($a->id(), $b->id()));
            return $entries;
        });
    }

    public function published(): EntryList
    {
        return $this->loadCachedEntries('published', function () {
            return $this->entries()->published();
        });
    }

    protected function ck(string $type): string {
        $locale = $GLOBALS['locale'] ?? config('site.language', 'en');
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
        $result = [];
        foreach ($entries as $entry) {
            $result[] = [
                'directory' => $entry->directory(),
                'filename' => $entry->filename(),
                'fields' => $entry->toArray()['fields'] ?? $entry->toArray(),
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

    public static function clearCache(string $name): void
    {
        if (cache_enabled()) {
            $locale = $GLOBALS['locale'] ?? config('site.language', 'en');
            cache()->forget("collection:entries:{$name}:{$locale}");
            cache()->forget("collection:published:{$name}:{$locale}");
        }
    }

    public function latest(int $count = 5): EntryList { return $this->entries()->latest($count); }

    public function find(string $slug): ?Entry { return $this->entries()->findBySlug($slug); }

    public function findByFilename(string $filename): ?Entry { return $this->entries()->findByFilename($filename); }

    public function create(array $data = []): Entry
    {
        $data = Entry::sanitizeFields($data, $this->blueprint());
        if (empty($data['title'])) throw new \Exception('Title is required for entries.');
        $date = $data['date'] ?? date('Y-m-d');
        $slug = preg_replace('/[^a-z0-9_-]/', '-', strtolower($data['slug'] ?? $data['title']));
        $slug = trim($slug, '-');

        // Handle locale-aware filename
        $locale = $data['locale'] ?? null;
        $defaultLocale = config('locale.default_locale', 'en');
        $availableLocales = config('locale.available_locales', ['en']);
        $localeSuffix = '';

        // Add locale suffix only if locale is provided, valid, and not the default
        if ($locale !== null && in_array($locale, $availableLocales) && $locale !== $defaultLocale) {
            $localeSuffix = ".{$locale}";
        }

        $filename = "{$date}.{$slug}{$localeSuffix}.md";
        $filePath = $this->directory . '/' . $filename;
        if (file_exists($filePath)) {
            $counter = 1;
            while (file_exists($this->directory . "/{$date}.{$slug}-{$counter}{$localeSuffix}.md")) $counter++;
            $filename = "{$date}.{$slug}-{$counter}{$localeSuffix}.md";
        }
        $pathCheck = PathValidator::validateDirectory($this->directory);
        if (!$pathCheck['valid']) throw new \Exception('Invalid collection directory: ' . $pathCheck['message']);
        $safeDir = $pathCheck['sanitizedPath'] ?? $this->directory;
        if (!is_dir($safeDir)) {
            if (!mkdir($safeDir, 0755, true)) {
                throw new \RuntimeException('Failed to create collection directory: ' . $safeDir);
            }
        }
        $fileCheck = PathValidator::validateFilename($filename);
        if (!$fileCheck['valid']) throw new \Exception('Invalid entry filename: ' . $fileCheck['message']);
        $entry = new Entry($safeDir, $fileCheck['sanitizedFilename'], $this, $locale);
        $entry->save($data);
        return $entry;
    }

    public function exists(): bool { return is_dir($this->directory); }

    public function createDirectory(): bool
    {
        $pathCheck = PathValidator::validateDirectory($this->directory);
        if (!$pathCheck['valid']) throw new \Exception('Invalid collection directory: ' . $pathCheck['message']);
        $safeDir = $pathCheck['sanitizedPath'] ?? $this->directory;
        if (!is_dir($safeDir)) {
            if (!mkdir($safeDir, 0755, true)) {
                return false;
            }
        }
        $configFile = $safeDir . '/_config.yml';
        if (!file_exists($configFile)) {
            $fields = $this->config['fields'] ?? ['title', 'date', 'excerpt', 'content'];
            $yaml = "name: {$this->name()}\n";
            $yaml .= "template: {$this->template()}\n";
            $yaml .= "entryTemplate: {$this->entryTemplate()}\n";
            $yaml .= "blueprint:\n";
            $yaml .= "  fields:\n";
            foreach ($fields as $field) {
                $yaml .= "    {$field}:\n";
                $yaml .= "      type: text\n";
            }
            atomicFilePutContents($configFile, $yaml, LOCK_EX);
        }
        return true;
    }

    public function delete(): bool
    {
        // Backup collection config before deletion
        $configFile = $this->directory . '/_config.yml';
        if (file_exists($configFile)) {
            $backupDir = CONTENT_REVISIONS_DIR . '/collections';
            if (!is_dir($backupDir)) {
                @mkdir($backupDir, 0755, true);
            }
            $backupFile = $backupDir . '/' . $this->name . '-' . date('YmdHis') . '.yml';
            @copy($configFile, $backupFile);
        }

        $success = true;
        if (is_dir($this->directory)) {
            if (!$this->rmdirRecursive($this->directory)) {
                $success = false;
            }
        }
        if (cache_enabled()) {
            self::clearCache($this->name);
            cache()->forget('collections:list');
        }
        return $success;
    }

    protected function rmdirRecursive(string $dir): bool
    {
        if (!is_dir($dir)) return true;
        $success = true;
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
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

    public function url(): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        return $base . '/' . $this->name;
    }

    public function toArray(): array
    {
        $blueprint = $this->blueprint();
        return [
            'name' => $this->name,
            'title' => $this->name(),
            'slug' => $this->slug(),
            'url' => $this->url(),
            'template' => $this->template(),
            'entryTemplate' => $this->entryTemplate(),
            'fields' => $this->fields(),
            'blueprint' => $blueprint->export(),
            'formSchema' => $blueprint->formSchema(),
            'count' => count($this->entries()),
            'published' => count($this->published()),
            'config' => $this->config,
        ];
    }

    public static function all(): array
    {
        $collections = [];
        $collectionsDir = CONTENT_COLLECTIONS_DIR;
        if (is_dir($collectionsDir)) {
            $dirIterator = new \DirectoryIterator($collectionsDir);
            foreach ($dirIterator as $file) {
                if ($file->isDot() || !$file->isDir()) continue;
                $collections[] = new self($file->getFilename());
            }
        }
        $configFile = SITE_DIR . '/config.php';
        if (file_exists($configFile)) {
            $siteConfig = include $configFile;
            $configCollections = $siteConfig['collections'] ?? [];
            foreach ($configCollections as $name => $config) {
                $exists = false;
                foreach ($collections as $c) {
                    if ($c->slug() === $name) { $exists = true; break; }
                }
                if (!$exists) $collections[] = self::fromConfig($name, $config);
            }
        }
        return $collections;
    }

    public function softDeletesEnabled(): bool { return (bool) ($this->config['softDeletes'] ?? false); }

    public function trashed(): EntryList
    {
        if (!$this->softDeletesEnabled()) return new EntryList([]);
        $trashedEntries = [];
        $trashDir = CONTENT_TRASH_DIR . '/' . $this->name;
        if (!is_dir($trashDir)) return new EntryList([]);
        foreach (scandir($trashDir) as $metadataFile) {
            if (!str_ends_with($metadataFile, '.trash.json')) continue;
            $data = json_decode(file_get_contents($trashDir . '/' . $metadataFile), true);
            if ($data && isset($data['filename'])) {
                $entry = new Entry($trashDir, basename($data['filename']), $this);
                if ($entry->exists()) $trashedEntries[] = $entry;
            }
        }
        usort($trashedEntries, fn(entry $a, entry $b) => strcmp($a->id(), $b->id()));
        return new EntryList($trashedEntries);
    }

    public function forceDelete(string $slug): bool
    {
        $trashDir = CONTENT_TRASH_DIR . '/' . $this->name;
        $collectionDir = $this->directory;
        $foundFilename = null;
        foreach (scandir($trashDir) as $metadataFile) {
            if (!str_ends_with($metadataFile, '.trash.json')) continue;
            $data = json_decode(file_get_contents($trashDir . '/' . $metadataFile), true);
            if ($data && isset($data['filename'])) {
                $entrySlug = pathinfo(basename($data['filename']), PATHINFO_FILENAME);
                if (preg_match('/^\d{4}-\d{2}-\d{2}\.(.+)$/', $entrySlug, $match)) {
                    if ($match[1] === $slug) { $foundFilename = $data['filename']; break; }
                }
            }
        }
        if ($foundFilename === null) {
            foreach (scandir($collectionDir) as $file) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}\.' . preg_quote($slug, '/') . '\.md$/', $file)) {
                    $foundFilename = $file;
                    break;
                }
            }
        }
        if ($foundFilename === null) return false;
        $trashFilePath = $trashDir . '/' . $foundFilename;
        if (file_exists($trashFilePath)) unlink($trashFilePath);
        if (file_exists($trashFilePath . '.trash.json')) unlink($trashFilePath . '.trash.json');
        $collectionFilePath = $collectionDir . '/' . $foundFilename;
        if (file_exists($collectionFilePath)) unlink($collectionFilePath);
        Events::dispatch('entry.forceDeleted', ['collection' => $this->name, 'slug' => $slug, 'filename' => $foundFilename]);
        return true;
    }

    public function revisionsEnabled(): bool { return (bool) ($this->config['revisions'] ?? false); }

    public static function findByName(string $name): ?self
    {
        foreach (self::all() as $collection) {
            if ($collection->slug() === $name) return $collection;
        }
        return null;
    }

    /**
     * Get entries filtered by locale.
     *
     * Groups entries by base slug and returns one entry per group for the given locale.
     * If no locale is specified, returns entries for the current/default locale.
     *
     * @param string|null $locale Optional locale code to filter by.
     * @return EntryList Filtered entries.
     */
    public function getEntries(?string $locale = null): EntryList
    {
        if ($locale === null) {
            $locale = config('locale.default_locale', 'en');
        }

        $allEntries = $this->entries()->toArray();
        $grouped = [];

        // Group entries by base slug (without locale suffix)
        foreach ($allEntries as $entry) {
            $parsed = pathinfo($entry->filename(), PATHINFO_FILENAME);
            // Extract base slug: "2024-07-05.slug.de" -> "2024-07-05.slug"
            $baseSlug = $parsed;
            if (preg_match('/^(.+)\.([a-z]{2}(?:-[a-z]{2})?)$/', $parsed, $match)) {
                $availableLocales = config('locale.available_locales', ['en']);
                if (in_array($match[2], $availableLocales)) {
                    $baseSlug = $match[1];
                }
            }

            if (!isset($grouped[$baseSlug])) {
                $grouped[$baseSlug] = [];
            }
            $grouped[$baseSlug][] = $entry;
        }

        // For each group, find the entry for the requested locale
        $result = [];
        foreach ($grouped as $baseSlug => $entries) {
            $found = false;
            foreach ($entries as $entry) {
                $entryLocale = $entry->locale();
                if ($entryLocale === $locale) {
                    $result[] = $entry;
                    $found = true;
                    break;
                }
            }

            // Fallback: if no entry for requested locale, use the first available
            if (!$found) {
                $result[] = $entries[0];
            }
        }

        usort($result, fn(entry $a, entry $b) => strcmp($a->id(), $b->id()));
        return new EntryList($result);
    }

    /**
     * Get a translation map for a specific entry slug.
     *
     * Returns an array of locale codes and whether a translation exists.
     *
     * @param string $slug The base slug of the entry.
     * @return array Translation map with locale codes as keys.
     */
    public function getEntryTranslationMap(string $slug): array
    {
        $allLocales = config('locale.available_locales', ['en']);
        $allEntries = $this->entries()->toArray();

        // Find all variants of this entry
        $locales = [];
        foreach ($allEntries as $entry) {
            $fileName = pathinfo($entry->filename(), PATHINFO_FILENAME);
            // Check if this entry matches the slug
            if (preg_match('/^(?:\d{4}-\d{2}-\d{2}\.)?' . preg_quote($slug, '/') . '(?:\.([a-z]{2}(?:-[a-z]{2})?))?$/', $fileName, $match)) {
                $locale = !empty($match[1]) ? $match[1] : config('locale.default_locale', 'en');
                $locales[$locale] = true;
            }
        }

        // Build result
        $result = [];
        foreach ($allLocales as $locale) {
            $displayName = config("locale.display_names.{$locale}", $locale);
            $result[$locale] = [
                'exists' => isset($locales[$locale]),
                'display_name' => $displayName,
            ];
        }

        return $result;
    }

    /**
     * Get translation coverage statistics for this collection.
     *
     * Returns the number of entries translated per locale.
     *
     * @return array Coverage stats with locale codes as keys.
     */
    public function getTranslationCoverage(): array
    {
        $allLocales = config('locale.available_locales', ['en']);
        $allEntries = $this->entries()->toArray();

        // Count entries per locale
        $counts = array_fill_keys($allLocales, 0);
        foreach ($allEntries as $entry) {
            $locale = $entry->locale();
            if (isset($counts[$locale])) {
                $counts[$locale]++;
            }
        }

        // Build result with display names
        $result = [];
        foreach ($allLocales as $locale) {
            $displayName = config("locale.display_names.{$locale}", $locale);
            $result[$locale] = [
                'count' => $counts[$locale],
                'display_name' => $displayName,
            ];
        }

        return $result;
    }
}
