<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\YamlParser;

/**
 * gestalt - collection
 *
 * Manages content collections and their configuration.
 */

class Collection implements ProviderCollection
{
    /** Collections provided by modules — name => absolute directory
     *  (decision 0031 § 2); see moduleCollections(). */
    private static ?array $moduleCollections = null;

    protected string $name;
    protected string $directory;
    protected array $config = [];
    /** Config as this collection's own `_config.yml` holds it — before site-config
     *  merge, `_fields.yml` injection and defaults. See fileConfig(). */
    protected array $fileConfig = [];
    protected ?array $siteConfig = null;

    public function __construct(string $name)
    {
        $this->name = $name;
        $this->directory = self::directoryFor($name);
        $this->loadConfig();
    }

    public static function fromConfig(string $name, array $config): self
    {
        $collection = new self($name);
        $collection->setConfig($config);
        return $collection;
    }

    /**
     * Set the collection configuration array.
     * Merges with existing config loaded from filesystem.
     */
    public function setConfig(array $config): void
    {
        $this->config = array_merge($this->config, $config);
    }

    protected function loadConfig(): void
    {
        $configFile = $this->directory . '/_config.yml';
        if (file_exists($configFile)) {
            $raw = @file_get_contents($configFile);
            if ($raw !== false) {
                $parsed = $this->parseYaml($raw);
                $this->config = $parsed;
                $this->fileConfig = $parsed;
            } else {
                Log::warning('Cannot read collection config file', ['file' => $configFile]);
            }
        }

        // Load standalone blueprint from _fields.yml (written by the blueprint editor).
        // This takes precedence over any inline blueprint in _config.yml so that
        // editor changes are always reflected.
        $fieldsFile = $this->directory . '/_fields.yml';
        if (file_exists($fieldsFile)) {
            $raw = @file_get_contents($fieldsFile);
            if ($raw !== false) {
                $fieldsConfig = $this->parseYaml($raw);
                if (isset($fieldsConfig['fields']) && is_array($fieldsConfig['fields'])) {
                    $this->config['blueprint']['fields'] = $fieldsConfig['fields'];
                }
            } else {
                Log::warning('Cannot read collection fields file', ['file' => $fieldsFile]);
            }
        }

        $siteCollections = $this->getSiteCollections();
        if (isset($siteCollections[$this->name])) {
            $this->config = array_merge($this->config, $siteCollections[$this->name]);
        }
        $this->config['name'] = $this->config['name'] ?? ucfirst($this->name);
        $this->config['template'] = $this->config['template'] ?? $this->name;
        $this->config['entryTemplate'] = $this->entryTemplate();
        $this->config['fields'] = $this->config['fields'] ?? ['title', 'date', 'excerpt', 'content'];
    }

    protected function getSiteCollections(): array
    {
        if ($this->siteConfig === null) {
            $configFile = site_config_file();
            $this->siteConfig = file_exists($configFile) ? include $configFile : [];
        }
        return $this->siteConfig['collections'] ?? [];
    }

