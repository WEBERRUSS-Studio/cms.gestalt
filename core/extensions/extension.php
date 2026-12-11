<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Extension Class
 *
 * Represents a single extension with metadata, state, and capabilities.
 */
class Extension
{
    /**
     * Default manifest template.
     *
     * @var array<string, mixed>
     */
    private const DEFAULT_MANIFEST = [
        'name' => '',
        'slug' => '',
        'version' => '1.0.0',
        'description' => '',
        'author' => '',
        'website' => '',
        // Minimum version is intentionally NOT defaulted here: the key must
        // stay absent so minimumCmsVersion() can distinguish "canonical"
        // from "legacy alias only" instead of shadowing both with 1.0.0.
        'activation_hook' => 'activate',
        'deactivation_hook' => 'deactivate',
        'uninstall_hook' => 'uninstall',
        'admin_menu' => [],
        'capabilities' => ['admin'],
        'hooks' => [],
    ];

    protected string $slug;
    protected string $path;
    protected array $manifest;
    protected bool $activated;
    protected ?string $error = null;

    /**
     * Extension dependencies (slug => version constraint).
     *
     * @var array<string, string>
     */
    protected array $dependencies;

    /**
     * Extension conflicts (slug => version constraint or '*' for all versions).
     *
     * @var array<string, string>
     */
    protected array $conflicts;

    /**
     * Whether the extension supports per-user activation (A/B testing).
     *
     * @var bool
     */
    protected bool $multiUser;

    /**
     * Roles allowed to use this extension when multi_user is enabled.
     *
     * @var array<int, string>
     */
    protected array $allowedRoles;

    /**
     * Registered hook listeners (event => array of listener references).
     *
     * @var array<string, array<int, callable>>
     */
    protected array $hookListeners = [];

    /**
     * Whether the extension is verified — i.e. listed in the server-side
     * allowlist (config `extensions.verified`; empty by default — the release's
     * bundled slugs are that config list, never a core constant, decision
     * 0031 §2). A extension's own manifest has no say here.
     *
     * @var bool
     */
    protected bool $verified;

    /**
     * Create a new Extension instance.
     *
     * @param string $slug Extension slug (unique identifier).
     * @param string $path Absolute filesystem path to the extension directory.
     * @param array<string, mixed> $manifest Parsed extension.json data.
     * @param bool $activated Whether the extension is currently activated.
     * @param bool $verified Whether the extension is verified (from a trusted source).
     */
    public function __construct(string $slug, string $path, array $manifest, bool $activated = false, bool $verified = false)
    {
        $this->slug = $slug;
        $this->path = rtrim($path, DIRECTORY_SEPARATOR);
        $this->manifest = array_replace(self::DEFAULT_MANIFEST, $manifest);
        $this->activated = $activated;
        // Never read $verified from the manifest: a extension may not declare
        // itself trusted (audit SEC-3). Only ExtensionManager assigns it, from the
        // server-side allowlist that ships with the CMS.
        $this->verified = $verified;
        $this->dependencies = $manifest['dependencies'] ?? [];
        $this->conflicts = $manifest['conflicts'] ?? [];
        $this->multiUser = $manifest['multi_user'] ?? false;
        $this->allowedRoles = $manifest['allowed_roles'] ?? [];
    }

    /**
     * Factory: create a extension from a directory path.
     * Returns null if the extension is invalid.
     *
     * @param string $path Absolute path to the extension directory.
     * @param bool $activated Activation state from settings.
     * @return self|null
     */
    public static function fromDirectory(string $path, bool $activated = false): ?self
    {
        $manifestFile = $path . DIRECTORY_SEPARATOR . 'extension.json';

        if (!is_file($manifestFile)) {
            return null;
        }

        $content = file_get_contents($manifestFile);
        if ($content === false) {
            return null;
        }

        $manifest = json_decode($content, true);

        if (!is_array($manifest)) {
            return null;
        }

        // Validate manifest schema using ManifestValidator
        $validation = ManifestValidator::validateExtensionManifest($manifest);
        if (!$validation['valid']) {
            $errors = implode(', ', $validation['errors']);
            Log::warning('Extension manifest validation failed', [
                'path' => $path,
                'errors' => $validation['errors'],
            ]);
            return null;
        }

        return new self($manifest['slug'], $path, $manifest, $activated);
    }

