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
    // Config assembly, the entry-list cache and the create/write path live in
    // the traits (GODFILE-06) — instance-state code moves with zero
    // substitution; the methods stay on Collection exactly where callers find
    // them. Discovery and the locale view are static seams the delegators
    // below call (their surfaces never re-point).
    use CollectionConfigLoad;
    use CollectionCache;
    use CollectionCreate;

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

    /**
     * Parse a YAML string into an associative or indexed array.
     * Delegates to YamlParser for reusable, DRY parsing logic.
     */
    protected function parseYaml(string $yaml, ?string $source = null): array
    {
        return YamlParser::parse($yaml, $source);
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
     * The raw stored field map — `_fields.yml` where it exists, the
     * `blueprint.fields` of `_config.yml` otherwise (loadConfig's merge:
     * `_fields.yml` wins for blueprint.fields). The counterpart of
     * Page::rawBlueprintFields(): the terminal's blueprint:show/set
     * round-trip speaks exactly this map, never blueprint()'s normalized
     * view — re-saving THAT bloats the file (the note in PageBlueprint,
     * measured again as drill noise by OPR-12). Empty when the collection
     * carries no stored blueprint at all.
     *
     * @return array<string,array<string,mixed>>
     */
    public function rawBlueprintFields(): array
    {
        if (isset($this->config['blueprint']) && is_array($this->config['blueprint'])
            && isset($this->config['blueprint']['fields']) && is_array($this->config['blueprint']['fields'])) {
            return $this->config['blueprint']['fields'];
        }

        return [];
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
                    // One bad file degrades one entry, never the collection
                    // (QUALITY-75): an unreadable file (the wrong chown
                    // after a root CLI run) used to throw out of this loop
                    // and take the whole listing — and every page that
                    // shows entries — into a 500. Skip it, alarm once,
                    // name it.
                    try {
                        $entries[] = new Entry($this->directory, $filename, $this);
                    } catch (\RuntimeException $e) {
                        Log::warning('Unreadable entry file, skipped: ' . $this->directory . '/' . $filename);
                    }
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

    public function latest(int $count = 5): EntryList { return $this->entries()->latest($count); }

    public function find(string $slug): ?Entry { return $this->entries()->findBySlug($slug); }

    public function findByFilename(string $filename): ?Entry { return $this->entries()->findByFilename($filename); }

	public function exists(): bool { return is_dir($this->directory); }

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
        // The library door, not only the API door, owns discovery invalidation.
        self::clearCache($this->name);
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
     * inside the module (decision 0031 § 2). The discovery lives in
     * CollectionDiscovery (GODFILE-06); this is the collection's surface
     * for it — callers hold a Collection and never name the seam.
     */
    public static function moduleCollections(): array
    {
        return CollectionDiscovery::moduleCollections();
    }

    /**
     * The directory a collection name resolves to (content directory,
     * module co-location, then the content path). The resolution lives in
     * CollectionDiscovery (GODFILE-06).
     */
    public static function directoryFor(string $name): string
    {
        return CollectionDiscovery::directoryFor($name);
    }

    public static function all(): array
    {
        return CollectionDiscovery::all();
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
        // The lookup lives in CollectionDiscovery (GODFILE-06).
        return CollectionDiscovery::findByName($name);
    }

    /**
     * The entries of this collection in one locale. The grouping and the
     * default-locale fallback live in CollectionLocaleView (GODFILE-06).
     */
    public function getEntries(?string $locale = null): EntryList
    {
        return CollectionLocaleView::groupEntries($this->entries(), $locale);
    }

    public function getEntryTranslationMap(string $slug): array { return []; }

    /**
     * Translation coverage counts per locale. The counting lives in
     * CollectionLocaleView::coverage (GODFILE-06).
     */
    public function getTranslationCoverage(): array
    {
        return CollectionLocaleView::coverage($this->entries()->toArray());
    }

}