    /**
     * Parse a YAML string into an associative or indexed array.
     * Delegates to YamlParser for reusable, DRY parsing logic.
     */
    protected function parseYaml(string $yaml): array
    {
        return YamlParser::parse($yaml);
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
     * Get the collection type.
     *
     * A collection is a normal multi-entry collection (default) or a
     * "globals" singleton that holds one page-wide value set (footer, contact,
     * header meta). The type lives in _config.yml ("type: globals") and only
     * changes the panel surface + cardinality (exactly one entry), not the
     * storage -- a globals collection reuses entries, revisions, permissions
     * and the file usage index of a regular collection.
     *
     * @return string "collection" (default) or "globals".
     */
    public function type(): string
    {
        $type = $this->config['type'] ?? 'collection';
        return $type === 'globals' ? 'globals' : 'collection';
    }

    /** @return bool True when this is a globals singleton collection. */
    public function isGlobals(): bool { return $this->type() === 'globals'; }

    /**
     * Get the collection template.
     *
     * @return string Template name.
     */
    public function template(): string { return $this->config['template'] ?? $this->name; }

    /**
     * Get the entry template for this collection.
     *
     * The declared string return type is part of the contract: a collection
     * config can hold an empty value (api/collections/create.php used to write
     * "entryTemplate:" without one) or, worse, an array — the YAML reader
     * collects the lines that follow an empty key into one. Both used to raise
     * a TypeError in every caller, including Collection::all() behind the
     * panel's collections list. Anything unusable falls back to the default.
     *
     * @return string Entry template filename.
     */
    public function entryTemplate(): string
    {
        $entryTemplate = $this->config['entryTemplate'] ?? '';
        if (!is_string($entryTemplate) || $entryTemplate === '') {
            return Str::singular($this->name) . '.php';
        }
        return $entryTemplate;
    }

    /**
     * Get the collection directory path.
     *
     * Serialisation detail of the file driver (Decision 0055), not identity.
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
        return $this->config['fields'] ?? ['title', 'date', 'excerpt', 'content'];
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

    /**
     * Write the blueprint fields file (`_fields.yml`) and invalidate what a
     * blueprint change touches.
     *
     * The write itself is BlueprintFields' — the content module's own service,
     * which takes this collection as its subject. This is the collection's
     * surface for it: callers hold a Collection and never name the service
     * (ARCH-11 instalment 4 — the endpoint-side absorption).
     */
    public function saveBlueprint(array $blueprint): bool
    {
        return BlueprintFields::save($this, $blueprint);
    }

    public function get(string $key, mixed $default = null): mixed { return $this->config[$key] ?? $default; }

    /**
     * The config of this collection's own `_config.yml`, unmerged.
     *
     * config() is what the application reads; it carries the site-config
     * overrides, the `_fields.yml` blueprint and the injected defaults on top of
     * the file. Writing that back would bake another layer's decisions into this
     * file. A writer that updates the collection config needs the file's own
     * keys as its base — api/collections/update.php used a hand-picked list of
     * six keys instead and silently dropped the rest (C44: `softDeletes` went,
     * and with it the recoverability of every later delete).
     */
    public function fileConfig(): array
    {
        return $this->fileConfig;
    }

    /**
     * Merge a config update into this collection's file config, applying the
     * carry-over rules (what a save may change, what it must carry over — C44).
     * The rules are CollectionConfig's; this is the collection's surface for
     * them (ARCH-11 instalment 4).
     */
    public function mergeConfig(array $input): array
    {
        return CollectionConfig::merge($this, $input);
    }

    /**
     * Write a merged config to this collection's `_config.yml`. The write is
     * CollectionConfig's; this is the collection's surface for it
     * (ARCH-11 instalment 4).
     */
    public function saveConfig(array $config): bool
    {
        return CollectionConfig::save($this, $config);
    }

    public function entries(): EntryList
    {
        return $this->loadCachedEntries('entries', function () {
            $entries = [];
            if (!is_dir($this->directory)) return $entries;

            // Build regex to detect locale-suffixed filenames (e.g., slug.de.md, 2024-01-01.slug.en.md)
            $availableLocales = config('locale.available_locales', ['en']);
            $quotedLocales = implode('|', array_map('preg_quote', $availableLocales));
            // Matches: anything.{locale}.md  → these are locale variants, NOT base entries
            $localeVariantPattern = '/\.(' . $quotedLocales . ')\.md$/';

            $dirIterator = new \DirectoryIterator($this->directory);
            foreach ($dirIterator as $file) {
                if ($file->isDot() || $file->isDir()) continue;
                $filename = $file->getFilename();

                // Skip locale-variant files (e.g., slug.de.md, 2024-01-01.slug.en.md)
                if (preg_match($localeVariantPattern, $filename)) {
                    continue;
                }

                // Support dated entries with dot or hyphen separator,
                // and simple slug-based entries (all lowercase alphanumeric + hyphens/underscores)
                if (
                    preg_match('/^\d{4}-\d{2}-\d{2}[.\-].+\.md$/', $filename) ||
                    preg_match('/^[a-z0-9_-]+\.md$/', $filename)
                ) {
                    $entries[] = new Entry($this->directory, $filename, $this);
                }
            }
            usort($entries, fn(Entry $a, Entry $b) => strcmp($a->id(), $b->id()));
            return $entries;
        });
    }

    /**
     * Get a lazy-loaded EntryList for this collection.
     *
     * Only parses entry files when accessed, not on collection scan.
     * This is useful for large collections where not all entries
     * will be used in a given request.
     *
     * @param string|null $locale Optional locale filter (not yet implemented).
     * @return EntryList Lazy-loaded entry list.
     */
    public function lazyFind(?string $locale = null): EntryList
    {
        $paths = [];
        if (!is_dir($this->directory)) {
            return EntryList::lazy([]);
        }

        // Build regex to detect locale-suffixed filenames
        $availableLocales = config('locale.available_locales', ['en']);
        $quotedLocales = implode('|', array_map('preg_quote', $availableLocales));
        $localeVariantPattern = '/\.(' . $quotedLocales . ')\.md$/';

        $dirIterator = new \DirectoryIterator($this->directory);
        foreach ($dirIterator as $file) {
            if ($file->isDot() || $file->isDir()) continue;
            $filename = $file->getFilename();

            // Skip locale-variant files
            if (preg_match($localeVariantPattern, $filename)) {
                continue;
            }

            // Support dated entries and simple slug-based entries
            if (
                preg_match('/^\d{4}-\d{2}-\d{2}[.\-].+\.md$/', $filename) ||
                preg_match('/^[a-z0-9_-]+\.md$/', $filename)
            ) {
                $paths[] = [
                    'path' => $file->getPathname(),
                    'collection' => $this,
                ];
            }
        }

        return EntryList::lazy($paths);
    }

    public function published(): EntryList
    {
        return $this->loadCachedEntries('published', function () {
            return $this->entries()->published();
        });
    }

    protected function ck(string $type): string {
        $locale = Locale::current();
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

    /**
     * Invalidate the cached entry lists of a collection.
     *
     * The keys are written per locale (see ck(): "collection:{type}:{name}:{locale}"),
     * so forgetting only Locale::current() left every other language serving an
     * entry that had just been created, updated, deleted or restored — the panel
     * kept showing a row that no longer exists until another request happened to
     * run in that locale. The site caches had the same mistake before
     * Site::clearCache() was tagged.
     */
    public static function clearCache(string $name): void
    {
        if (!cache_enabled()) {
            return;
        }

        $locales = (array) config('locale.available_locales', ['en']);
        $current = Locale::current();
        if (!in_array($current, $locales, true)) {
            $locales[] = $current;
        }

        foreach ($locales as $locale) {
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

        $locale = $data['locale'] ?? null;
        $defaultLocale = config('locale.default_locale', 'en');
        $availableLocales = config('locale.available_locales', ['en']);
        $localeSuffix = '';
        if ($locale !== null && in_array($locale, $availableLocales) && $locale !== $defaultLocale) {
            $localeSuffix = ".{$locale}";
        }

        $filename = "{$date}.{$slug}{$localeSuffix}.md";
        if (file_exists($this->directory . '/' . $filename)) {
            $counter = 1;
            while (file_exists($this->directory . "/" . $date . "." . $slug . "-" . $counter . $localeSuffix . ".md")) $counter++;
            $filename = "{$date}.{$slug}-{$counter}{$localeSuffix}.md";
        }

        $entry = new Entry($this->directory, $filename, $this);
        $result = $entry->save($data);
        if ($result !== true) {
            // Entry::save() returns a validation array on failure — truthy, but no
            // file was written. Returning the entry anyway made every caller
            // (api/entries/duplicate.php among them) report a successful create
            // for an entry that does not exist.
            $errors = is_array($result) ? ($result['errors'] ?? []) : [];
            throw new \Exception(
                'Entry could not be created: ' . ($errors ? implode('; ', (array) $errors) : 'write failed')
            );
        }
		return $entry;
	}

	/**
	 * Ensure the globals singleton entry exists and return it.
	 *
	 * A globals collection has exactly one entry (the singleton). When none
	 * exists yet (freshly created globals collection), create it idempotently
	 * with a stable filename so the panel can edit it in place. For a normal
	 * collection this throws -- use create() there.
	 *
	 * @return Entry The singleton entry.
	 */
	public function ensureSingleton(): Entry
	{
		if (!$this->isGlobals()) {
			throw new \LogicException('ensureSingleton() is only for globals collections.');
		}
		$entries = $this->entries();
		if ($entries->count() >= 1) {
			return $entries->first();
		}
		if (!is_dir($this->directory)) {
			$this->createDirectory();
		}
		$filename = 'globals.md';
		$entry = new Entry($this->directory, $filename, $this);
		// Skip validation: the singleton is created as an empty draft shell.
		// Required fields are filled in via the panel form and enforced on
		// save (Entry::save validates there) — validating here would make the
		// first open of a globals collection with required fields impossible.
		$result = $entry->save(['title' => $this->name()], true);
		if ($result !== true) {
			$errors = is_array($result) ? ($result['errors'] ?? []) : [];
			throw new \Exception(
				'Globals singleton could not be created: ' . implode('; ', (array) $errors)
			);
		}
		return $entry;
	}

	public function exists(): bool { return is_dir($this->directory); }

	/**
	 * The directory is there, its `_config.yml` is not: a half-installed
	 * collection (C45).
	 *
	 * Such a directory stays a collection and stays listed — dropping it from
	 * Collection::all() would make content that exists on disk unreachable in the
	 * panel and on the frontend. What is lost is the contract that file carries,
	 * and it was lost silently. Measured on the E2E stack with `news/_config.yml`
	 * deleted and its entries kept (1 513 B file, 12 declared fields):
	 *
	 *   - the blueprint falls back to title/date/excerpt/content: 12 fields -> 4.
	 *     Every value in a field the fallback does not declare stops being
	 *     returned by the API and disappears from the entry editor; the file on
	 *     disk keeps it, only every reader loses it.
	 *   - the fallback `date` is a plain text field without `default: today`, so
	 *     the panel's own form can no longer create an entry there: 400 with
	 *     {"date": ["The date format is invalid."]} or "The date is required.".
	 *   - `type: globals` becomes "collection": the singleton rule and the Site
	 *     Settings surface are gone.
	 *   - `softDeletes` becomes false: a delete unlinks the file instead of
	 *     moving it to content/trash/ — beyond recovery.
	 *   - entryTemplate falls back to <name>.php (news-item.php -> news.php).
	 *
	 * Nothing logged and no field said so, so an unconfigured collection looked
	 * exactly like a configured one. This method names the state: the panel
	 * surfaces it, api/collections/create.php can complete the collection, and a
	 * caller that needs the schema (the E2E seed) stops guessing from the name.
	 */
	public function hasMissingConfig(): bool
	{
		return is_dir($this->directory) && !file_exists($this->directory . '/_config.yml');
	}

    public function createDirectory(): bool
    {
        if (!is_dir($this->directory)) {
            if (!mkdir($this->directory, 0755, true)) {
                return false;
            }
        }
        $configFile = $this->directory . '/_config.yml';
        if (!file_exists($configFile)) {
            $fields = $this->config['fields'] ?? ['title', 'date', 'excerpt', 'content'];
            $yaml = "name: {$this->name()}\n";
            $yaml .= "template: {$this->template()}\n";
            $yaml .= "entryTemplate: {$this->entryTemplate()}\n";
            if ($this->isGlobals()) {
                $yaml .= "type: globals\n";
            }
            // The trash behavior is declared in this file (softDeletesEnabled()
            // reads it), so a collection created with it declared must keep it.
            // Without this line the wizard/endpoint could only ever create a
            // collection that deletes entries beyond recovery.
            if (!empty($this->config['softDeletes'])) {
                $yaml .= "softDeletes: true\n";
            }
            // Field schemas belong under blueprint: fields: — that is what
            // Blueprint reads and what hand-authored collections look like.
            // Writing them at the top level made the next reader attach them
            // to the preceding key instead.
            $yaml .= "blueprint:\n  fields:\n";
            foreach ($fields as $field) {
                $yaml .= "    {$field}:\n      type: " . $this->defaultFieldType((string) $field) . "\n";
            }
            atomicFilePutContents($configFile, $yaml);
        }
        return true;
    }

    /**
     * Field type a freshly created collection starts a blueprint field with.
     * Only the input type is chosen here; labels and options are the blueprint
     * editor's job.
     */
    protected function defaultFieldType(string $field): string
    {
        return match ($field) {
            'date' => 'date',
            'excerpt', 'content' => 'textarea',
            default => 'text',
        };
    }

    public function delete(): bool
    {
        if (!is_dir($this->directory)) return true;
        $dir = $this->directory;
        $success = true;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            if ($item->isDir()) {
                if (!@rmdir($item->getRealPath())) {
                    Log::warning('Failed to remove directory during collection delete', ['dir' => $item->getRealPath()]);
                    $success = false;
                }
            } else {
                if (!@unlink($item->getRealPath())) {
                    Log::warning('Failed to remove file during collection delete', ['file' => $item->getRealPath()]);
                    $success = false;
                }
            }
        }
        if (!@rmdir($dir)) {
            Log::warning('Failed to remove collection directory', ['dir' => $dir]);
            $success = false;
        }
        return $success;
    }

    public function url(): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        return $base . Locale::urlFor('/' . $this->name);
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            // Display name from the collection config (name: ...) — the
            // panel shows it as the collection/globals card heading.
            'displayName' => $this->name(),
            'template' => $this->template(),
            'entryTemplate' => $this->entryTemplate(),
            'fields' => $this->fields(),
            'slug' => $this->slug(),
            'type' => $this->type(),
            'isGlobals' => $this->isGlobals(),
            // Directory there, _config.yml not (C45). Callers need to see it:
            // without this the fallback values above read as if the collection
            // had declared them.
            'configMissing' => $this->hasMissingConfig(),
        ];
    }

