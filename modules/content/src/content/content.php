<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\ContentReader;
use gestalt\utils\FieldVersion;

/**
 * gestalt - content Manager
 *
 * Handles content file parsing and management.
 */

class Content
{
    protected string $directory;
    protected ?string $locale = null;
    protected array $fields = [];

    /**
     * Fields this instance changed since it was loaded. save() applies exactly
     * these to the file as it is on disk now, so a concurrent save of another
     * field is not reverted (C55).
     *
     * @var array<string,true>
     */
    protected array $dirty = [];
    protected bool $exists = false;

    /**
     * The hash of the file bytes this instance parsed (QUALITY-58) — the
     * content cache's validator for the parsed state. Empty until a parse.
     */
    protected string $rawHash = '';

    /**
     * Cached fields from the default locale file, used for fallback resolution.
     * Null until first fallback access.
     */
    protected ?array $defaultLocaleFields = null;

    /**
     * Whether the default locale fallback has been attempted.
     */
    protected bool $fallbackLoaded = false;

    public function __construct(string $directory, ?string $locale = null)
    {
        $this->directory = rtrim($directory, '/\\');
        $this->locale = $locale;
        $this->load();
    }

    /**
     * Get the locale for this content.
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

    protected function load(): void
    {
        $contentFile = $this->getContentFilePath();

        if (file_exists($contentFile)) {
            $this->exists = true;
            $content = @file_get_contents($contentFile);
            if ($content === false) {
                throw new \RuntimeException("Cannot read content file: {$contentFile}");
            }
            $this->parseContentFile($content);
            // QUALITY-58: the cache validator hashes exactly the bytes parsed
            // here — an entry's validator and its data always describe one read.
            $this->rawHash = hash('xxh128', $content);
        }
    }

    /**
     * The hash of the bytes this instance parsed — the content cache's
     * validator for the parsed state (QUALITY-58). Empty when nothing was
     * parsed (no file, or a cache-restored instance, which never sets).
     */
    public function rawHash(): string
    {
        return $this->rawHash;
    }

    /**
     * Get the content file path, locale-aware.
     *
     * Returns directory/index.{locale}.md if locale is set, otherwise directory/index.md.
     *
     * @return string The full path to the content file.
     */
    protected function getContentFilePath(): string
    {
        if ($this->locale !== null && $this->locale !== config('locale.default_locale', 'en')) {
            return $this->directory . '/index.' . $this->locale . '.md';
        }
        return $this->directory . '/index.md';
    }

    /**
     * Get available locales for this content.
     *
     * Scans the directory for index.{locale}.md variants: on this side the
     * FILENAME is the locale signal. A secondary source_id scan used to run
     * here too; it extracted with these same index.* patterns, so its result
     * was always a subset of this primary scan — a measured finding recorded
     * on QUALITY-26, and the reason it was removed. The entry side keeps its
     * secondary scan: entry filenames vary, and there the orphans are real.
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
     * Get all ___i18n_hashes for this content.
     *
     * @return array|null Map of field_name => hash, or null if not set.
     */
    public function getI18nHashes(): ?array
    {
        $hashes = $this->get('___i18n_hashes');
        if (is_string($hashes)) {
            $decoded = json_decode($hashes, true);
            return is_array($decoded) ? $decoded : null;
        }
        return is_array($hashes) ? $hashes : null;
    }

    /**
     * Generate ___i18n_hashes for all current fields.
     * Hidden fields (prefixed with ___) are excluded from hashing.
     *
     * @return array Map of field_name => sha1 hash.
     */
    public function generateI18nHashes(): array
    {
        $hashes = [];
        foreach ($this->fields as $key => $value) {
            // Skip hidden/internal fields
            if (str_starts_with($key, '___')) {
                continue;
            }
            $hashes[$key] = sha1(is_array($value) ? json_encode($value) : (string)$value);
        }
        return $hashes;
    }

    /**
     * Clone this content to a new locale.
     *
     * @param string $locale Target locale code.
     * @return self New content instance for the target locale.
     * @throws \RuntimeException If translation already exists.
     */
    public function cloneToLocale(string $locale): self
    {
        if ($this->hasTranslation($locale)) {
            throw new \RuntimeException("Translation already exists for locale: {$locale}");
        }

        // Create new content instance for target locale. Content is subclassed
        // nowhere (measured), so new self is what new static always meant here
        // (ARCH-13 batch 6).
        $newContent = new self($this->directory, $locale);

        // Propagate stable ID for i18n stability
        if ($this->has('___id')) {
            $newContent->set('source_id', $this->get('___id'));
        }

        // Initialize i18n hashes from source for field-level change tracking
        $newContent->set('___i18n_hashes', json_encode($this->generateI18nHashes()));

        // Copy all fields
        foreach ($this->fields as $key => $value) {
            $newContent->set($key, $value);
        }

        return $newContent;
    }

