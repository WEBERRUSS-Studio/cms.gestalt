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
        $this->directory = BASE_PATH . '/content/collections/' . $name;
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
            $this->config = $this->parseYaml(file_get_contents($configFile));
        }

        // Load standalone blueprint from _fields.yml (written by the blueprint editor).
        // This takes precedence over any inline blueprint in _config.yml so that
        // editor changes are always reflected.
        $fieldsFile = $this->directory . '/_fields.yml';
        if (file_exists($fieldsFile)) {
            $fieldsConfig = $this->parseYaml(file_get_contents($fieldsFile));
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
            $configFile = BASE_PATH . '/site/config.php';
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

    public function slug(): string { return $this->name; }
    public function name(): string { return $this->config['name'] ?? ucfirst($this->name); }
    public function template(): string { return $this->config['template'] ?? $this->name; }
    public function entryTemplate(): string { return $this->config['entryTemplate'] ?? Str::singular($this->name) . '.php'; }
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

    protected function ck(string $type): string { return "collection:{$type}:{$this->name}"; }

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
            cache()->forget("collection:entries:{$name}");
            cache()->forget("collection:published:{$name}");
        }
    }

    public function latest(int $count = 5): EntryList { return $this->entries()->latest($count); }

    public function find(string $slug): ?entry { return $this->entries()->findBySlug($slug); }

    public function findByFilename(string $filename): ?entry { return $this->entries()->findByFilename($filename); }

    public function create(array $data = []): Entry
    {
        $data = Entry::sanitizeFields($data);
        if (empty($data['title'])) throw new \Exception('Title is required for entries.');
        $date = $data['date'] ?? date('Y-m-d');
        $slug = preg_replace('/[^a-z0-9_-]/', '-', strtolower($data['slug'] ?? $data['title']));
        $slug = trim($slug, '-');
        $filename = "{$date}.{$slug}.md";
        $filePath = $this->directory . '/' . $filename;
        if (file_exists($filePath)) {
            $counter = 1;
            while (file_exists($this->directory . "/{$date}.{$slug}-{$counter}.md")) $counter++;
            $filename = "{$date}.{$slug}-{$counter}.md";
        }
        $pathCheck = PathValidator::validateDirectory($this->directory);
        if (!$pathCheck['valid']) throw new \Exception('Invalid collection directory: ' . $pathCheck['message']);
        $safeDir = $pathCheck['sanitizedPath'] ?? $this->directory;
        if (!is_dir($safeDir)) mkdir($safeDir, 0755, true);
        $fileCheck = PathValidator::validateFilename($filename);
        if (!$fileCheck['valid']) throw new \Exception('Invalid entry filename: ' . $fileCheck['message']);
        $entry = new Entry($safeDir, $fileCheck['sanitizedFilename'], $this);
        $entry->save($data);
        return $entry;
    }

    public function exists(): bool { return is_dir($this->directory); }

    public function createDirectory(): bool
    {
        $pathCheck = PathValidator::validateDirectory($this->directory);
        if (!$pathCheck['valid']) throw new \Exception('Invalid collection directory: ' . $pathCheck['message']);
        $safeDir = $pathCheck['sanitizedPath'] ?? $this->directory;
        if (!is_dir($safeDir)) mkdir($safeDir, 0755, true);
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
            file_put_contents($configFile, $yaml);
        }
        return true;
    }

    public function delete(): bool
    {
        if (is_dir($this->directory)) $this->rmdirRecursive($this->directory);
        if (cache_enabled()) {
            self::clearCache($this->name);
            cache()->forget('collections:list');
        }
        return true;
    }

    protected function rmdirRecursive(string $dir): void
    {
        if (!is_dir($dir)) return;
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->rmdirRecursive($path) : unlink($path);
        }
        rmdir($dir);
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
        $collectionsDir = BASE_PATH . '/content/collections';
        if (is_dir($collectionsDir)) {
            $dirIterator = new \DirectoryIterator($collectionsDir);
            foreach ($dirIterator as $file) {
                if ($file->isDot() || !$file->isDir()) continue;
                $collections[] = new self($file->getFilename());
            }
        }
        $configFile = BASE_PATH . '/site/config.php';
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
        $trashDir = BASE_PATH . '/content/trash/' . $this->name;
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
        $trashDir = BASE_PATH . '/content/trash/' . $this->name;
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
}