    /**
     * Validate a extension manifest and throw an exception if invalid.
     *
     * @param array<string, mixed> $manifest The parsed JSON data to validate.
     * @return void
     * @throws ManifestValidationException When validation fails.
     */
    /**
     * Validate a extension manifest and throw an exception if invalid.
     *
     * @param array<string, mixed> $manifest The parsed JSON data to validate.
     * @return void
     * @throws ManifestValidationException When validation fails.
     */
    public static function validateManifestStrict(array $manifest): void
    {
        $validation = ManifestValidator::validateExtensionManifest($manifest);
        if (!$validation['valid']) {
            throw new ManifestValidationException(
                'Extension manifest validation failed: ' . implode(', ', $validation['errors']),
            );
        }
    }

    /**
     * Get the extension slug (unique identifier).
     */
    public function slug(): string
    {
        return $this->slug;
    }

    /**
     * Get the extension display name.
     */
    public function name(): string
    {
        return $this->manifest['name'] ?? $this->slug;
    }

    /**
     * Get the extension version string.
     */
    public function version(): string
    {
        return $this->manifest['version'] ?? '1.0.0';
    }

    /**
     * Get the extension version as a numeric code for comparison.
     * Format: MAJOR * 10000 + MINOR * 100 + PATCH
     */
    public function versionCode(): int
    {
        $parts = array_map('intval', explode('.', $this->version()));
        return $parts[0] * 10000 + ($parts[1] ?? 0) * 100 + ($parts[2] ?? 0);
    }

    /**
     * Get the extension description.
     */
    public function description(): string
    {
        return $this->manifest['description'] ?? '';
    }

    /**
     * Get the extension author.
     */
    public function author(): string
    {
        return $this->manifest['author'] ?? '';
    }

    /**
     * Get the extension website URL.
     */
    public function website(): string
    {
        return $this->manifest['website'] ?? '';
    }

    /**
     * Get the minimum required CMS version.
     *
     * Canonical manifest field is "gestalt_min_version". The field is optional —
     * the install-time ManifestValidator checks its format only when it is present
     * — and the fallback below is what "absent" means. "minimum_cms_version" is a
     * legacy alias, still honoured for already-published extensions; the canonical
     * field wins when both exist.
     */
    public function minimumCmsVersion(): string
    {
        // The fallback must not sit above the product's own line. A floor of 1.0.0
        // while the core is 0.1.0 made every manifest that omits the optional field
        // fail activation — the opposite of optional, and invisible while
        // isCompatible() had the undefined-constant branch. Decision 0023 made 0.1.0
        // the first public release, so that is the version an undeclared minimum
        // should mean.
        return $this->manifest['gestalt_min_version']
            ?? $this->manifest['minimum_cms_version']
            ?? '0.1.0';
    }

    /**
     * Get the absolute filesystem path.
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * Get the URL path to the extension directory.
     */
    public function url(): string
    {
        $base = defined('BASE_PATH') ? BASE_PATH : '';
        $basePath = str_replace('\\', '/', $base);
        $extensionPath = str_replace('\\', '/', $this->path);

        $relative = str_replace($basePath, '', $extensionPath);
        $relative = ltrim($relative, '/');

        $baseUrl = defined('BASE_URL') ? BASE_URL : '';
        return $baseUrl . '/' . $relative;
    }

    /**
     * Get the full manifest array.
     *
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        return $this->manifest;
    }

    /**
     * Check if the extension is activated.
     */
    public function isActivated(): bool
    {
        return $this->activated;
    }