    /**
     * Parse a content file into the field map.
     *
     * The grammar lives in gestalt\utils\ContentReader (Decision 0050,
     * FORMAT-01; hard cut FORMAT-04): frontmatter at byte 0 is the only
     * shape. The half-landed path this replaces tried the fence first and
     * then re-scanned the body for `===` sections, so a pure frontmatter+body
     * file yielded a garbage field named after the body's first line — pinned
     * red-first by ContentFrontmatterBodyDefectTest.
     */
    protected function parseContentFile(string $raw): void
    {
        $this->fields = ContentReader::read($raw, $this->getContentFilePath());
    }

    /**
     * Get a field value with i18n fallback chain.
     *
     * Resolves in order:
     *   1. Current locale fields
     *   2. Default locale file fields (if not already in default locale)
     *   3. Provided $default value
     *
     * @param string $name Field name.
     * @param mixed $default Default value if field is not set in any locale.
     * @return mixed The field value or default.
     */
    public function get(string $name, mixed $default = null): mixed
    {
        // 1. Check current locale fields
        if (array_key_exists($name, $this->fields)) {
            $value = $this->fields[$name];
            if ($value !== null && $value !== '' && $value !== false) {
                return $value;
            }
        }

        // 2. Fallback to default locale if not already in default locale
        $defaultLocale = config('locale.default_locale', 'en');
        if ($this->locale !== null && $this->locale !== $defaultLocale) {
            if (!$this->fallbackLoaded) {
                $this->loadDefaultLocaleFields();
            }
            if ($this->defaultLocaleFields !== null && array_key_exists($name, $this->defaultLocaleFields)) {
                return $this->defaultLocaleFields[$name];
            }
        }

        // 3. Return provided default
        return $default;
    }

    /**
     * Load field values from the default locale file for fallback resolution.
     */
    protected function loadDefaultLocaleFields(): void
    {
        $this->fallbackLoaded = true;
        $defaultLocale = config('locale.default_locale', 'en');

        if ($this->locale === $defaultLocale) {
            return;
        }

        $defaultFile = $this->directory . '/index.md';
        if (is_file($defaultFile)) {
            $content = @file_get_contents($defaultFile);
            if ($content !== false) {
                // Parse into temporary fields without affecting $this->fields
                // — through the one grammar (Decision 0050, FORMAT-01); this
                // site carried its own copy of the `===` regex.
                $this->defaultLocaleFields = ContentReader::read($content, $defaultFile);
            }
        }
    }

