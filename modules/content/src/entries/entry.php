<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\ContentReader;

/**
 * gestalt - entry
 *
 * Represents a single content entry within a collection.
 *
 * @method string title() Field accessor via __call (content field 'title').
 * @method string excerpt() Field accessor via __call (content field 'excerpt').
 */

class Entry implements ProviderEntry, ProviderGlobalsEntry
{
    // The write path and the cache-key layout live in the traits (GODFILE-05)
    // — instance-state code moves with zero substitution; the methods stay on
    // Entry exactly where callers find them.
    use EntryWrite;
    use EntryCache;

    protected string $directory;
    protected string $filename;
    protected string $slug;
    protected ?string $locale = null;
    protected ?Collection $collection = null;
    protected array $fields = [];
    protected bool $exists = false;

    /**
     * Fields this instance changed since it was loaded. save() applies exactly
     * these to the file as it is on disk now, so a concurrent save of another
     * field is not reverted (C55). Fields that were only loaded are not dirty.
     *
     * @var array<string,true>
     */
    protected array $dirty = [];

    /**
     * Cached fields from the default-locale file, used for field-level fallback.
     * Null until first fallback access.
     */
    protected ?array $defaultLocaleFields = null;

    /**
     * Whether the default-locale fallback has been attempted.
     */
    protected bool $fallbackLoaded = false;

    /**
     * Field names the blueprint excludes from i18n fallback (`fallback:
     * false`, v1.3 TASK-10). Null until first fallback decision per entry.
     */
    protected ?array $fallbackOptOuts = null;

    /**
     * The hash of the file bytes this instance parsed (QUALITY-58) — the
     * entry cache's validator for the parsed state. Empty until a parse.
     */
    protected string $rawHash = '';

    /**
     * The opener-without-closer fence shape (FORMAT-08, issue #572 —
     * the read skipped it (with the reader's alarm) and the entry must not
     * publish as a plausible empty skeleton. Set on parse, carried through
     * the entry cache; isPublished() is the door.
     */
    protected bool $fenceBroken = false;

    public function __construct(string $directory, string $filename, ?Collection $collection = null, ?string $locale = null)
    {
        $this->directory = rtrim($directory, '/\\');
        $this->filename = basename($filename);
        $this->collection = $collection;
        $this->locale = $locale;
        $parsed = $this->parseFilename($this->filename);
        $this->slug = $parsed['slug'];
        // If locale not explicitly provided, try to detect from filename
        if ($this->locale === null && !empty($parsed['locale'])) {
            $this->locale = $parsed['locale'];
        }
        $this->load();
    }

    protected function load(): void
    {
        // Use the entry's own locale (set from filename or constructor param),
        // falling back to the current locale only when no entry-specific locale exists.
        $locale = $this->locale ?? Locale::current();
        $cacheKey = 'entry:' . ($this->collection ? $this->collection->slug() : 'unknown') . ':' . $this->filename . ':' . $locale;

        // QUALITY-58: the validator is the hash of the file's current bytes,
        // not its mtime — filemtime has 1-second resolution, and a same-second
        // write used to validate the stale entry. An entry without the
        // validator (the legacy mtime shape) is rejected and replaced.
        if (cache_enabled()) {
            $cached = cache()->get($cacheKey);
            // FORMAT-08 (issue #572) grew the payload one key: 'fb' is the
            // opener-without-closer flag, and a cache entry without it is
            // the legacy shape this method has always rejected and replaced
            // (QUALITY-58's precedent) — so the deploy re-parses once and
            // the broken-fence gate cannot be starved by a pre-deploy cache.
            if (is_array($cached) && isset($cached['fields'], $cached['v'], $cached['fb'])) {
                if ($cached['v'] === contentFileValidator($this->getFilePath())) {
                    $this->fields = $cached['fields'];
                    $this->fenceBroken = (bool) $cached['fb'];
                    $this->exists = true;
                    return;
                }
            }
        }

        $filePath = $this->getFilePath();

        if (file_exists($filePath)) {
            $this->exists = true;
            $raw = @file_get_contents($filePath);
            if ($raw === false) {
                throw new \RuntimeException('Cannot read entry file: ' . $filePath);
            }
            $this->parseContentFile($raw, $filePath);
            // The validator hashes exactly the bytes parsed above — validator
            // and data describe one read of the file.
            $this->rawHash = hash('xxh128', $raw);

            if (cache_enabled()) {
                cache()->set($cacheKey, [
                    'fields' => $this->fields,
                    'v' => $this->rawHash,
                    'fb' => $this->fenceBroken,
                ]);
            }
        }
    }