    /**
     * The collections that modules provide — name => absolute directory
     * inside the module (decision 0031 § 2, PILLAR-02). Discovered once per
     * request: modules are installed files, not runtime state, so a running
     * request has nothing to invalidate.
     *
     * @return array<string, string>
     */
    public static function moduleCollections(): array
    {
        if (self::$moduleCollections === null) {
            try {
                self::$moduleCollections = (new ModuleRegistry())->collections();
            } catch (\Throwable $e) {
                self::$moduleCollections = [];
            }
        }
        return self::$moduleCollections;
    }

    /**
     * The directory a collection name resolves to: its content directory when
     * that exists, otherwise the module directory that provides it
     * (co-location), otherwise the content path — which is then simply
     * missing, the known behaviour for a name without a directory.
     */
    public static function directoryFor(string $name): string
    {
        $contentDir = CONTENT_COLLECTIONS_DIR . '/' . $name;
        if (is_dir($contentDir)) {
            return $contentDir;
        }

        return self::moduleCollections()[$name] ?? $contentDir;
    }

    public static function all(): array
    {
        $collections = [];
        $collectionsDir = CONTENT_COLLECTIONS_DIR;
        if (is_dir($collectionsDir)) {
            foreach (new \DirectoryIterator($collectionsDir) as $file) {
                if ($file->isDot() || !$file->isDir()) continue;
                try {
                    $collections[] = new self($file->getFilename());
                } catch (\Throwable $e) {
                    // Robustness: skip corrupted collections
                }
            }
        }
        foreach (array_keys(self::moduleCollections()) as $moduleCollection) {
            $listed = false;
            foreach ($collections as $c) {
                if ($c->slug() === $moduleCollection) {
                    $listed = true;
                    break;
                }
            }
            if (!$listed) {
                try {
                    $collections[] = new self($moduleCollection);
                } catch (\Throwable $e) {
                    // Robustness: skip corrupted collections
                }
            }
        }
        $configFile = site_config_file();
        if (file_exists($configFile)) {
            try {
                $siteConfig = include $configFile;
                foreach ($siteConfig['collections'] ?? [] as $name => $config) {
                    $exists = false;
                    foreach ($collections as $c) {
                        if ($c->slug() === $name) {
                            $exists = true;
                            break;
                        }
                    }
                    if (!$exists) {
                        $collections[] = self::fromConfig($name, $config);
                    }
                }
            } catch (\Throwable $e) {
                // Handle error in site config
            }
        }
        return $collections;
    }

