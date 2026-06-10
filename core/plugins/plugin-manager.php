<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Plugin Manager
 *
 * Singleton manager for discovering, loading, activating, and controlling plugins.
 * Maintains activation state in a JSON settings file.
 */
class PluginManager
{
    /**
     * Singleton instance.
     *
     * @var self|null
     */
    private static ?self $instance = null;

    /**
     * Discovered plugins indexed by slug.
     *
     * @var array<string, plugin>
     */
    private array $plugins = [];

    /**
     * Plugins directory path.
     *
     * @var string
     */
    private string $pluginsDir;

    /**
     * Settings file path.
     *
     * @var string
     */
    private string $settingsFile;

    /**
     * Whether plugins have been loaded (bootstrapped).
     *
     * @var bool
     */
    private bool $loaded = false;

    /**
     * Private constructor - use instance() to access.
     */
    private function __construct()
    {
        $this->pluginsDir = defined('BASE_PATH')
            ? BASE_PATH . DIRECTORY_SEPARATOR . 'plugins'
            : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'plugins';

        $this->settingsFile = $this->pluginsDir . DIRECTORY_SEPARATOR . '.settings.json';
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
     * Discover all plugins in the plugins directory.
     * Scans subdirectories for valid plugin.json manifests.
     *
     * @return array<string, Plugin>
     */
    public function discover(): array
    {
        $this->plugins = [];

        if (!is_dir($this->pluginsDir)) {
            // Create plugins directory if it doesn't exist
            @mkdir($this->pluginsDir, 0755, true);
            return $this->plugins;
        }

        $settings = $this->getSettings();
        $seenSlugs = [];

        foreach (scandir($this->pluginsDir) as $entry) {
            if ($entry[0] === '.' || $entry[0] === '/') {
                continue;
            }

            $pluginPath = $this->pluginsDir . DIRECTORY_SEPARATOR . $entry;

            if (!is_dir($pluginPath)) {
                continue;
            }

            $manifestFile = $pluginPath . DIRECTORY_SEPARATOR . 'plugin.json';
            if (!is_file($manifestFile)) {
                continue;
            }

            // Parse manifest
            $manifestContent = file_get_contents($manifestFile);
            $manifest = json_decode($manifestContent, true);

            if (!is_array($manifest) || empty($manifest['slug'])) {
                continue;
            }

            $slug = $manifest['slug'];

            // Check for duplicate slugs
            if (isset($seenSlugs[$slug])) {
                Log::warning("Duplicate plugin slug detected: '$slug' in {$pluginPath} (already seen in {$seenSlugs[$slug]})");
                continue;
            }
            $seenSlugs[$slug] = $pluginPath;

            $activated = !empty($settings[$slug]['activated']);

            $plugin = new Plugin($slug, $pluginPath, $manifest, $activated);
            $this->plugins[$slug] = $plugin;
        }

        return $this->plugins;
    }

    /**
     * Get all discovered plugins.
     *
     * @return array<string, Plugin>
     */
    public function getAll(): array
    {
        if (empty($this->plugins)) {
            $this->discover();
        }
        return $this->plugins;
    }

    /**
     * Get a single plugin by slug.
     *
     * @param string $slug Plugin slug.
     * @return Plugin|null
     */
    public function get(string $slug): ?Plugin
    {
        $plugins = $this->getAll();
        return $plugins[$slug] ?? null;
    }

    /**
     * Get only activated plugins.
     *
     * @return array<string, Plugin>
     */
    public function getActivated(): array
    {
        return array_filter($this->getAll(), fn($p) => $p->isActivated());
    }

    /**
     * Get only inactive plugins.
     *
     * @return array<string, Plugin>
     */
    public function getInactive(): array
    {
        return array_filter($this->getAll(), fn($p) => !$p->isActivated());
    }

    /**
     * Activate a plugin.
     *
     * @param string $slug Plugin slug.
     * @return array{success: bool, message: string}
     */
    public function activate(string $slug): array
    {
        $plugin = $this->get($slug);

        if (!$plugin) {
            return ['success' => false, 'message' => 'Plugin not found.'];
        }

        if (!$plugin->isCompatible()) {
            return [
                'success' => false,
                'message' => 'Plugin is not compatible with this CMS version. Requires ' . $plugin->minimumCmsVersion() . '.',
            ];
        }

        if ($plugin->isActivated()) {
            return ['success' => false, 'message' => 'Plugin is already activated.'];
        }

        // Load the plugin bootstrap file
        $bootstrapFile = $plugin->path() . DIRECTORY_SEPARATOR . 'index.php';
        if (is_file($bootstrapFile)) {
            try {
                require_once $bootstrapFile;
            } catch (\Exception $e) {
                return ['success' => false, 'message' => 'Error loading plugin: ' . $e->getMessage()];
            }
        }

        // Call activation hook if defined
        $hook = $plugin->activationHook();
        $bootstrapFile = $plugin->path() . DIRECTORY_SEPARATOR . 'index.php';
        if (is_file($bootstrapFile) && function_exists($hook)) {
            try {
                $hook();
            } catch (\Exception $e) {
                return ['success' => false, 'message' => 'Activation hook failed: ' . $e->getMessage()];
            }
        }

        // Mark as activated
        $plugin->setActivated(true);

        // Save settings
        $settings = $this->getSettings();
        $settings[$slug]['activated'] = true;
        $settings[$slug]['activated_at'] = date('c');
        $this->saveSettings($settings);

        // Dispatch event
        Events::dispatch('plugin.activated', $plugin);

        return ['success' => true, 'message' => 'Plugin activated successfully.'];
    }

    /**
     * Deactivate a plugin.
     *
     * @param string $slug Plugin slug.
     * @return array{success: bool, message: string}
     */
    public function deactivate(string $slug): array
    {
        $plugin = $this->get($slug);

        if (!$plugin) {
            return ['success' => false, 'message' => 'Plugin not found.'];
        }

        if (!$plugin->isActivated()) {
            return ['success' => false, 'message' => 'Plugin is not activated.'];
        }

        // Call deactivation hook if defined
        $hook = $plugin->deactivationHook();
        $bootstrapFile = $plugin->path() . DIRECTORY_SEPARATOR . 'index.php';
        if (is_file($bootstrapFile) && function_exists($hook)) {
            try {
                $hook();
            } catch (\Exception $e) {
                // Log but don't fail deactivation
                Log::warning('Deactivation hook failed for ' . $slug, ['error' => $e->getMessage()]);
            }
        }

        // Mark as deactivated
        $plugin->setActivated(false);

        // Save settings
        $settings = $this->getSettings();
        $settings[$slug]['activated'] = false;
        $this->saveSettings($settings);

        // Dispatch event
        Events::dispatch('plugin.deactivated', $plugin);

        return ['success' => true, 'message' => 'Plugin deactivated successfully.'];
    }

    /**
     * Uninstall a plugin (deactivate and remove settings).
     * Does NOT delete the plugin files - only removes configuration.
     *
     * @param string $slug Plugin slug.
     * @return array{success: bool, message: string}
     */
    public function uninstall(string $slug): array
    {
        $plugin = $this->get($slug);

        if (!$plugin) {
            return ['success' => false, 'message' => 'Plugin not found.'];
        }

        // Deactivate first if active
        if ($plugin->isActivated()) {
            $this->deactivate($slug);
        }

        // Call uninstall hook if defined
        $hook = $plugin->uninstallHook();
        $bootstrapFile = $plugin->path() . DIRECTORY_SEPARATOR . 'index.php';
        if (is_file($bootstrapFile) && function_exists($hook)) {
            try {
                $hook();
            } catch (\Exception $e) {
                Log::warning('Uninstall hook failed for ' . $slug, ['error' => $e->getMessage()]);
            }
        }

        // Remove settings
        $settings = $this->getSettings();
        unset($settings[$slug]);
        $this->saveSettings($settings);

        // Remove from cache
        unset($this->plugins[$slug]);

        // Dispatch event
        Events::dispatch('plugin.uninstalled', $plugin);

        return ['success' => true, 'message' => 'Plugin uninstalled successfully.'];
    }

    /**
     * Load all activated plugins.
     * Called during CMS bootstrap to initialize active plugins.
     */
    public function loadActivated(): void
    {
        if ($this->loaded) {
            return;
        }

        $activated = $this->getActivated();

        foreach ($activated as $plugin) {
            if (!$plugin->isCompatible()) {
                Log::warning('Plugin ' . $plugin->slug() . ' is not compatible with gestalt version ' . GESTALT_VERSION);
                continue;
            }

            $bootstrapFile = $plugin->path() . DIRECTORY_SEPARATOR . 'index.php';
            if (is_file($bootstrapFile)) {
                try {
                    require_once $bootstrapFile;
                } catch (\Exception $e) {
                    Log::error('Failed to load plugin ' . $plugin->slug(), ['error' => $e->getMessage()]);
                }
            }
        }

        $this->loaded = true;

        // Dispatch CMS events for plugins
        Events::dispatch('cms.plugins_loaded');
    }

    /**
     * Update plugin settings.
     *
     * @param string $slug Plugin slug.
     * @param array<string, mixed> $settings Key-value settings to merge.
     * @return array{success: bool, message: string}
     */
    public function updateSettings(string $slug, array $settings): array
    {
        $plugin = $this->get($slug);

        if (!$plugin) {
            return ['success' => false, 'message' => 'Plugin not found.'];
        }

        $allSettings = $this->getSettings();

        if (!isset($allSettings[$slug])) {
            $allSettings[$slug] = ['activated' => false];
        }

        if (!isset($allSettings[$slug]['settings'])) {
            $allSettings[$slug]['settings'] = [];
        }

        $allSettings[$slug]['settings'] = array_merge($allSettings[$slug]['settings'], $settings);
        $this->saveSettings($allSettings);

        return ['success' => true, 'message' => 'Settings updated.'];
    }

    /**
     * Get plugin settings.
     *
     * @param string $slug Plugin slug.
     * @return array<string, mixed>
     */
    public function getSettingsForPlugin(string $slug): array
    {
        $allSettings = $this->getSettings();
        return $allSettings[$slug]['settings'] ?? [];
    }

    /**
     * Load activation settings from JSON file.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getSettings(): array
    {
        if (!is_file($this->settingsFile)) {
            return [];
        }

        $content = file_get_contents($this->settingsFile);
        $settings = json_decode($content, true);

        return is_array($settings) ? $settings : [];
    }

    /**
     * Save activation settings to JSON file using atomic write.
     *
     * Writes to a temporary file first, then atomically renames it
     * to the target path. This prevents corruption on crash during write.
     *
     * @param array<string, array<string, mixed>> $settings
     */
    private function saveSettings(array $settings): void
    {
        // Ensure directory exists
        if (!is_dir($this->pluginsDir)) {
            @mkdir($this->pluginsDir, 0755, true);
        }

        $content = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($content === false) {
            Log::error('Failed to encode plugin settings as JSON.');
            return;
        }

        // Atomic write: temp file + rename
        $tempFile = $this->settingsFile . '.tmp.' . uniqid();

        if (file_put_contents($tempFile, $content) === false) {
            Log::error('Failed to write plugin settings to temporary file.');
            return;
        }

        // Atomic rename (same filesystem guaranteed)
        if (!rename($tempFile, $this->settingsFile)) {
            @unlink($tempFile);
            Log::error('Failed to atomically move plugin settings file.');
            return;
        }
    }

    /**
     * Check if a plugin is compatible with the current CMS version.
     */
    public function isCompatible(plugin $plugin): bool
    {
        return $plugin->isCompatible();
    }

    /**
     * Reset the loaded state (for testing).
     */
    public function reset(): void
    {
        $this->loaded = false;
        $this->plugins = [];
    }
}