    /**
     * Set the activation state.
     */
    public function setActivated(bool $activated): void
    {
        $this->activated = $activated;
    }

    /**
     * Check if the extension is compatible with the current CMS version.
     */
    public function isCompatible(): bool
    {
        if (defined('GESTALT_VERSION')) {
            $cmsVersion = GESTALT_VERSION;
            $minVersion = $this->minimumCmsVersion();
            return VersionComparator::satisfies($cmsVersion, '>=' . $minVersion);
        }
        return true;
    }

    /**
     * Get the admin menu items defined by the extension.
     *
     * @return array<int, array<string, string>>
     */
    public function adminMenu(): array
    {
        return $this->manifest['admin_menu'] ?? [];
    }

    /**
     * Get the extension capabilities.
     *
     * @return array<int, string>
     */
    public function capabilities(): array
    {
        return $this->manifest['capabilities'] ?? ['admin'];
    }

    /**
     * Get the activation hook function name.
     *
     * Returns a namespaced hook name to prevent collisions between extensions.
     * Format: {slug}_{hook} (e.g. "hello_world_activate").
     */
    public function activationHook(): string
    {
        $hook = $this->manifest['activation_hook'] ?? 'activate';
        return $this->hookPrefix() . '_' . $hook;
    }

    /**
     * Get the deactivation hook function name.
     *
     * Returns a namespaced hook name to prevent collisions between extensions.
     * Format: {slug}_{hook} (e.g. "hello_world_deactivate").
     */
    public function deactivationHook(): string
    {
        $hook = $this->manifest['deactivation_hook'] ?? 'deactivate';
        return $this->hookPrefix() . '_' . $hook;
    }

    /**
     * Get the uninstall hook function name.
     *
     * Returns a namespaced hook name to prevent collisions between extensions.
     * Format: {slug}_{hook} (e.g. "hello_world_uninstall").
     */
    public function uninstallHook(): string
    {
        $hook = $this->manifest['uninstall_hook'] ?? 'uninstall';
        return $this->hookPrefix() . '_' . $hook;
    }

    /**
     * Hook-function prefix: the slug with dashes turned into underscores.
     *
     * PHP function names cannot contain dashes, and kebab-case is the slug
     * convention — a dashed slug such as hello-world namespaces its
     * lifecycle hooks as hello_world_*. Deriving the name from the raw slug
     * produced an invalid identifier, function_exists() answered false, and
     * every dashed-slug extension's lifecycle hook was silently skipped.
     */
    private function hookPrefix(): string
    {
        return str_replace('-', '_', $this->slug);
    }

    /**
     * Get any validation error message.
     */
    public function error(): ?string
    {
        return $this->error;
    }

    /**
     * Set an error message.
     */
    public function setError(?string $error): void
    {
        $this->error = $error;
    }

    /**
     * Get extension dependencies.
     *
     * @return array<string, string> Associative array of slug => version constraint.
     */
    public function getDependencies(): array
    {
        return $this->dependencies;
    }

    /**
     * Get extension conflicts.
     *
     * @return array<string, string> Associative array of slug => version constraint or '*'.
     */
    public function getConflicts(): array
    {
        return $this->conflicts;
    }

    /**
     * Check extension dependencies against currently active extensions.
     * Returns an array of unmet dependency descriptions (empty = all met).
     *
     * @param array<string, Extension> $activeExtensions Active extensions indexed by slug.
     * @return array<int, string> List of unmet dependency descriptions.
     */
    public function checkDependencies(array $activeExtensions): array
    {
        $unmet = [];

        foreach ($this->dependencies as $requiredSlug => $constraint) {
            if (!isset($activeExtensions[$requiredSlug])) {
                $unmet[] = "Extension requires '{$requiredSlug}' {$constraint}, but it is not activated.";
                continue;
            }

            $installedVersion = $activeExtensions[$requiredSlug]->version();
            if (!$this->satisfiesVersionConstraint($installedVersion, $constraint)) {
                $unmet[] = "Extension requires '{$requiredSlug}' {$constraint}, but version {$installedVersion} is activated.";
            }
        }

        return $unmet;
    }

