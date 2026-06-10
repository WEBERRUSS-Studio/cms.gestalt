<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Plugin Class
 *
 * Represents a single plugin with metadata, state, and capabilities.
 */
class Plugin
{
    /**
     * Required manifest fields.
     */
    private const REQUIRED_FIELDS = ['name', 'slug', 'version'];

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
        'minimum_cms_version' => '1.0.0',
        'activation_hook' => 'activate',
        'deactivation_hook' => 'deactivate',
        'uninstall_hook' => 'uninstall',
        'admin_menu' => [],
        'capabilities' => ['admin'],
    ];

    protected string $slug;
    protected string $path;
    protected array $manifest;
    protected bool $activated;
    protected ?string $error = null;

    /**
     * Create a new Plugin instance.
     *
     * @param string $slug Plugin slug (unique identifier).
     * @param string $path Absolute filesystem path to the plugin directory.
     * @param array<string, mixed> $manifest Parsed plugin.json data.
     * @param bool $activated Whether the plugin is currently activated.
     */
    public function __construct(string $slug, string $path, array $manifest, bool $activated = false)
    {
        $this->slug = $slug;
        $this->path = rtrim($path, DIRECTORY_SEPARATOR);
        $this->manifest = array_replace(self::DEFAULT_MANIFEST, $manifest);
        $this->activated = $activated;
    }

    /**
     * Factory: create a plugin from a directory path.
     * Returns null if the plugin is invalid.
     *
     * @param string $path Absolute path to the plugin directory.
     * @param bool $activated Activation state from settings.
     * @return self|null
     */
    public static function fromDirectory(string $path, bool $activated = false): ?self
    {
        $manifestFile = $path . DIRECTORY_SEPARATOR . 'plugin.json';

        if (!is_file($manifestFile)) {
            return null;
        }

        $manifest = json_decode(file_get_contents($manifestFile), true);

        if (!is_array($manifest)) {
            return null;
        }

        // Validate required fields
        foreach (self::REQUIRED_FIELDS as $field) {
            if (empty($manifest[$field])) {
                return null;
            }
        }

        return new self($manifest['slug'], $path, $manifest, $activated);
    }

    /**
     * Get the plugin slug (unique identifier).
     */
    public function slug(): string
    {
        return $this->slug;
    }

    /**
     * Get the plugin display name.
     */
    public function name(): string
    {
        return $this->manifest['name'] ?? $this->slug;
    }

    /**
     * Get the plugin version string.
     */
    public function version(): string
    {
        return $this->manifest['version'] ?? '1.0.0';
    }

    /**
     * Get the plugin version as a numeric code for comparison.
     * Format: MAJOR * 10000 + MINOR * 100 + PATCH
     */
    public function versionCode(): int
    {
        $parts = array_map('intval', explode('.', $this->version()));
        return ($parts[0] ?? 0) * 10000 + ($parts[1] ?? 0) * 100 + ($parts[2] ?? 0);
    }

    /**
     * Get the plugin description.
     */
    public function description(): string
    {
        return $this->manifest['description'] ?? '';
    }

    /**
     * Get the plugin author.
     */
    public function author(): string
    {
        return $this->manifest['author'] ?? '';
    }

    /**
     * Get the plugin website URL.
     */
    public function website(): string
    {
        return $this->manifest['website'] ?? '';
    }

    /**
     * Get the minimum required CMS version.
     */
    public function minimumCmsVersion(): string
    {
        return $this->manifest['minimum_cms_version'] ?? '1.0.0';
    }

    /**
     * Get the absolute filesystem path.
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * Get the URL path to the plugin directory.
     */
    public function url(): string
    {
        $base = defined('BASE_PATH') ? BASE_PATH : '';
        $basePath = str_replace('\\', '/', $base);
        $pluginPath = str_replace('\\', '/', $this->path);

        $relative = str_replace($basePath, '', $pluginPath);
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
     * Check if the plugin is activated.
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
     * Check if the plugin is compatible with the current CMS version.
     */
    public function isCompatible(): bool
    {
        if (defined('GESTALT_VERSION_CODE')) {
            $minVersion = $this->minimumCmsVersion();
            $parts = array_map('intval', explode('.', $minVersion));
            $minCode = ($parts[0] ?? 0) * 10000 + ($parts[1] ?? 0) * 100 + ($parts[2] ?? 0);
            return GESTALT_VERSION_CODE >= $minCode;
        }
        return true;
    }

    /**
     * Get the admin menu items defined by the plugin.
     *
     * @return array<int, array<string, string>>
     */
    public function adminMenu(): array
    {
        return $this->manifest['admin_menu'] ?? [];
    }

    /**
     * Get the plugin capabilities.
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
     * Returns a namespaced hook name to prevent collisions between plugins.
     * Format: {slug}_{hook} (e.g. "hello_world_activate").
     */
    public function activationHook(): string
    {
        $hook = $this->manifest['activation_hook'] ?? 'activate';
        return "{$this->slug}_{$hook}";
    }

    /**
     * Get the deactivation hook function name.
     *
     * Returns a namespaced hook name to prevent collisions between plugins.
     * Format: {slug}_{hook} (e.g. "hello_world_deactivate").
     */
    public function deactivationHook(): string
    {
        $hook = $this->manifest['deactivation_hook'] ?? 'deactivate';
        return "{$this->slug}_{$hook}";
    }

    /**
     * Get the uninstall hook function name.
     *
     * Returns a namespaced hook name to prevent collisions between plugins.
     * Format: {slug}_{hook} (e.g. "hello_world_uninstall").
     */
    public function uninstallHook(): string
    {
        $hook = $this->manifest['uninstall_hook'] ?? 'uninstall';
        return "{$this->slug}_{$hook}";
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
            'compatible' => $this->isCompatible(),
            'minimum_cms_version' => $this->minimumCmsVersion(),
            'admin_menu' => $this->adminMenu(),
            'capabilities' => $this->capabilities(),
            'url' => $this->url(),
        ];
    }
}
