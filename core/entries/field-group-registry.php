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
     * Directory of installed packages (extensions). Their manifests may
     * declare `field_groups` (v1.3 TASK-05); activated packages contribute
     * their groups at load() time.
     *
     * @var string
     */
    private string $packagesDir = '';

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
        $this->packagesDir = defined('BASE_PATH') ? BASE_PATH . '/extensions' : '';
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

        if ($this->groupsDir !== '' && is_dir($this->groupsDir)) {
            foreach (scandir($this->groupsDir) as $file) {
                if (!str_ends_with($file, '.yml') && !str_ends_with($file, '.yaml')) {
                    continue;
                }

                // Sanitize filename to prevent path traversal
                $safeName = basename($file);
                $slug = preg_replace('/\.(yml|yaml)$/', '', $safeName);
                if ($slug === null || $slug === '') {
                    continue;
                }

                $filePath = $this->groupsDir . '/' . $safeName;
                $content = @file_get_contents($filePath);
                if ($content === false) {
                    continue;
                }

                $parsed = YamlParser::parse($content, $filePath);
                if (isset($parsed['fields']) && is_array($parsed['fields'])) {
                    $this->groups[$slug] = ['fields' => $parsed['fields']];
                }
            }
        }

        $this->loadPackageGroups();

        $this->loaded = true;
        return $this;
    }

    /**
     * Register field groups declared by ACTIVATED packages (v1.3 TASK-05).
     *
     * A package's extension.json carries `field_groups: { slug: path.yml }`
     * (ManifestValidator::validateFieldGroupsField gates the shape at
     * install); the files use the same YAML shape as site/fields/. Three
     * rules, each pinned in FieldGroupPackagesTest:
     *   - deactivated means inert: only slugs with `activated` in the state
     *     file contribute;
     *   - the project wins: a site/fields file of the same slug is already
     *     registered, and a package may add structure, not hijack it;
     *   - the loader re-gates the path (containment inside the package
     *     directory, .yml/.yaml tail) — a hand-copied package bypassed the
     *     install validator, and blueprint parsing must not become the
     *     place an escaped path opens a file.
     *
     * Iron Loop: a broken package manifest or group file logs and skips —
     * this runs inside Blueprint::parse, and one bad package must not take
     * every form in the CMS down.
     */
    private function loadPackageGroups(): void
    {
        if ($this->packagesDir === '' || !is_dir($this->packagesDir)) {
            return;
        }

        $settings = [];
        $settingsFile = $this->packagesDir . '/.settings.json';
        if (is_file($settingsFile)) {
            $decoded = json_decode((string) @file_get_contents($settingsFile), true);
            $settings = is_array($decoded) ? $decoded : [];
        }

        // DES-06: activation is RESOLVED state, the manager's rule mirrored
        // here (this registry reads the tree itself): explicit settings wins,
        // and with no entry a default_activated package fires only on the
        // operator's trust list. Module manifests cannot carry the default
        // (the gate blocklist), so modules keep the explicit-activation rule.
        $verified = config('extensions.verified', []);

        foreach (scandir($this->packagesDir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $packageDir = $this->packagesDir . '/' . $entry;
            $manifest = $this->readPackageManifest($packageDir);
            if ($manifest === null) {
                continue;
            }
            $activated = array_key_exists($entry, $settings)
                ? !empty($settings[$entry]['activated'])
                : (is_array($verified)
                    && in_array($entry, $verified, true)
                    && !empty($manifest['default_activated']));
            if (!$activated) {
                continue; // deactivated means inert
            }
            $this->registerPackageGroups($entry, $packageDir, (array) ($manifest['field_groups'] ?? []));
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readPackageManifest(string $packageDir): ?array
    {
        foreach (['extension.json', 'module.json'] as $name) {
            if (!is_file($packageDir . '/' . $name)) {
                continue;
            }
            $decoded = json_decode((string) @file_get_contents($packageDir . '/' . $name), true);
            return is_array($decoded) ? $decoded : null;
        }
        return null;
    }

    /**
     * @param array<string, mixed> $groups slug => package-relative path
     */
    private function registerPackageGroups(string $slug, string $packageDir, array $groups): void
    {
        foreach ($groups as $groupSlug => $groupFile) {
            // Runtime shape guard: the install validator never saw this file
            // if it was hand-copied, and JSON turns numeric-looking keys into
            // ints — re-check the slug pattern here, not with is_string().
            if (
                !is_string($groupFile)
                || !preg_match('#^[a-z0-9]+(-[a-z0-9]+)*$#', (string) $groupSlug)
                || $this->has((string) $groupSlug)
            ) {
                continue; // bad shape is skipped here, hijack is the project's own file
            }

            $target = $this->safePackageFile($packageDir, $groupFile);
            if ($target === null) {
                Log::warning('Extension field group refused - path outside the package or not YAML', [
                    'extension' => $slug,
                    'group' => $groupSlug,
                ]);
                continue;
            }

            $parsed = YamlParser::parse((string) @file_get_contents($target), $target);
            if (!isset($parsed['fields']) || !is_array($parsed['fields'])) {
                Log::warning('Extension field group refused - no fields: block', [
                    'extension' => $slug,
                    'group' => $groupSlug,
                ]);
                continue;
            }

            $this->groups[(string) $groupSlug] = ['fields' => $parsed['fields']];
        }
    }

    /**
     * Resolve a manifest path strictly inside the package directory.
     *
     * @return string|null the real path, or null when it escapes or is not YAML
     */
    private function safePackageFile(string $packageDir, string $groupFile): ?string
    {
        $trimmed = trim($groupFile);
        if ($trimmed === '' || str_contains($trimmed, '..') || !preg_match('#^[a-zA-Z0-9_./-]+\.(yml|yaml)$#', $trimmed)) {
            return null;
        }

        $candidate = $packageDir . '/' . $trimmed;
        $real = realpath($candidate);
        $root = realpath($packageDir);
        if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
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