    public function set(string $name, mixed $value): self
    {
        $this->fields[$name] = $value;
        $this->dirty[$name] = true;
        return $this;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->fields);
    }

    public function toArray(): array
    {
        return $this->fields;
    }

    /**
     * Set all fields from an array (used for cache restoration).
     */
    public function setData(array $data): self
    {
        $this->fields = $data;
        $this->exists = true;
        return $this;
    }

    public function field(string $name): ?Field
    {
        if (!$this->has($name)) {
            return null;
        }

        return new Field($name, $this->fields[$name]);
    }

    /**
     * Write content back to index.md (or index.{locale}.md) in frontmatter format.
     */
    public function save(?array $precondition = null, array $declared = []): bool|array
    {
        $contentFile = $this->getContentFilePath();

        $dir = dirname($contentFile);
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0755, true)) {
                return false;
            }
        }

        // Read-modify-write under this content file's one lock (C55): re-read
        // what is on disk now, apply only the fields this instance changed, and
        // recompute the i18n hashes from that merged set. This path is what a
        // Page::save() writes through, and it had no lock at all: a save that
        // carried the field set of an older copy wrote all of it back and
        // reverted whatever a concurrent writer had changed in between.
        //
        // Decision 0063: the same field-aware precondition as Entry::save() —
        // checked inside the lock, against the fresh read, only for the fields
        // this instance changes. The declared set arrives from the page door
        // so both sides of the test compute over the same declaration.
        // Token-less writers keep C55 semantics.
        return withContentWriteLock($contentFile, function () use ($contentFile, $precondition, $declared) {
            $onDisk = $this->fieldsOnDisk($contentFile);

            if ($precondition !== null) {
                $incoming = [];
                foreach ($this->dirty as $name => $wasSet) {
                    // QUALITY-118: ___id is internal identity state, not a
                    // user-field claim. A legacy file loaded without it has no
                    // fingerprint for it; the lock reconciles it below.
                    if (strtolower((string) $name) === '___id') {
                        continue;
                    }
                    if (array_key_exists($name, $this->fields)) {
                        $incoming[$name] = $this->fields[$name];
                    }
                }
                $resolution = FieldVersion::resolve(
                    $incoming,
                    $precondition['fields'],
                    $onDisk,
                    $declared
                );
                if ($resolution['conflicting'] !== []) {
                    return ['conflict' => ['fields' => $resolution['conflicting'], 'disk' => $onDisk]];
                }
                // Narrow to what the claim test confirms this instance changed.
                $this->dirty = array_intersect_key($this->dirty, $resolution['changed']);
            }

            // QUALITY-118: initialize a missing legacy identity only here, under
            // the existing write lock and after the claim resolution. A disk
            // identity always wins; two first writers cannot mint duplicates.
            if (isset($onDisk['___id'])) {
                $this->fields['___id'] = $onDisk['___id'];
            } elseif (!$this->has('___id')) {
                $this->set('___id', bin2hex(random_bytes(16)));
            } else {
                $this->dirty['___id'] = true;
            }

            // A target that does not exist yet - first save, the first locale copy -
            // has nothing to merge onto: the whole loaded field set IS the new file.
            $merged = $onDisk === [] ? $this->fields : $onDisk;
            foreach ($this->dirty as $name => $wasSet) {
                if (array_key_exists($name, $this->fields)) {
                    // Fields are read back lowercased (parseContentFile).
                    $merged[strtolower($name)] = $this->fields[$name];
                }
            }

            // The identity belongs to the file, not to whichever writer is
            // second: two first saves of a new file must not mint two ids.
            if (isset($onDisk['___id'])) {
                $merged['___id'] = $onDisk['___id'];
            }

            $this->fields = $merged;
            // Field-level i18n hashes, computed from what is actually written.
            $this->set('___i18n_hashes', json_encode($this->generateI18nHashes()));

            ksort($this->fields); // Ensure consistent ordering

            $written = atomicFilePutContents($contentFile, rtrim($this->renderFields()) . "\n");
            if ($written !== false) {
                // What this call changed is on disk now; the next save must not
                // push those same values over a later edit by someone else.
                $this->dirty = [];
                $this->exists = true;

                return true;
            }

            return false;
        });
    }

    /**
     * The fields as they are on this file right now, the unparsed view the
     * version precondition needs (Decision 0063). Page::save() pre-checks a
     * carried claim with this before touching anything, so a defined refusal
     * records no revision; the authoritative check still runs inside save()'s
     * lock, against the fresh read under the lock.
     *
     * @return array<string,string> (empty when the file does not exist yet)
     */
    public function storedFields(): array
    {
        return $this->fieldsOnDisk($this->getContentFilePath());
    }

    /**
     * The file's fields as they are on disk at this moment.
     *
     * @param string $filePath The content file.
     * @return array<string,string> (empty when the file does not exist yet)
     */
    protected function fieldsOnDisk(string $filePath): array
    {
        // A writer that waited on the lock must not see the previous stat cache.
        clearstatcache(true, $filePath);
        $raw = @file_get_contents($filePath);

        return $raw === false ? [] : ContentReader::read($raw, $filePath);
    }

    /**
     * Render the frontmatter file shape of the current field set.
     *
     * Shared grammar: `renderBlockFields()` in core/helpers.php, which emits
     * through `FrontmatterWriter` (FORMAT-02). This method used to carry its
     * own copy, which imploded every array — a structure field saved through
     * `Page::save()` came out as `Array, Array` where the entry path stored
     * JSON (QUALITY-25).
     *
     * @return string File body without the final newline.
     */
    protected function renderFields(): string
    {
        return renderBlockFields($this->fields);
    }

    public function delete(): bool
    {
        foreach (['index.md', '_fields.yml'] as $filename) {
            $path = $this->directory . '/' . $filename;
            if (file_exists($path)) {
                unlink($path);
            }
        }

        $this->exists = false;
        $this->fields = [];

        return true;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function markdown(?string $field = null): string
    {
        $fieldName = $field ?? $this->getDefaultMarkdownField();
        $value = $this->get($fieldName, '');
        return Str::markdown(is_array($value) ? implode(', ', $value) : $value);
    }

    /**
     * Get the default markdown field name from blueprint configuration.
     * Falls back to 'content' if no markdown-type field is defined.
     */
    protected function getDefaultMarkdownField(): string
    {
        // Try to find a 'markdown'-type field from any available blueprint
        // In content context, we don't have direct access to blueprint,
        // so fall back to 'content' for backward compatibility
        return 'content';
    }
}