    /**
     * Check if the extension's CMS version requirement is satisfied.
     *
     * @param string $cmsVersion The current CMS version (e.g., "1.0.0").
     * @return string|null Error message if not satisfied, null if satisfied.
     */
    public function checkCmsVersion(string $cmsVersion): ?string
    {
        $minVersion = $this->minimumCmsVersion();

        if (!VersionComparator::satisfies($cmsVersion, '>=' . $minVersion)) {
            return "Extension requires CMS version >= {$minVersion}, but version {$cmsVersion} is installed.";
        }

        return null;
    }

    /**
     * Check extension conflicts against currently active extensions.
     * Returns an array of conflict descriptions (empty = no conflicts).
     *
     * @param array<string, Extension> $activeExtensions Active extensions indexed by slug.
     * @return array<int, string> List of conflict descriptions.
     */
    public function checkConflicts(array $activeExtensions): array
    {
        $found = [];

        foreach ($this->conflicts as $conflictSlug => $constraint) {
            if (!isset($activeExtensions[$conflictSlug])) {
                continue;
            }

            // '*' means conflict with any version
            if ($constraint === '*') {
                $found[] = "Extension conflicts with '{$conflictSlug}' (any version), which is activated.";
                continue;
            }

            $installedVersion = $activeExtensions[$conflictSlug]->version();
            if ($this->satisfiesVersionConstraint($installedVersion, $constraint)) {
                $found[] = "Extension conflicts with '{$conflictSlug}' {$constraint} (version {$installedVersion} is activated).";
            }
        }

        return $found;
    }

    /**
     * Check if an installed version satisfies a version constraint.
     *
     * Supports operators: >=, <=, >, <, =, ^ (compatible), ~ (patch-level compatible).
     * If no operator is given, '=' is assumed.
     *
     * @param string $installed The installed version string (e.g. "1.2.3").
     * @param string $constraint The constraint string (e.g. ">=1.0.0", "^2.0", "~1.2.0").
     * @return bool True if the installed version satisfies the constraint.
     */
    protected function satisfiesVersionConstraint(string $installed, string $constraint): bool
    {
        return VersionComparator::satisfies($installed, $constraint);
    }

    /**
     * Get the hooks defined in the manifest.
     *
     * @return array<string, string> Associative array of event => hook file path.
     */
    public function hooks(): array
    {
        return $this->manifest['hooks'] ?? [];
    }

    /**
     * Absolute path of the template-override directory this package declares
     * (v1.3 TASK-14), or '' when it declares none or the directory is absent.
     *
     * The manifest value is install-validated (ManifestValidator), but the
     * lookup re-derives containment from the package path on every request —
     * a hand-edited manifest cannot point the resolver outside the package.
     */
    public function templatesDir(): string
    {
        $declared = $this->manifest['templates'] ?? '';
        if (!is_string($declared) || trim($declared) === '') {
            return '';
        }

        $candidate = $this->path . DIRECTORY_SEPARATOR . trim($declared);
        $real = realpath($candidate);
        $root = realpath($this->path);
        if ($real === false || $root === false || !PathValidator::isInsideRoot($real, $root) || !is_dir($real)) {
            return '';
        }

        return $real;
    }

    /**
     * Get the field groups declared in the manifest (v1.3 TASK-05).
     *
     * @return array<string, string> Associative array of group slug => package-relative .yml path.
     */
    public function fieldGroups(): array
    {
        return $this->manifest['field_groups'] ?? [];
    }

    /**
     * Get the settings declared in the manifest (v1.3 TASK-13).
     *
     * @return array<string, array<string, mixed>> Setting key => typed declaration.
     */
    public function settings(): array
    {
        return $this->manifest['settings'] ?? [];
    }

