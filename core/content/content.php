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
    protected bool $exists = false;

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
     * Scans the directory for index.{locale}.md variants.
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

    public function get(string $name, mixed $default = null): mixed
    {
        return $this->fields[$name] ?? $default;
    }

    public function set(string $name, mixed $value): self
    {
        $this->fields[$name] = $value;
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

        ksort($this->fields); // Ensure consistent ordering
        
        $output = '';
        foreach ($this->fields as $key => $value) {
            if (is_array($value)) {
                $value = implode(', ', $value);
            }
            $output .= '=== ' . $key . "\n" . $value . "\n\n";
        }

        $dir = dirname($contentFile);
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0755, true)) {
                return false;
            }
        }

        return atomicFilePutContents($contentFile, rtrim($output) . "\n", LOCK_EX) !== false;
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