    /**
     * Whether deleting an entry moves it to the trash instead of removing it.
     *
     * Declared per collection in _config.yml ("softDeletes: true") and read by
     * the panel, which offers Trash/Restore for every collection. The method was
     * a stub returning false, so entries were deleted beyond recovery while the
     * Trash screen stayed empty — the two halves disagreed silently.
     */
    public function softDeletesEnabled(): bool
    {
        return (bool) ($this->config['softDeletes'] ?? false);
    }

    /**
     * The entries of this collection that currently sit in the trash.
     */
    public function trashed(): EntryList
    {
        return new EntryList(TrashedEntry::getAllTrashed($this->name));
    }

    /**
     * Every trashed entry across all collections.
     *
     * The aggregate the trash index lists when no collection is named —
     * the unscoped sibling of trashed().
     */
    public static function allTrashed(): EntryList
    {
        return new EntryList(TrashedEntry::getAllTrashed());
    }

    /**
     * Find one trashed entry by its slug — the identifier the trash
     * endpoints address entries with. Trashed entries keep their original
     * filename; slug() strips the date prefix, and the endpoints match on
     * that stripped identity (the loop they used to carry inline).
     *
     * @return TrashedEntry|null Null when nothing with that slug is trashed.
     */
    public function findTrashed(string $slug): ?TrashedEntry
    {
        foreach (TrashedEntry::getAllTrashed($this->name) as $trashed) {
            if ($trashed->slug() === $slug) {
                return $trashed;
            }
        }

        return null;
    }

