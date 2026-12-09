<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\YamlParser;

/**
 * gestalt - Field Group Registry
 *
 * Central registry for reusable field groups. Field groups are YAML
 * definitions stored in site/fields/*.yml and can be referenced by
 * any collection blueprint via the top-level `extends` key.
 *
 * Group YAML format:
 *   fields:
 *     meta_title:
 *       type: text
 *       label: Meta Title
 *
 * Blueprint usage:
 *   extends: [seo-fields, author-fields]
 *   fields:
 *     body:
 *       type: markdown
 */
class FieldGroupRegistry
{
    /**
     * Singleton instance.
     *
     * @var self|null
     */
    private static ?self $instance = null;

    /**
     * Registered field groups.
     *
     * @var array<string, array{fields: array}>
     */
    private array $groups = [];

    /**
     * Directory where field group YAML files are stored.
     *
     * @var string
     */
    private string $groupsDir;

    /**
     * Whether groups have been loaded from disk.
     *
     * @var bool
     */
    private bool $loaded = false;

    /**
     * Private constructor — use instance() to access.
     */
    private function __construct()
    {
        $this->groupsDir = defined('SITE_DIR') ? SITE_DIR . '/fields' : '';
    }

    /**
     * Get the singleton instance.
     *
     * @return self
     */
    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Load all field groups from YAML files in site/fields/*.yml.
     *
     * @return self
     */
    public function load(): self
    {
        if ($this->loaded) {
            return $this;
        }

        if ($this->groupsDir === '' || !is_dir($this->groupsDir)) {
            $this->loaded = true;
            return $this;
        }

        foreach (scandir($this->groupsDir) as $file) {
            if (!str_ends_with($file, '.yml') && !str_ends_with($file, '.yaml')) {
                continue;
            }

            // Sanitize filename to prevent path traversal
            $safeName = basename($file);
            $slug = rtrim(substr($safeName, 0, -4), 'a'); // Remove .yml or .yaml
            // Actually, just remove the extension properly
            $slug = preg_replace('/\.(yml|yaml)$/', '', $safeName);
            if ($slug === null || $slug === '') {
                continue;
            }

            $filePath = $this->groupsDir . '/' . $safeName;
            $content = @file_get_contents($filePath);
            if ($content === false) {
                continue;
            }

            $parsed = YamlParser::parse($content);
            if (is_array($parsed) && isset($parsed['fields']) && is_array($parsed['fields'])) {
                $this->groups[$slug] = ['fields' => $parsed['fields']];
            }
        }

        $this->loaded = true;
        return $this;
    }

    /**
     * Register a field group programmatically (for extensions).
     *
     * @param string $name Group slug name.
     * @param array $fields Field definitions.
     * @return void
     */
    public function register(string $name, array $fields): void
    {
        $this->groups[$name] = ['fields' => $fields];
    }

    /**
     * Get a field group by slug.
     *
     * @param string $name Group slug.
     * @return array|null Group data or null if not found.
     */
    public function get(string $name): ?array
    {
        return $this->groups[$name] ?? null;
    }

    /**
     * Get all registered field groups.
     *
     * @return array<string, array{fields: array}>
     */
    public function all(): array
    {
        return $this->groups;
    }

    /**
     * Check if a field group exists.
     *
     * @param string $name Group slug.
     * @return bool True if exists.
     */
    public function has(string $name): bool
    {
        return array_key_exists($name, $this->groups);
    }

    /**
     * Remove a field group.
     *
     * @param string $name Group slug.
     * @return bool True if removed.
     */
    public function unregister(string $name): bool
    {
        if (!$this->has($name)) {
            return false;
        }
        unset($this->groups[$name]);
        return true;
    }

    /**
     * Expand extends references in a blueprint config.
     *
     * Resolves the top-level `extends` key by loading referenced
     * field groups and merging their fields into the config.
     * Inline field options override group defaults.
     *
     * @param array $config Blueprint configuration array.
     * @return array Modified configuration with groups expanded.
     */
    public function expand(array $config): array
    {
        if (!isset($config['extends']) || !is_array($config['extends'])) {
            return $config;
        }

        $extends = $config['extends'];
        $mergedFields = [];

        // Merge group fields in order (later groups override earlier)
        foreach ($extends as $groupName) {
            $group = $this->get((string) $groupName);
            if ($group !== null && isset($group['fields']) && is_array($group['fields'])) {
                foreach ($group['fields'] as $fieldName => $fieldDef) {
                    $mergedFields[$fieldName] = $fieldDef;
                }
            }
        }

        // Inline fields override group fields
        $inlineFields = $config['fields'] ?? [];
        if (is_array($inlineFields)) {
            foreach ($inlineFields as $fieldName => $fieldDef) {
                $mergedFields[$fieldName] = $fieldDef;
            }
        }

        // Remove extends key and replace fields
        unset($config['extends']);
        $config['fields'] = $mergedFields;

        return $config;
    }

    /**
     * Reset all groups (for testing).
     *
     * @internal
     */
    public function reset(): void
    {
        $this->groups = [];
        $this->loaded = false;
    }
}
