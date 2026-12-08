<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - entry
 *
 * Represents a single content entry within a collection.
 */

class Entry implements ProviderEntry, ProviderGlobalsEntry
{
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

        if (cache_enabled()) {
            $cached = cache()->get($cacheKey);
            if (is_array($cached) && isset($cached['fields'], $cached['mtime'])) {
                $filePath = $this->getFilePath();
                $fileMtime = is_file($filePath) ? filemtime($filePath) : 0;
                if ($cached['mtime'] == $fileMtime) {
                    $this->fields = $cached['fields'];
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
            $this->parseContentFile($raw);

            if (cache_enabled()) {
                cache()->set($cacheKey, [
                    'fields' => $this->fields,
                    'mtime' => filemtime($filePath),
                ]);
            }
        }
    }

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
        $baseName = pathinfo($this->filename, PATHINFO_FILENAME);
        $parsed = $this->parseFilename($this->filename);
        $slug = $parsed['slug'];
        $date = $parsed['date'];

        // The base pattern without locale: support both "date.slug" and "date-slug" formats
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

            $fileName = pathinfo($file, PATHINFO_FILENAME);

            // Match dated entries: 2024-07-05.slug.{locale} or 2024-07-05-slug.{locale}
            if ($date !== '' && preg_match('/^' . preg_quote($date, '/') . '[.\-]' . preg_quote($slug, '/') . '\.([a-z]{2}(?:-[a-z]{2})?)$/', $fileName, $match)) {
                $locales[] = $match[1];
            }
            // Match non-dated entries: slug.{locale}
            elseif ($date === '' && preg_match('/^' . preg_quote($slug, '/') . '\.([a-z]{2}(?:-[a-z]{2})?)$/', $fileName, $match)) {
                $locales[] = $match[1];
            }
            // Match default file without locale suffix (both date.slug and date-slug)
            elseif ($date !== '' && (preg_match('/^' . preg_quote($date, '/') . '[.\-]' . preg_quote($slug, '/') . '$/', $fileName))) {
                $locales[] = config('locale.default_locale', 'en');
            }
        }