    /**
     * Remove a trashed entry for good.
     *
     * @param string $slug Trash filename as the API passes it (extension optional).
     * @return bool False when nothing with that name is trashed.
     */
    public function forceDelete(string $slug): bool
    {
        $trashed = TrashedEntry::find($this->name, $slug);

        return $trashed !== null && $trashed->permanentlyDelete();
    }

    /**
     * Whether entry revisions are recorded for this collection.
     *
     * Enabled by default; opt out per collection via `revisions: false`
     * in _config.yml.
     */
    public function revisionsEnabled(): bool
    {
        return (bool) ($this->config['revisions'] ?? true);
    }

    /**
     * Parse a query string into the shape the entries index filters with:
     * ['term' => string, 'filters' => list<array{field, operator, value}>].
     *
     * The entries-index endpoint's query addresses the collection's entries —
     * the parse rides on the surface that owns them (ARCH-11 instalment 7:
     * QueryParser left the api/ alias seam; the grammar itself is unchanged).
     */
    public function parseQuery(string $queryString): array
    {
        return QueryParser::parse($queryString);
    }

    /**
     * Resolve an entry id or slug to the slug its revisions are keyed by —
     * the panel sends the full entry id, revisions live under Entry::slug().
     */
    public function resolveRevisionSlug(string $idOrSlug): string
    {
        return Revision::resolveEntrySlug($this, $idOrSlug);
    }

