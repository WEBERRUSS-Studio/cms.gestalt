<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\YamlParser;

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
                throw new RuntimeException("Cannot read content file: {$contentFile}");
            }
            $this->parseContentFile($content);
        }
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
     * Scans the directory for index.{locale}.md variants and
     * performs a secondary source_id scan for orphaned translations.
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

        // Secondary scan: search for files referencing this content via source_id
        if ($this->has('___id')) {
            $locales = array_merge($locales, $this->findLocalesBySourceId($this->get('___id')));
        }

        return array_values(array_unique($locales));
    }

    /**
     * Find locale codes by scanning directory files that reference a given source_id.
     *
     * Prevents orphaned translations if the slug or filename changed.
     *
     * @param string $id The stable identity (___id) to search for.
     * @return array Locale codes found via source_id references.
     */
    /**
     * The secondary scan of getAvailableLocales(): files whose BLOCK fields
     * carry source_id = $id, checked with parseBlockFields() — the reader the
     * content classes load with — so the reference grammar is the one grammar
     * (QUALITY-26; the entry side scans the same way in EntryFilename). It
     * used to search for the literal "source_id: {$id}", a shape no CMS writer
     * ever produced, so the protection its comment promised never worked.
     *
     * Measured finding, recorded on the row: this scan can never add a locale
     * the primary scan missed — it extracts with the same index.* filename
     * patterns the primary uses — so its result is always a subset. Fixing
     * the shape keeps the two scans honest together; removing the redundant
     * scan is a follow-up decision, not this fix.
     *
     * @param string $id The stable id (___id) to look for.
     * @return string[] Locale codes found via source_id references.
     */
    protected function findLocalesBySourceId(string $id): array
    {
        $locales = [];
        if (!is_dir($this->directory)) {
            return $locales;
        }

        foreach (scandir($this->directory) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            if (pathinfo($file, PATHINFO_EXTENSION) !== 'md') {
                continue;
            }

            $filePath = $this->directory . '/' . $file;
            $content = @file_get_contents($filePath);
            $fields = $content ? parseBlockFields($content) : [];
            if (($fields['source_id'] ?? null) === $id) {
                if (preg_match('/^index\.([a-z]{2}(?:-[a-z]{2})?)\.md$/', $file, $match)) {
                    $locales[] = $match[1];
                } elseif ($file === 'index.md') {
                    $locales[] = config('locale.default_locale', 'en');
                }
            }
        }

        return $locales;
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

        // Create new content instance for target locale
        $newContent = new static($this->directory, $locale);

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
     * Parse content from a file, supporting both YAML frontmatter and
     * the '=== fieldname' delimited format. YAML frontmatter (between
     * leading --- delimiters) is parsed first; === sections override
     * any duplicate keys.
     *
     * YAML frontmatter:
     *   ---
     *   title: My Title
     *   template: default
     *   ---
     *   === content
     *   Body text here
     *
     * === delimited format:
     *   === title
     *   My Title
     *
     *   === content
     *   Body text here
     */
    protected function parseContentFile(string $raw): void
    {
        // 1. Try to extract and parse YAML frontmatter
        $bodyAfterFrontmatter = $raw;
        if (preg_match('/^---\s*\n(.*?)^---\s*$/ms', $raw, $fmMatch)) {
            $frontmatterYaml = $fmMatch[1];
            $bodyAfterFrontmatter = ltrim(substr($raw, strlen($fmMatch[0])), "\r\n");

            try {
                $fmData = \gestalt\utils\YamlParser::parse($frontmatterYaml);
                if (is_array($fmData)) {
                    foreach ($fmData as $key => $value) {
                        $this->fields[strtolower((string)$key)] = $value;
                    }
                }
            } catch (\Throwable $e) {
                // If YAML parsing fails, fall through to === parsing with the full raw content
                $bodyAfterFrontmatter = $raw;
            }
        }

        // 2. Parse '=== fieldname' sections from remaining body
        $sections = preg_split('/^===\s+/m', $bodyAfterFrontmatter);

        foreach ($sections as $section) {
            // Skip leading empty content before first marker
            $section = ltrim($section, "\r\n");
            if ($section === '') {
                continue;
            }

            // First line = field name, remainder = value
            $newlinePos = strpos($section, "\n");
            if ($newlinePos === false) {
                $fieldName = trim($section);
                $fieldValue = '';
            } else {
                $fieldName = trim(substr($section, 0, $newlinePos));
                $fieldValue = trim(substr($section, $newlinePos + 1));
            }

            if ($fieldName !== '') {
                $this->fields[strtolower($fieldName)] = $fieldValue;
            }
        }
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
                $tmpFields = [];
                if (preg_match_all('/^===\s+(\w+)\s*\n(.*?)(?=\n*===\s+\w+|\z)/ms', $content, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $match) {
                        $tmpFields[strtolower($match[1])] = trim($match[2]);
                    }
                }
                $this->defaultLocaleFields = $tmpFields;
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

    public function field(string $name): ?field
    {
        if (!$this->has($name)) {
            return null;
        }

        return new Field($name, $this->fields[$name]);
    }

    /**
     * Write content back to index.md (or index.{locale}.md) in '=== fieldname' format.
     */
    public function save(): bool
    {
        // Ensure a stable identity exists for i18n stability
        if (!$this->has('___id')) {
            $this->set('___id', bin2hex(random_bytes(16)));
        }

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
        return withContentWriteLock($contentFile, function () use ($contentFile) {
            $onDisk = $this->fieldsOnDisk($contentFile);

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
     * The file's fields as they are on disk at this moment.
     *
     * @return array<string,string> [] for a file that does not exist yet.
     */
    protected function fieldsOnDisk(string $filePath): array
    {
        // A writer that waited on the lock must not see the previous stat cache.
        clearstatcache(true, $filePath);
        $raw = @file_get_contents($filePath);

        return $raw === false ? [] : parseBlockFields($raw);
    }

    /**
     * Render the '=== field' block format of the current field set.
     *
     * Shared grammar: `renderBlockFields()` in core/helpers.php, the writer twin
     * of `parseBlockFields()`. This method used to carry its own copy, which
     * imploded every array — a structure field saved through `Page::save()` came
     * out as `Array, Array` where the entry path stored JSON (QUALITY-25).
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