    /**
     * Register a hook listener for this extension.
     *
     * @param string $event The event name.
     * @param callable $listener The listener callback.
     * @param string $hookFile The hook file path (for reference).
     * @return void
     */
    public function registerHookListener(string $event, callable $listener, string $hookFile): void
    {
        if (!isset($this->hookListeners[$event])) {
            $this->hookListeners[$event] = [];
        }
        $this->hookListeners[$event][] = $listener;
    }

    /**
     * Get all registered hook listeners for an event.
     *
     * @param string $event The event name.
     * @return array<int, callable>
     */
    public function getHookListeners(string $event): array
    {
        return $this->hookListeners[$event] ?? [];
    }

    /**
     * Get all registered hook listeners.
     *
     * @return array<string, array<int, callable>>
     */
    public function getAllHookListeners(): array
    {
        return $this->hookListeners;
    }

    /**
     * Clear all registered hook listeners (for deactivation).
     */
    public function clearHookListeners(): void
    {
        $this->hookListeners = [];
    }

    /**
     * Get exportable data for API responses.
     *
     * @return array<string, mixed>
     */
    /**
     * Check if the extension supports per-user activation.
     */
    public function isMultiUser(): bool
    {
        return $this->multiUser;
    }

    /**
     * Check if the extension is on the server-side allowlist.
     */
    public function isVerified(): bool
    {
        return $this->verified;
    }

    /**
     * Cheap change detector for the extension directory: file count, total size
     * and newest mtime. Use this on hot paths (discovery runs per request);
     * when it differs from a stored value, confirm with contentHash().
     */
    public function contentFingerprint(): string
    {
        $files = $this->collectFiles();
        $size = 0;
        $newest = 0;

        foreach ($files as $relative) {
            $absolute = $this->path . DIRECTORY_SEPARATOR . $relative;
            $size += (int) @filesize($absolute);
            $newest = max($newest, (int) @filemtime($absolute));
        }

        return hash('sha256', count($files) . ':' . $size . ':' . $newest);
    }

    /**
     * SHA-256 over every file in the extension directory (paths + contents).
     * Deterministic: file order is sorted, so a rename changes the hash.
     */
    public function contentHash(): string
    {
        $material = '';

        foreach ($this->collectFiles() as $relative) {
            $absolute = $this->path . DIRECTORY_SEPARATOR . $relative;
            $material .= $relative . chr(0) . (string) @file_get_contents($absolute) . chr(0);
        }

        return hash('sha256', $material);
    }

    /**
     * Relative paths of all files in the extension directory, sorted.
     *
     * @return list<string>
     */
    private function collectFiles(): array
    {
        if (!is_dir($this->path)) {
            return [];
        }

        $prefix = $this->path . DIRECTORY_SEPARATOR;
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = str_replace($prefix, '', $file->getPathname());
            }
        }

        sort($files);
        return $files;
    }

    /**
     * Get the allowed roles for this extension.
     *
     * @return array<int, string>
     */
    public function getAllowedRoles(): array
    {
        return $this->allowedRoles;
    }

    /**
     * Get exportable data for API responses.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name(),
            'version' => $this->version(),
            'description' => $this->description(),
            'author' => $this->author(),
            'website' => $this->website(),
            'active' => $this->activated,
            'verified' => $this->verified,
            'compatible' => $this->isCompatible(),
            'minimum_cms_version' => $this->minimumCmsVersion(),
            'dependencies' => $this->dependencies,
            'conflicts' => $this->conflicts,
            'admin_menu' => $this->adminMenu(),
            'capabilities' => $this->capabilities(),
            'url' => $this->url(),
            'multi_user' => $this->multiUser,
            'allowed_roles' => $this->allowedRoles,
            // 'verified' = listed on the server-side allowlist, never taken
            // from the extension's own manifest (audit SEC-3).
            'trust_level' => $this->verified ? 'verified' : 'unverified',
        ];
    }
}