        // Secondary scan: If this entry has a stable ID, search for any file that references it as source_id.
        // This prevents "orphaned" translations if the slug/filename changed.
        if ($this->has('___id')) {
            $id = $this->get('___id');
            foreach (scandir($this->directory) as $file) {
                if ($file === '.' || $file === '..') continue;
                if (pathinfo($file, PATHINFO_EXTENSION) !== 'md') continue;

                $filePath = $this->directory . '/' . $file;
                $content = @file_get_contents($filePath);
                if ($content && str_contains($content, "source_id: {$id}")) {
                    $parsedFile = $this->parseFilename($file);
                    if ($parsedFile['locale']) {
                        $locales[] = $parsedFile['locale'];
                    } else {
                        $locales[] = config('locale.default_locale', 'en');
                    }
                }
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
     * Clone this entry to a new locale.
     *
     * Creates a new file with the locale suffix and copies all fields.
     *
     * @param string $locale Target locale code.
     * @return self New entry instance for the target locale.
     */
    /**
     * Clone this entry to a new locale.
     *
     * Copies all fields except those excluded by cloneExcludes in the blueprint.
     * Default excludes: ['date', 'slug']
     *
     * @param string $locale The target locale.
     * @return Entry The cloned entry.
     */
    public function cloneToLocale(string $locale): self
    {
        if ($this->hasTranslation($locale)) {
            throw new \RuntimeException("Translation already exists for locale: {$locale}");
        }

        $parsed = $this->parseFilename($this->filename);
        $date = $parsed['date'];
        $slug = $parsed['slug'];

        // Build new filename with locale suffix
        $newFilename = $date !== ''
            ? "{$date}.{$slug}.{$locale}.md"
            : "{$slug}.{$locale}.md";

        // Get clone excludes from blueprint
        $excludes = ['date', 'slug'];
        if ($this->collection) {
            $blueprint = $this->collection->blueprint();
            $blueprintExcludes = $blueprint->cloneExcludes();
            if (is_array($blueprintExcludes)) {
                $excludes = $blueprintExcludes;
            }
        }

        // Create new entry with same fields (minus excluded ones)
        $newEntry = new static($this->directory, $newFilename, $this->collection, $locale);

        // Propagate stable ID for i18n stability
        if ($this->has('___id')) {
            $newEntry->set('source_id', $this->get('___id'));
        }

        foreach ($this->fields as $key => $value) {
            if (!in_array($key, $excludes, true)) {
                $newEntry->fields[$key] = $value;
            }
        }

        // Save to disk to actually create the translation
        if ($newEntry->save() === false) {
            throw new \RuntimeException("Failed to create translation file for locale: {$locale}");
        }

        return $newEntry;
    }

    protected function parseContentFile(string $raw): void
    {
        // Robustly parse the custom === delimiter format, handling multi-line values correctly.
        // Matches: === key\nvalue (until next === key or end of string)
        if (preg_match_all('/^===\s+(\w+)\s*\n(.*?)(?=\n*===\s+\w+|\z)/ms', $raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $fieldName = strtolower($match[1]);
                $fieldValue = trim($match[2]);
                if ($fieldName !== '') {
                    $this->fields[$fieldName] = $fieldValue;
                }
            }
        } else {
            // Fallback for empty files or malformed content
            if (trim($raw) === '') {
                return;
            }
            // Last-resort legacy parsing
            $sections = preg_split('/^===\s+/m', $raw);
            foreach ($sections as $section) {
                $section = ltrim($section, "\r\n");
                if ($section === '') continue;
                $newlinePos = strpos($section, "\n");
                $fieldName = $newlinePos === false ? trim($section) : trim(substr($section, 0, $newlinePos));
                $fieldValue = $newlinePos === false ? '' : trim(substr($section, $newlinePos + 1));
                if ($fieldName !== '') {
                    $this->fields[strtolower($fieldName)] = $fieldValue;
                }
            }
        }
    }

    protected function parseFilename(string $filename): array
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);

        // Support both YYYY-MM-DD.slug and YYYY-MM-DD-slug formats
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[.\-](.+)$/', $name, $match)) {
            $slug = $match[2];
            $locale = null;
            // Check for locale suffix: slug.de or slug.en
            if (preg_match('/^(.+)\.([a-z]{2})(?:-[a-z]{2})?$/', $slug, $localeMatch)) {
                $availableLocales = config('locale.available_locales', ['en']);
                if (in_array($localeMatch[2], $availableLocales)) {
                    $slug = $localeMatch[1];
                    $locale = $localeMatch[2];
                }
            }
            return ['date' => $match[1], 'slug' => $slug, 'locale' => $locale];
        }
        // For non-dated filenames, check for locale suffix
        $locale = null;
        if (preg_match('/^(.+)\.([a-z]{2})(?:-[a-z]{2})?$/', $name, $localeMatch)) {
            $availableLocales = config('locale.available_locales', ['en']);
            if (in_array($localeMatch[2], $availableLocales)) {
                $name = $localeMatch[1];
                $locale = $localeMatch[2];
            }
        }
        return ['date' => '', 'slug' => $name, 'locale' => $locale];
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
        if ($this->locale !== null && $this->locale !== $defaultLocale) {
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
     * Parse `=== field\nvalue` sections from raw entry-file content into an array.
     * Shared by the main content parser and the default-locale fallback loader.
     *
     * @param string $raw Raw file content.
     * @return array<string, string> Field name (lowercase) => value.
     */
    private function extractFields(string $raw): array
    {
        $fields = [];
        if (preg_match_all('/^===\s+(\w+)\s*\n(.*?)(?=\n*===\s+\w+|\z)/ms', $raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $fieldName = strtolower($match[1]);
                if ($fieldName !== '') {
                    $fields[$fieldName] = trim($match[2]);
                }
            }
        }
        return $fields;
    }

    /**
     * Resolve the file path of the default-locale variant of this entry, if any.
     * Tries the suffix-less filename first (e.g. `slug.md`), then the explicit
     * default-locale suffix (e.g. `slug.en.md`) for setups where the default
     * locale is still filed with its own suffix.
     *
     * @return string|null Absolute file path, or null if no default-locale file exists.
     */
    private function defaultLocaleFilePath(): ?string
    {
        $defaultLocale = config('locale.default_locale', 'en');
        $parsed = $this->parseFilename($this->filename);
        $date = $parsed['date'];
        $slug = $parsed['slug'];

        $filename = $date !== '' ? "{$date}.{$slug}.md" : "{$slug}.md";
        $path = $this->directory . '/' . $filename;
        if (is_file($path)) {
            return $path;
        }

        $filename = $date !== '' ? "{$date}.{$slug}.{$defaultLocale}.md" : "{$slug}.{$defaultLocale}.md";
        $path = $this->directory . '/' . $filename;
        return is_file($path) ? $path : null;
    }

    /**
     * Load field values from the default-locale file for fallback resolution.
     * Parsed into a temporary array so it never affects $this->fields.
     */
    protected function loadDefaultLocaleFields(): void
    {
        $this->fallbackLoaded = true;
        $defaultLocale = config('locale.default_locale', 'en');

        if ($this->locale === $defaultLocale) {
            return;
        }

        $path = $this->defaultLocaleFilePath();
        if ($path === null) {
            return;
        }

        $raw = @file_get_contents($path);
        if ($raw === false) {
            return;
        }

        $this->defaultLocaleFields = $this->extractFields($raw);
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
     * @return string|DateTime Formatted date string or DateTime object.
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

    public function toArray(): array
    {
        $currentLocale = $this->locale();
        $rawId = pathinfo($this->filename, PATHINFO_FILENAME);
        $allLocales = config('locale.available_locales', ['en']);
        $localePattern = '/\.(' . implode('|', array_map('preg_quote', $allLocales)) . ')$/';

        $data = [
            'id' => $rawId,
            'base_id' => preg_replace($localePattern, '', $rawId),
            'slug' => $this->slug,
            'filename' => $this->filename,
            'locale' => $currentLocale,
            'url' => $this->url(),
        ];

        // Maintain backward compatibility: expose well-known fields at top level
        $data['date'] = $this->get('date', $this->parseFilename($this->filename)['date']);
        $data['status'] = $this->status();
        $data['title'] = $this->get('title', '');
        $data['excerpt'] = $this->get('excerpt', '');
        $data['content'] = $this->get('content', '');
        $data['image'] = $this->get('image', '');
        $data['tags'] = $this->tags();

        // Expose all fields dynamically from blueprint.
        // Read raw (non-fallback) values here: this feeds the admin edit form and
        // the completion/missing-fields UI, which both need to reflect what THIS
        // translation actually contains — not a value borrowed via the i18n
        // fallback chain, which would hide genuinely untranslated fields from
        // editors. Frontend rendering should keep using get() directly for the
        // fallback benefit.
        if ($this->collection !== null) {
            $blueprint = $this->collection->blueprint();
            $data['fields'] = [];
            foreach ($blueprint->fields() as $fieldName => $fieldConfig) {
                // Return parsed array for tags fields so the admin input renders correctly
                if ($fieldConfig['type'] === 'tags') {
                    $data['fields'][$fieldName] = $this->tags();
                } elseif ($fieldConfig['type'] === 'structure') {
                    // E32: a structure field is array-valued by contract. It is
                    // stored as JSON text; handing the editor a string means it
                    // renders zero blocks and a later save writes what it read.
                    $raw = $this->fields[$fieldName] ?? $this->fields[strtolower($fieldName)] ?? null;
                    if (is_string($raw) && $raw !== '') {
                        $decoded = json_decode($raw, true);
                        $data['fields'][$fieldName] = is_array($decoded) ? $decoded : $raw;
                    } else {
                        $data['fields'][$fieldName] = $raw;
                    }
                } else {
                    $data['fields'][$fieldName] = $this->fields[$fieldName] ?? $this->fields[strtolower($fieldName)] ?? null;
                }
            }
        } else {
            $data['fields'] = $this->fields;
        }

		// Add translation information
		$availableLocales = $this->getAvailableLocales();

		// Blueprint-driven completion metrics (weighted: required=1.0, optional=0.5)
		$blueprintCompletion = 0;
		$hasBlueprint = false;
		if ($this->collection !== null) {
			$blueprint = $this->collection->blueprint();
			$hasBlueprint = true;
			$totalWeight = 0.0;
			$filledWeight = 0.0;
			foreach ($blueprint->fields() as $fieldName => $fieldConfig) {
				$weight = !empty($fieldConfig['required']) ? 1.0 : 0.5;
				$totalWeight += $weight;
				// Read the raw field directly (not via get()): completion must reflect
				// what this translation itself has filled in, not values inherited
				// through the i18n fallback chain — otherwise a translation with
				// entirely blank fields would still show as "complete".
				$value = $this->fields[$fieldName] ?? $this->fields[strtolower($fieldName)] ?? null;
				if ($value !== null && $value !== '' && $value !== false) {
					$filledWeight += $weight;
				}
			}
			$blueprintCompletion = $totalWeight > 0 ? (int) round(($filledWeight / $totalWeight) * 100) : 100;
		}

		// Outdated detection: compare default-locale file mtime with each translation's mtime
		$defaultLocale = config('locale.default_locale', 'en');
		$parsedFn = $this->parseFilename($this->filename);
		$fileDate = $parsedFn['date'];
		$fileSlug = $parsedFn['slug'];
		$srcPath = $this->defaultLocaleFilePath();
		$sourceMtime = $srcPath !== null ? filemtime($srcPath) : 0;

		$data['translations'] = [];
		foreach ($allLocales as $locale) {
			$displayName = config("locale.display_names.{$locale}", $locale);
			$exists = in_array($locale, $availableLocales);
			$isCurrentLocale = $locale === $currentLocale;
			$isDefaultLocale = $locale === $defaultLocale;

			// Blueprint-driven weighted completion percentage
			$completionPercent = 0;
			if ($isCurrentLocale && $hasBlueprint) {
				$completionPercent = $blueprintCompletion;
			} elseif ($exists && !$isCurrentLocale && $hasBlueprint && $this->directory !== null) {
				// Calculate actual completion for non-current locale by reading the
				// translation file's fields directly (entry files use the "=== field"
				// format, not YAML frontmatter — a previous version of this code read
				// them as frontmatter and always fell through to 0%).
				$transFileForPct = $fileDate !== '' ? "{$fileDate}.{$fileSlug}.{$locale}.md" : "{$fileSlug}.{$locale}.md";
				$transPathForPct = $this->directory . '/' . $transFileForPct;
				if (is_file($transPathForPct)) {
					$transRaw = @file_get_contents($transPathForPct);
					if ($transRaw !== false) {
						$transFields = $this->extractFields($transRaw);
						$transTotalWeight = 0.0;
						$transFilledWeight = 0.0;
						foreach ($blueprint->fields() as $fieldName => $fieldConfig) {
							$weight = !empty($fieldConfig['required']) ? 1.0 : 0.5;
							$transTotalWeight += $weight;
							$transVal = $transFields[strtolower($fieldName)] ?? null;
							if ($transVal !== null && $transVal !== '' && $transVal !== false) {
								$transFilledWeight += $weight;
							}
						}
						$completionPercent = $transTotalWeight > 0 ? (int) round(($transFilledWeight / $transTotalWeight) * 100) : 100;
					}
				}
			}

			// Outdated detection: translation is outdated when source was modified after it
			$isOutdated = false;
			if ($exists && !$isDefaultLocale && $sourceMtime > 0) {
				if ($isCurrentLocale) {
					$transMtime = is_file($this->getFilePath()) ? filemtime($this->getFilePath()) : 0;
				} else {
					$transFile = $fileDate !== '' ? "{$fileDate}.{$fileSlug}.{$locale}.md" : "{$fileSlug}.{$locale}.md";
					$transPath = $this->directory . '/' . $transFile;
					$transMtime = is_file($transPath) ? filemtime($transPath) : 0;
				}
				$isOutdated = $transMtime > 0 && $sourceMtime > $transMtime;
			}

			// Status: source | complete | outdated | untranslated
			if ($isDefaultLocale) {
				$status = 'source';
			} elseif (!$exists) {
				$status = 'untranslated';
			} elseif ($isOutdated) {
				$status = 'outdated';
			} else {
				$status = 'complete';
			}

			$data['translations'][$locale] = [
				'exists' => $exists,
				'display_name' => $displayName,
				'completion_percent' => $completionPercent,
				'is_outdated' => $isOutdated,
				'status' => $status,
			];
		}
		$data['available_locales'] = $availableLocales;

        return $data;
    }

    public function recordRevision(string $by = 'admin', string $summary = ''): ?Revision
    {
        if ($this->collection === null || !$this->collection->revisionsEnabled()) {
            return null;
        }

        try {
            return Revision::save($this->collection, $this, $by, $summary);
        } catch (\Exception $e) {
            error_log('[gestalt] Failed to record entry revision: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Serialize one field value for the entry file (E32).
     *
     * A flat list of scalars (tags) is stored comma-joined, as it always was.
     * Anything nested - the blocks of a structure field - cannot survive a
     * join: implode(', ', [...]) on arrays of arrays produced "Array, Array"
     * and the content was gone while the save reported success. Nested values
     * are stored as JSON, which toArray() decodes back on read.
     */
    protected function encodeFieldValue(mixed $value): string
    {
        if (!is_array($value)) {
            return (string) $value;
        }
        foreach ($value as $item) {
            if (is_array($item) || is_object($item)) {
                return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
        return implode(', ', array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $value));
    }

    public function save(array $data = [], bool $skipValidation = false): bool|array
    {
        // Ensure a stable identity exists for i18n stability
        if (!$this->has('___id')) {
            $this->set('___id', bin2hex(random_bytes(16)));
        }

        // Validate data if provided (callers that pre-validate can pass $skipValidation = true)
        if (!$skipValidation && !empty($data)) {
            $validation = $this->validateFields($data);
            if (!$validation['valid']) {
                return $validation;
            }
        }

        // Server-side conditional field filtering: strip values for fields
        // whose 'if' conditions evaluate to false. This prevents clients from
        // saving data for conditionally-hidden fields via direct API calls.
        if ($this->collection !== null && !empty($data)) {
            $blueprint = $this->collection->blueprint();
            $data = $blueprint->filterConditionalFields($data);
        }

        if ($this->collection !== null && $this->collection->revisionsEnabled() && $this->exists) {
            $revision = $this->recordRevision();
            if ($revision === null) {
                // Revision save failed - log but continue
                error_log('[gestalt] Failed to record revision for entry: ' . $this->filename);
            }
        }

        foreach ($data as $key => $value) {
            $this->fields[$key] = $value;
            $this->dirty[$key] = true;
        }

        $filePath = $this->getFilePath();
        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            try {
                if (!mkdir($dir, 0755, true)) {
                    return false;
                }
            } catch (\Throwable $e) {
                Log::error('Failed to create entry directory', ['dir' => $dir, 'error' => $e->getMessage()]);
                return false;
            }
        }

        // Read-modify-write under one lock (C55). The file is re-read HERE, at
        // the moment of the write, and only what this instance changed is
        // applied. Before this, a save carried the field set of a copy loaded
        // earlier and wrote all of it back - so a concurrent save of a
        // different field was reverted, with a success response. The lock that
        // wrapped only the write serialised torn files, never concurrent edits.
        $bytes = withContentWriteLock($filePath, function () use ($filePath) {
            $onDisk = $this->fieldsOnDisk($filePath);

            // A target that does not exist yet - first save, rename, duplicate, the first
            // locale copy - has nothing to merge onto: the whole loaded field set IS
            // the new file, exactly as before this change (saveAs depends on it).
            $merged = $onDisk === [] ? $this->fields : $onDisk;
            foreach ($this->dirty as $name => $wasSet) {
                if (array_key_exists($name, $this->fields)) {
                    // The format lowercases every field name on read
                    // (parseContentFile), so the merged key follows suit.
                    $merged[strtolower($name)] = $this->fields[$name];
                }
            }

            // The identity belongs to the file, not to whichever writer is
            // second: two first saves of a new entry must not mint two ids.
            if (isset($onDisk['___id'])) {
                $merged['___id'] = $onDisk['___id'];
            }

            if (!isset($merged['status'])) {
                $merged['status'] = 'published';
            }

            $this->fields = $merged;

            return atomicFilePutContents($filePath, rtrim($this->renderFields($merged)) . "\n");
        });
        $result = $bytes !== false;
        if ($result) {
            // What this call changed is on disk now; a later save of the same
            // instance must not push it over a newer edit by someone else (C55).
            $this->dirty = [];
            $this->exists = true;
            if (cache_enabled()) {
                $this->invalidateCache();
            }
        }

        return $result;
    }

    /**
     * The entry's fields as they are on disk at this moment.
     *
     * @param string $filePath The entry file.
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
     * Render the '=== field' block format.
     *
     * @param array<string,mixed> $fields Field name => value.
     * @return string File body without the final newline.
     */
    protected function renderFields(array $fields): string
    {
        $output = '';
        foreach ($fields as $key => $value) {
            $output .= '=== ' . $key . "\n" . $this->encodeFieldValue($value) . "\n\n";
        }

        return $output;
    }

    public function saveAs(string $newFilename, array $data = []): bool|array
    {
        // Validate BEFORE any file operation to prevent data loss
        if (!empty($data)) {
            $validation = $this->validateFields($data);
            if (!$validation['valid']) {
                return $validation;
            }
        }

        // Capture the old path before the filename changes. The old file is only
        // removed AFTER the new file has been written successfully, so a failed
        // save (disk full, permissions) can never lose the entry.
        $oldPath = $this->exists ? $this->getFilePath() : null;
        $nameChanges = $oldPath !== null && $oldPath !== ($this->directory . '/' . basename($newFilename));

        $this->filename = basename($newFilename);
        $this->slug = $this->parseFilename($this->filename)['slug'];

        $result = $this->save($data, true); // already validated above

        if ($nameChanges && $result === true && $oldPath !== null && file_exists($oldPath)) {
            if (!@unlink($oldPath)) {
                Log::warning('saveAs: failed to remove old entry file', ['old' => $oldPath]);
            }
        }

        return $result;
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
     */
    public function deleteTranslationFile(string $locale): bool
    {
        $parsed = $this->parseFilename($this->filename);
        $date = $parsed['date'];
        $slug = $parsed['slug'];

        $translationFilename = $date !== ''
            ? "{$date}.{$slug}.{$locale}.md"
            : "{$slug}.{$locale}.md";

        $filePath = $this->directory . '/' . $translationFilename;
        if (!is_file($filePath)) {
            return false;
        }

        if (!@unlink($filePath)) {
            return false;
        }

        if (cache_enabled()) {
            $this->invalidateCache();
        }

        return true;
    }

    /**
     * Delete all locale variants of this entry from disk.
     *
     * Finds files matching the base slug (e.g., "2024-03-15.my-entry.md",
     * "2024-03-15.my-entry.en.md", "2024-03-15.my-entry.de.md") and removes
     * them all to prevent orphaned translation files.
     */
    protected function deleteAllVariants(): bool
    {
        $parsed = $this->parseFilename($this->filename);
        $date = $parsed['date'];
        $slug = $parsed['slug'];

        // Build regex to match all locale variants of this entry
        if ($date !== '') {
            // Dated entries: YYYY-MM-DD.slug.md or YYYY-MM-DD-slug.md (with optional .locale)
            $pattern = '/^' . preg_quote($date, '/') . '[.\-]' . preg_quote($slug, '/') . '(?:\.([a-z]{2}(?:-[a-z]{2})?)?)?\.md$/';
        } else {
            // Non-dated entries: slug.md (with optional .locale)
            $pattern = '/^' . preg_quote($slug, '/') . '(?:\.([a-z]{2}(?:-[a-z]{2})?)?)?\.md$/';
        }

        if (!is_dir($this->directory)) {
            return true;
        }

        $deleted = false;
        $scanErrors = 0;
        foreach (scandir($this->directory) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            if (preg_match($pattern, $file)) {
                $filePath = $this->directory . '/' . $file;
                if (@unlink($filePath)) {
                    $deleted = true;
                } else {
                    $scanErrors++;
                }
            }
        }

        if ($scanErrors > 0 && !$deleted) {
            Log::warning('Failed to delete all entry variants', [
                'directory' => $this->directory,
                'filename' => $this->filename,
                'scanErrors' => $scanErrors,
            ]);
        }

        if ($deleted) {
            $this->exists = false;
            if (cache_enabled()) {
                $this->invalidateCache();
            }
        }

        return $deleted;
    }

    protected function getCollectionName(): string
    {
        return $this->collection ? $this->collection->slug() : 'unknown';
    }

    protected function invalidateCache(): void
    {
        $collectionName = $this->getCollectionName();
        $locale = $this->locale() ?? config('locale.default_locale', 'en');
        cache()->forget('entry:' . $collectionName . ':' . $this->filename . ':' . $locale);
        // Invalidate collection-level caches for ALL locale variants
        $locales = config('locale.available_locales', ['en']);
        foreach ($locales as $loc) {
            cache()->forget('collection:entries:' . $collectionName . ':' . $loc);
            cache()->forget('collection:published:' . $collectionName . ':' . $loc);
        }
        // Invalidate template caches for this entry
        $this->invalidateTemplateCaches();
    }

    /**
     * Invalidate template caches for this entry.
     * Uses targeted cache invalidation instead of O(n*m) file scanning.
     */
    protected function invalidateTemplateCaches(): void
    {
        if (!cache_enabled()) {
            return;
        }

        $collectionName = $this->getCollectionName();
        if ($collectionName === null) {
            return;
        }

        $slug = $this->slug();

        // Invalidate all cache entries for this entry and collection
        // This is O(1) per key instead of O(n*m) file scanning
        $cache = cache();

        // Entry-specific cache keys
        $cache->forget('entry:' . $collectionName . ':' . $slug);
        $cache->forget('entry:published:' . $collectionName . ':' . $slug);

        // Collection cache keys
        $cache->forget('collection:entries:' . $collectionName);
        $cache->forget('collection:published:' . $collectionName);

        // Template cache for this entry (all templates). BASE_PATH-anchored
        // fallback: a __DIR__-relative path would silently point into the wrong
        // tree if this file ever moves (PILLAR-04: modules/content/src/entries/).
        $templateDir = defined('SITE_TEMPLATES_DIR') ? SITE_TEMPLATES_DIR : BASE_PATH . '/site/templates';
        foreach (glob($templateDir . '/*.php') as $templateFile) {
            $templateKey = md5($templateFile);
            $cache->forget('template:' . $templateKey . ':' . $slug);
        }
    }

    public function validateFields(array $data): array
    {
        if ($this->collection !== null) {
            $blueprint = $this->collection->blueprint();
            return $blueprint->validateEntryData($data);
        }

        // Fallback for entries without a collection (standalone mode)
        $errors = [];

        foreach ($data as $fieldName => $value) {
            if (in_array($fieldName, ['title', 'slug']) && ($value === '' || $value === null)) {
                $errors[$fieldName] = "The {$fieldName} field is required.";
                continue;
            }

            if ($fieldName === 'date' && $value !== '') {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value))) {
                    $errors[$fieldName] = 'Date must be in YYYY-MM-DD format.';
                }
            }

            if ($fieldName === 'status' && $value !== '') {
                if (!in_array(strtolower(trim($value)), ['draft', 'published'], true)) {
                    $errors[$fieldName] = 'Status must be either "draft" or "published".';
                }
            }

            if ($fieldName === 'slug' && $value !== '' && $value !== null) {
                if (!preg_match('/^[a-z0-9_-]+$/', preg_replace('/[^a-z0-9_-]/', '-', strtolower(trim($value))))) {
                    $errors[$fieldName] = 'Slug contains invalid characters.';
                }
            }

            if ($fieldName === 'image' && $value !== '' && $value !== null) {
                if (filter_var(trim($value), FILTER_VALIDATE_URL) === false) {
                    $errors[$fieldName] = 'Image must be a valid URL.';
                }
            }

            if (in_array($fieldName, ['title', 'excerpt', 'tags']) && strlen((string)$value) > 255) {
                $errors[$fieldName] = "The {$fieldName} field must not exceed 255 characters.";
            }

            if ($fieldName === 'excerpt' && strlen((string)$value) > 500) {
                $errors[$fieldName] = 'Excerpt must not exceed 500 characters.';
            }
        }

        return empty($errors) ? ['valid' => true] : ['valid' => false, 'errors' => $errors];
    }

    public static function sanitizeFields(array $data, ?Blueprint $blueprint = null): array
    {
        // If a blueprint is provided (e.g. from Collection::create), use it
        if ($blueprint !== null) {
            return $blueprint->sanitizeEntryData($data);
        }

        // Fallback for entries without a blueprint (standalone mode)
        $sanitized = [];

        foreach ($data as $fieldName => $value) {
            switch (strtolower($fieldName)) {
                case 'title':
                    $sanitized[$fieldName] = Sanitizer::string((string)$value, 255);
                    break;

                case 'slug':
                    $sanitized[$fieldName] = Sanitizer::slug((string)$value);
                    break;

                case 'excerpt':
                    $sanitized[$fieldName] = Sanitizer::string((string)$value, 500);
                    break;

                case 'content':
                    // Decision 0035: a content field is Markdown — stored as
                    // typed; Str::markdown() escapes at render time.
                    $sanitized[$fieldName] = (string)$value;
                    break;

                case 'image':
                    $sanitized[$fieldName] = Sanitizer::safeUrl((string)$value) ?: '';
                    break;

                case 'tags':
                    $sanitized[$fieldName] = Sanitizer::string((string)$value, 255);
                    break;

                case 'date':
                    $sanitized[$fieldName] = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string)$value)) ? trim($value) : date('Y-m-d');
                    break;

                case 'status':
                    $sanitized[$fieldName] = in_array(strtolower(trim((string)$value)), ['draft', 'published'], true)
                        ? strtolower(trim($value))
                        : 'published';
                    break;

                default:
                    if (is_array($value)) {
                        $sanitized[$fieldName] = array_map(function ($v) {
                            return is_string($v) ? Sanitizer::string($v, 255) : $v;
                        }, $value);
                    } else {
                        $sanitized[$fieldName] = Sanitizer::string((string)$value, 500);
                    }
                    break;
            }
        }

        return $sanitized;
    }
}