    /**
     * Serialisation detail of the file driver (Decision 0055) — an entry's
     * identity is (collection, slug, locale, ___id), never this path.
     * Consumers outside the content module must not key on it.
     */
    public function getFilePath(): string
    {
        return $this->directory . '/' . $this->filename;
    }

    /**
     * Get the locale for this entry.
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
     * Get available locales for this entry.
     *
     * Scans the directory for variant files like slug.en.md, slug.de.md.
     *
     * @return array Available locale codes.
     */
    public function getAvailableLocales(): array
    {

        // The scan lives in EntryFilename::availableLocales() (QUALITY-08 split
        // 4): same directory walk, same two regexes, same source_id secondary
        // scan — moved, not rewritten. The dead `$baseName` local the old body
        // opened with (assigned, never read anywhere in the file — measured: one
        // occurrence) is recorded as deleted in the new home's comment.
        return EntryFilename::availableLocales(
            $this->directory,
            $this->filename,
            $this->has('___id') ? $this->get('___id') : null
        );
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
     * Clone this entry to a new locale.
     *
     * Copies all fields except those excluded by cloneExcludes in the blueprint.
     * Default excludes: ['date', 'slug']
     *
     * The lifecycle lives in EntryLocaleLifecycle::cloneTo() (GODFILE-05) —
     * the raw field set is handed over, and the copy writes through the
     * public set() (the equivalence is argued in the seam's docblock and
     * pinned by EntrySplitSeamsTest).
     *
     * @param string $locale The target locale.
     * @return Entry The cloned entry.
     */
    public function cloneToLocale(string $locale): self
    {
        return EntryLocaleLifecycle::cloneTo($this, $locale, $this->fields);
    }

    protected function parseContentFile(string $raw, string $filePath): void
    {
        // One grammar (Decision 0050, FORMAT-01; hard cut FORMAT-04):
        // ContentReader owns the read — frontmatter at byte 0. The
        // last-resort branch this replaces (a field named after the file's
        // first line for content carrying no blocks) is gone with the copies
        // it shared with: content without the fence reads as no fields.
        //
        // FORMAT-08 (issue #572), the ambiguous-shape rule: the opener-without-
        // shape is remembered here because the visibility half of the rule
        // lives at this door — isPublished() refuses it. The reader owns the
        // alarm; neither door keeps its own copy of the shape test.
        $this->fenceBroken = ContentReader::openerWithoutCloser($raw);
        $this->fields = ContentReader::read($raw, $filePath);
    }

    protected function parseFilename(string $filename): array
    {

        // The grammar lives in EntryFilename::parse() (QUALITY-08 split 4) —
        // moved verbatim; this seam keeps the 13 call sites unchanged.
        return EntryFilename::parse($filename);
    }

    /**
     * Get a field value by name.
     *
     * @param string $name Field name.
     * @param mixed $default Default value if field is not set.
     * @return mixed The field value or default.
     */
    /**
     * Get a field value with i18n fallback chain.
     *
     * Resolves in order:
     *   1. Current locale fields
     *   2. Default locale file fields (if this entry is not itself the default locale)
     *   3. Provided $default value
     *
     * Mirrors Content::get() so Pages and Collection-Entries behave consistently
     * when a translation is missing or incomplete.
     *
     * @param string $name Field name.
     * @param mixed $default Default value if field is not set in any locale.
     * @return mixed The field value or default.
     */
    public function get(string $name, mixed $default = null): mixed
    {
        // 1. Check current locale fields
        $key = array_key_exists($name, $this->fields) ? $name : strtolower($name);
        if (array_key_exists($key, $this->fields)) {
            $value = $this->fields[$key];
            if ($value !== null && $value !== '' && $value !== false) {
                return $value;
            }
        }

        // 2. Fallback to default locale if this entry is not already the default locale
        $defaultLocale = config('locale.default_locale', 'en');
        if ($this->locale !== null && $this->locale !== $defaultLocale && $this->fieldFallbackAllowed($name)) {
            if (!$this->fallbackLoaded) {
                $this->loadDefaultLocaleFields();
            }
            if ($this->defaultLocaleFields !== null) {
                $fallbackKey = strtolower($name);
                if (array_key_exists($fallbackKey, $this->defaultLocaleFields)) {
                    return $this->defaultLocaleFields[$fallbackKey];
                }
            }
        }

        // 3. Return provided default
        return $default;
    }

    /**
     * Field-level i18n fallback opt-out (v1.3 TASK-10, AC 10.2): a blueprint
     * field may declare `fallback: false` to forbid borrowing the
     * default-locale value. No collection means no blueprint to opt out in —
     * the shipped always-on chain stays untouched for entries without one.
     *
     * The map is built once per entry: Collection::blueprint() rebuilds the
     * Blueprint from config on every call, and get() is the hottest read in
     * rendering — one build per entry, not one per field access.
     */
    private function fieldFallbackAllowed(string $name): bool
    {
        if ($this->collection === null) {
            return true;
        }
        if ($this->fallbackOptOuts === null) {
            $map = [];
            foreach ($this->collection->blueprint()->fields() as $fieldName => $config) {
                if (empty($config['fallback'])) {
                    $map[strtolower((string) $fieldName)] = true;
                }
            }
            $this->fallbackOptOuts = $map;
        }

        return !isset($this->fallbackOptOuts[strtolower($name)]);
    }

    /**
     * Load field values from the default-locale file for fallback resolution.
     * Parsed into a temporary array so it never affects $this->fields.
     *
     * The flow lives in EntryLocaleFallback::load() (QUALITY-08 split 8); the
     * two property writes stay here — null answers the early-return paths.
     */
    protected function loadDefaultLocaleFields(): void
    {
        $this->fallbackLoaded = true;
        $fields = EntryLocaleFallback::load($this->directory, $this->filename, $this->locale);
        if ($fields !== null) {
            $this->defaultLocaleFields = $fields;
        }
    }

    /**
     * Set a field value.
     *
     * @param string $name Field name.
     * @param mixed $value The value to set.
     * @return self For method chaining.
     */
    public function set(string $name, mixed $value): self
    {
        $this->fields[$name] = $value;
        $this->dirty[$name] = true;
        return $this;
    }

    /**
     * Check if a field exists.
     *
     * @param string $name Field name.
     * @return bool True if the field exists.
     */
    public function has(string $name): bool
    {
        return array_key_exists($name, $this->fields);
    }

    public function __call(string $name, array $arguments): mixed
    {
        return $this->get($name, null);
    }

    public function slug(): string
    {
        return $this->slug;
    }

    /**
     * Get the entry date.
     *
     * @param string|null $format Optional date format string (PHP date format).
     * @return string|\DateTime Formatted date string or DateTime object.
     */
    public function date(?string $format = null): string|\DateTime
    {
        $dateStr = $this->get('date', '');
        if ($dateStr === '') {
            $dateStr = $this->parseFilename($this->filename)['date'];
        }
        if ($dateStr === '') {
            return '';
        }

        $dt = new \DateTime($dateStr);
        return $format ? $dt->format($format) : $dt;
    }

    /**
     * Get the entry directory path.
     *
     * Serialisation detail of the file driver (Decision 0055), not identity.
     *
     * @return string Directory path.
     */
    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Get the entry filename.
     *
     * @return string Filename.
     */
    public function filename(): string
    {
        return $this->filename;
    }

    public function id(): string
    {
        return pathinfo($this->filename, PATHINFO_FILENAME);
    }

    public function tags(): array
    {
        $tags = $this->get('tags', '');
        if ($tags === '' || $tags === null) {
            return [];
        }
        // Handle JSON array format: ["tag1","tag2"]
        $trimmed = trim((string)$tags);
        if (str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map('trim', $decoded)));
            }
        }
        // Handle comma-separated format: tag1, tag2
        return array_values(array_filter(array_map('trim', explode(',', $trimmed))));
    }

    public function isPublished(): bool
    {
        // FORMAT-08 (issue #572): the ambiguous fence shape
        // carries no readable status — the default would publish an empty
        // skeleton through the manifest, the freeze and the route. The
        // third answer: not published, loudly (the reader alarmed at the
        // read). status() still reports the field default on purpose: the
        // visibility gate is THIS method, not the field.
        if ($this->fenceBroken) {
            return false;
        }

        return strtolower($this->get('status', 'published')) === 'published';
    }

    public function status(): string
    {
        return $this->get('status', 'published');
    }

    public function collection(): ?Collection
    {
        return $this->collection;
    }

    /**
     * Get the URL for this entry.
     *
     * @param string|null $locale Optional locale for URL generation.
     * @return string The entry URL.
     */
    public function url(?string $locale = null): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        $collectionSlug = $this->collection ? $this->collection->slug() : '';
        $path = '/' . $collectionSlug . '/' . $this->slug;

        return $base . Locale::urlFor($path, $locale);
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    /**
     * The admin view of this entry — identity, well-known fields, the
     * blueprint field map (raw reads) and the translations panel.
     *
     * The composition lives in EntryView::toArray() (GODFILE-05); the raw
     * field set is handed over — the view reads raw values, never the
     * i18n fallback chain (see the seam's docblock).
     */
    public function toArray(): array
    {
        return EntryView::toArray($this, $this->fields);
    }

    public function isTrashed(): bool
    {
        if ($this->collection === null) {
            return false;
        }
        return TrashedEntry::find($this->collection->slug(), $this->filename) !== null;
    }

    public function trash(string $by = 'admin'): bool
    {
        if ($this->collection === null) {
            return false;
        }
        return TrashedEntry::trash($this->collection, $this, $by);
    }

    public function delete(bool $soft = false): bool
    {
        if ($soft && $this->collection !== null) {
            return $this->trash();
        }

        // Record a revision before destructive deletion (if revisions enabled)
        if ($this->collection !== null && $this->collection->revisionsEnabled() && $this->exists) {
            $this->recordRevision();
        }

        // Find and delete ALL locale variants of this entry
        return $this->deleteAllVariants();
    }

    /**
     * Delete a single locale's translation file for this entry.
     *
     * Unlike delete(), which removes ALL locale variants, this removes only
     * the "{slug}.{locale}.md" variant file (same naming scheme as
     * cloneToLocale()), leaving the default-locale file and all other
     * translations untouched. Collection::entries() only instantiates base
     * entries, so this is called on the base Entry with the target locale.
     *
     * The mechanics live in EntryFileRemover::deleteTranslationFile()
     * (QUALITY-08 split 8); the cache invalidation stays — it is the entry's
     * state, not the disk's.
     */
    public function deleteTranslationFile(string $locale): bool
    {
        $deleted = EntryFileRemover::deleteTranslationFile($this->directory, $this->filename, $locale);
        if ($deleted && cache_enabled()) {
            $this->invalidateCache();
        }
        return $deleted;
    }

    /**
     * Delete all locale variants of this entry from disk.
     *
     * Finds files matching the base slug (e.g., "2024-03-15.my-entry.md",
     * "2024-03-15.my-entry.en.md", "2024-03-15.my-entry.de.md") and removes
     * them all to prevent orphaned translation files.
     *
     * The mechanics live in EntryFileRemover::deleteAllVariants()
     * (QUALITY-08 split 8); the `exists` write and the cache invalidation stay
     * — they are the entry's state, not the disk's.
     */
    protected function deleteAllVariants(): bool
    {
        $deleted = EntryFileRemover::deleteAllVariants($this->directory, $this->filename);
        if ($deleted) {
            $this->exists = false;
            if (cache_enabled()) {
                $this->invalidateCache();
            }
        }
        return $deleted;
    }

    public function validateFields(array $data): array
    {
        // The rules live in EntryValidation (GODFILE-05): the blueprint
        // delegation plus the standalone-mode checks.
        return EntryValidation::fields($this->collection, $data);
    }

    public static function sanitizeFields(array $data, ?Blueprint $blueprint = null): array
    {
        // The rules live in EntrySanitizer (GODFILE-05) — pure static.
        return EntrySanitizer::sanitize($data, $blueprint);
    }
}