    /**
     * All revisions of one entry, sorted by version descending.
     *
     * @return list<Revision>
     */
    public function revisionHistory(string $entrySlug): array
    {
        return Revision::getHistory($this, $entrySlug);
    }

    /** One revision version of one entry, or null when it does not exist. */
    public function revision(string $entrySlug, int $version): ?Revision
    {
        return Revision::getVersion($this, $entrySlug, $version);
    }

    /** How many revision versions one entry carries. */
    public function revisionCount(string $entrySlug): int
    {
        return Revision::count($this, $entrySlug);
    }

    /** Record one entry's current state as a new revision version. */
    public function saveRevision(Entry $entry, string $by = 'admin', string $summary = ''): Revision
    {
        return Revision::save($this, $entry, $by, $summary);
    }

    public static function findByName(string $name): ?self
    {
        foreach (self::all() as $collection) {
            if ($collection->slug() === $name) return $collection;
        }
        return null;
    }

    public function getEntries(?string $locale = null): EntryList
    {
        if ($locale === null) {
            $locale = config('locale.default_locale', 'en');
        }

        $allEntries = $this->entries()->toArray();
        $grouped = [];
        $defaultLocale = config('locale.default_locale', 'en');

        foreach ($allEntries as $entry) {
            $parsed = pathinfo($entry->filename(), PATHINFO_FILENAME);
            $baseSlug = $parsed;
            if (preg_match('/^(.+)\.([a-z]{2}(?:-[a-z]{2})?)$/', $parsed, $match)) {
                $availableLocales = config('locale.available_locales', ['en']);
                if (in_array($match[2], $availableLocales)) {
                    // It is a locale variant
                } else {
                    $baseSlug = $match[1];
                }
            }
            $grouped[$baseSlug][] = $entry;
        }

        $result = [];
        foreach ($grouped as $baseSlug => $entries) {
            $found = false;
            foreach ($entries as $entry) {
                if ($entry->locale() === $locale) {
                    $result[] = $entry;
                    $found = true;
                    break;
                }
            }
            if (!$found && $locale !== $defaultLocale) {
                foreach ($entries as $entry) {
                    if ($entry->locale() === $defaultLocale) {
                        $result[] = $entry;
                        $found = true;
                        break;
                    }
                }
            }
            if ($found) continue;
        }

        usort($result, fn(Entry $a, Entry $b) => strcmp($a->id(), $b->id()));
        return new EntryList($result);
    }

    public function getEntryTranslationMap(string $slug): array { return []; }

    /**
     * Get translation coverage counts per locale.
     *
     * Counts how many entries in this collection have a translation
     * for each available locale. Uses Entry::getAvailableLocales()
     * for consistency with the rest of the system.
     *
     * @return array Associative array keyed by locale code, each value has ['count' => int].
     */
    public function getTranslationCoverage(): array
    {
        $availableLocales = config('locale.available_locales', ['en']);
        $defaultLocale = config('locale.default_locale', 'en');

        $coverage = [];
        foreach ($availableLocales as $locale) {
            $coverage[$locale] = ['count' => 0];
        }

        $entries = $this->entries()->toArray();
        foreach ($entries as $entry) {
            $entryLocales = $entry->getAvailableLocales();
            foreach ($entryLocales as $loc) {
                if (isset($coverage[$loc])) {
                    $coverage[$loc]['count']++;
                }
            }
        }

        return $coverage;
    }
}
