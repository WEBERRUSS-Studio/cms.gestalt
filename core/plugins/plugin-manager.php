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
     * Plugins that ship with this CMS release and are therefore trusted
     * by default. Extend per site with `plugins.verified` in site/config.php.
     *
     * @var list<string>
     */
    private const BUNDLED_VERIFIED = ['hello-world'];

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
     * User state file path (per-user plugin activation).
     *
     * @var string
     */
    private string $userStateFile;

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
        
        $base = defined('BASE_PATH') ? BASE_PATH : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..';
        $this->userStateFile = $base . DIRECTORY_SEPARATOR . '.data' . DIRECTORY_SEPARATOR . 'plugin-user-state.json';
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
            // Verified is assigned by the server, never by the plugin: the
            // manifest's own "verified" key is ignored (audit SEC-3) and only
            // reported, so a tampered or naive ZIP cannot mark itself trusted.
            if (array_key_exists('verified', $manifest)) {
                Log::info('Plugin manifest declares "verified" — ignored, verification is server-side only', [
                    'slug' => $slug,
                    'declared' => $manifest['verified'],
                ]);
            }
            $verified = $this->isAllowlisted($slug);

            $plugin = new Plugin($slug, $pluginPath, $manifest, $activated, $verified);
            $this->plugins[$slug] = $plugin;

            if ($activated) {
                $this->warnOnContentDrift($plugin, $settings[$slug] ?? []);
            }
        }

        return $this->plugins;
    }

    /**
     * Server-side allowlist of trusted plugins.
     *
     * Defaults to the plugins that ship with this CMS release; a site can
     * extend or replace it in site/config.php (`plugins.verified`). There is
     * deliberately no path from a plugin's own plugin.json to this list.
     *
     * @return list<string>
     */
    public function verifiedSlugs(): array
    {
        $configured = config('plugins.verified', self::BUNDLED_VERIFIED);

        return array_values(array_filter(
            is_array($configured) ? $configured : [],
            static fn($slug): bool => is_string($slug) && $slug !== ''
        ));
    }

    /**
     * Is this slug on the server-side allowlist?
     */
    public function isAllowlisted(string $slug): bool
    {
        return in_array($slug, $this->verifiedSlugs(), true);
    }

    /**
     * Did the plugin's files change since the hash stored in $stored?
     *
     * Cheap fingerprint first (discovery runs on every request): the full
     * content hash is only computed when the fingerprint moved, so the normal
     * case costs a handful of stat() calls. False when nothing is stored yet
     * (plugin activated before this baseline existed).
     *
     * @param array<string, mixed> $stored Settings entry for this slug.
     */
    public function hasContentDrifted(Plugin $plugin, array $stored): bool
    {
        $storedHash = isset($stored['content_hash']) && is_string($stored['content_hash'])
            ? $stored['content_hash']
            : null;

        if ($storedHash === null) {
            return false;
        }

        $storedFingerprint = isset($stored['content_fingerprint']) && is_string($stored['content_fingerprint'])
            ? $stored['content_fingerprint']
            : null;

        if ($storedFingerprint !== null && $storedFingerprint === $plugin->contentFingerprint()) {
            return false;
        }

        // Fingerprint moved: could be a touch/restore, so confirm by content.
        return $plugin->contentHash() !== $storedHash;
    }

    /**
     * Log when an activated plugin's files changed since activation.
     *
     * @param array<string, mixed> $stored Settings entry for this slug.
     */
    private function warnOnContentDrift(Plugin $plugin, array $stored): void
    {
        if (!$this->hasContentDrifted($plugin, $stored)) {
            return;
        }

        Log::warning('Plugin files changed since activation', [
            'slug' => $plugin->slug(),
            'path' => $plugin->path(),
            'expected_hash' => $stored['content_hash'],
            'actual_hash' => $plugin->contentHash(),
        ]);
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
     * Get all unverified plugins (potential security risk).
     *
     * @return array<string, Plugin>
     */
    public function getUnverified(): array
    {
        return array_filter($this->getAll(), fn($p) => !$p->isVerified());
    }

    /**
     * Check if there are any unverified plugins installed.
     *
     * @return bool True if there are unverified plugins.
     */
    public function hasUnverifiedPlugins(): bool
    {
        return !empty($this->getUnverified());
    }

    /**
     * True while the manager loads a plugin bootstrap in order to call a
     * lifecycle hook (activate / deactivate / uninstall).
     *
     * A bootstrap is a plain PHP file: whatever it runs at top level runs in
     * the request that is switching the plugin on or off. A whole-site gate
     * answers 401 and exits - loaded this way it hijacks its own activation:
     * the panel request dies inside the plugin and the new activation state is
     * never written, so the gate can never be armed again once a password
     * exists. Plugins with request-time behaviour must consult this flag and
     * stay inert during a lifecycle load.
     *
     * @see self::callLifecycleHook()
     */
    private static bool $lifecycleBootstrap = false;

    /**
     * Is the current moment a lifecycle load of a plugin bootstrap?
     */
    public static function inLifecycleBootstrap(): bool
    {
        return self::$lifecycleBootstrap;
    }

    /**
     * Load a plugin bootstrap and call one lifecycle hook, with the lifecycle
     * guard set around both.
     *
     * The bootstrap is loaded here on purpose. API endpoints never run
     * loadActivated(), so without this require the hook function does not exist
     * and the hook is silently skipped - a deactivation then leaves no trace in
     * the log (measured 2026-10-03 on weberruss.studio: switching the password
     * gate off produced no plugin log entry at all).
     *
     * @param Plugin $plugin
     * @param string $hook       Function name to call after the load.
     * @param string $failureLog Log message prefix for a throwing hook.
     * @return bool Whether the hook was called.
     */
    private function callLifecycleHook(Plugin $plugin, string $hook, string $failureLog): bool
    {
        $bootstrapFile = $plugin->path() . DIRECTORY_SEPARATOR . 'index.php';

        if (!is_file($bootstrapFile)) {
            return false;
        }

        self::$lifecycleBootstrap = true;

        try {
            require_once $bootstrapFile;

            if (!function_exists($hook)) {
                return false;
            }

            $hook();

            return true;
        } catch (\Exception $e) {
            Log::warning($failureLog . ' ' . $plugin->slug(), ['error' => $e->getMessage()]);
            return false;
        } finally {
            self::$lifecycleBootstrap = false;
        }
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

        // Check dependencies before activating
        $activePlugins = $this->getActivated();
        $unmetDependencies = $plugin->checkDependencies($activePlugins);
        if (!empty($unmetDependencies)) {
            $messages = implode(' ', $unmetDependencies);
            return [
                'success' => false,
                'message' => 'Unmet dependencies: ' . $messages,
                'unmet_dependencies' => $unmetDependencies,
            ];
        }

        // Check conflicts before activating
        $conflicts = $plugin->checkConflicts($activePlugins);
        if (!empty($conflicts)) {
            $messages = implode(' ', $conflicts);
            return [
                'success' => false,
                'message' => 'Plugin conflicts: ' . $messages,
                'conflicts' => $conflicts,
            ];
        }

        // Load the plugin bootstrap to make hook functions available, then call
        // the activation hook - both inside the lifecycle guard, so a bootstrap
        // with request-time behaviour knows it is not serving a page.
        //
        // The activation hook runs BEFORE marking as activated: if it fails, no
        // activation state is persisted and the plugin stays inactive next request.
        $bootstrapFile = $plugin->path() . DIRECTORY_SEPARATOR . 'index.php';
        $hook = $plugin->activationHook();

        if (is_file($bootstrapFile)) {
            $failure = null;
            self::$lifecycleBootstrap = true;

            try {
                try {
                    require_once $bootstrapFile;
                } catch (\Exception $e) {
                    $failure = ['success' => false, 'message' => 'Error loading plugin: ' . $e->getMessage()];
                }

                if ($failure === null && function_exists($hook)) {
                    try {
                        $hook();
                    } catch (\Exception $e) {
                        Log::error('Activation hook failed for ' . $slug, ['error' => $e->getMessage()]);
                        $failure = ['success' => false, 'message' => 'Activation hook failed: ' . $e->getMessage()];
                    }
                }
            } finally {
                self::$lifecycleBootstrap = false;
            }

            if ($failure !== null) {
                return $failure;
            }
        }

        // Register plugin hooks from manifest
        $this->registerPluginHooks($plugin);

        // Only mark as activated after the hook succeeded
        $plugin->setActivated(true);

        // Save settings atomically
        $settings = $this->getSettings();
        $settings[$slug]['activated'] = true;
        $settings[$slug]['activated_at'] = date('c');
        // Baseline for the drift warning in discover(): an unattended change
        // to an activated plugin becomes visible in the log (audit SEC-3).
        $settings[$slug]['content_hash'] = $plugin->contentHash();
        $settings[$slug]['content_fingerprint'] = $plugin->contentFingerprint();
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

        // Check if other active plugins depend on this one
        $dependentPlugins = $this->getDependentPlugins($slug);
        if (!empty($dependentPlugins)) {
            // Automatically deactivate dependent plugins
            $deactivated = [];
            foreach ($dependentPlugins as $depSlug) {
                $result = $this->deactivate($depSlug);
                if ($result['success']) {
                    $deactivated[] = $depSlug;
                }
            }

            if (!empty($deactivated)) {
                // Continue with deactivation but include info about cascading deactivation
                Log::warning('Cascading deactivation', [
                    'plugin' => $slug,
                    'deactivated' => $deactivated,
                ]);
            }
        }

        // Call deactivation hook if defined (bootstrap loaded under the lifecycle
        // guard - see callLifecycleHook()).
        $this->callLifecycleHook($plugin, $plugin->deactivationHook(), 'Deactivation hook failed for');

        // Unregister plugin hooks
        $this->unregisterPluginHooks($plugin);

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

        // Call uninstall hook if defined (bootstrap loaded under the lifecycle
        // guard - see callLifecycleHook()).
        $this->callLifecycleHook($plugin, $plugin->uninstallHook(), 'Uninstall hook failed for');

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
     * Manifest hook listeners already registered in this process, keyed
     * "slug|event", so one event never carries the same plugin's listener twice -
     * whether it is reached through dispatchEvent() twice or through activate()
     * (which registers every manifest hook eagerly) plus an event.
     *
     * @var array<string, true>
     */
    private static array $manifestHooksLoaded = [];

    /**
     * Manifest hook files already read in this process: real path => what the file
     * returned. The value of a hook file IS its return value, so a file named by
     * several events is read once and its callback is reused.
     *
     * C34, measured on the unpatched loader (core 18db008): with one file mapped to
     * two events it ran twice per request; a hook loaded by activate() was
     * registered twice, so that plugin's filter ran twice per request; and a hook
     * file that declares a function died with `Cannot redeclare` - a compile-time
     * fatal that the loader's catch (\Throwable) cannot catch, so the request ended
     * with exit 255 and no log line. require_once on its own is the wrong fix: it
     * answers bool(true) for a file it already included, so the second event would
     * silently get no listener (measured).
     *
     * @var array<string, mixed>
     */
    private static array $manifestHookFiles = [];

    /**
     * Dispatch an event to activated plugins and return the listener results.
     *
     * The API endpoints are served directly by nginx/Apache, so unlike the
     * frontend they never run loadActivated(). This is the lazy entry point
     * they use: for the requested event it requires the manifest hook files of
     * every activated plugin (the bootstrap `index.php` stays unloaded — the
     * plugin author decided via plugin.json which files belong to which event)
     * and then dispatches through the normal Events dispatcher.
     *
     * Costs are bounded to the event actually requested: one settings read plus
     * the hook files that declare a listener for it.
     *
     * @param string $event   Event name, e.g. HookNames::FILE_AFTER_UPLOAD.
     * @param mixed  $data    Payload passed to the listeners.
     * @return array<int, mixed> Listener results (same shape as Events::dispatch).
     */
    public function dispatchEvent(string $event, mixed $data = null): array
    {
        $this->loadManifestHooksForEvent($event);

        return Events::dispatch($event, $data);
    }

    /**
     * Apply filter listeners for a value, loading manifest hooks on demand.
     *
     * A throwing listener is logged and skipped: one broken plugin must not
     * take down the rendered output of the whole site.
     *
     * @param string $event Event name (a filter event, e.g. HookNames::CONTENT_MARKDOWN).
     * @param mixed  $value Value to be filtered.
     * @param mixed  $data  Optional context passed to the listeners.
     * @return mixed The filtered value, or $value when no listener modified it.
     */
    public function filterEvent(string $event, mixed $value, mixed $data = null): mixed
    {
        $this->loadManifestHooksForEvent($event);

        if (Events::getListeners($event) === []) {
            return $value;
        }

        try {
            // Chain, not first-non-null: several plugins may rewrite the
            // same value (meta here, assets there) — skipping the rest of
            // the chain after the first rewrite silently starves them.
            return Events::filterChain($event, $value, $data);
        } catch (\Throwable $e) {
            Log::error('Plugin filter failed, keeping unfiltered value', [
                'event' => $event,
                'error' => $e->getMessage(),
            ]);

            return $value;
        }
    }

    /**
     * Require the manifest hook files of activated plugins that listen to an
     * event, once per process.
     *
     * @param string $event Event name.
     * @return void
     */
    private function loadManifestHooksForEvent(string $event): void
    {
        $settings = $this->getSettings();

        foreach ($this->getAll() as $slug => $plugin) {
            if (empty($settings[$slug]['activated'])) {
                continue;
            }

            $hookFile = $plugin->hooks()[$event] ?? null;
            if (!is_string($hookFile) || $hookFile === '') {
                continue;
            }

            $this->requireHookFile($plugin, $event, $hookFile);
        }
    }

    /**
     * Load a single hook file and register its callback with the event system.
     *
     * Idempotent per (plugin, event), and the file itself is read at most once per
     * process - see self::$manifestHookFiles for the measurement that made this
     * necessary. Both entry points (the lazy event path and activate()) go through
     * here, so neither can load a hook file behind the other's back.
     *
     * @param Plugin $plugin   Plugin owning the hook file.
     * @param string $event    Event name from the manifest.
     * @param string $hookFile Path relative to the plugin directory.
     * @return void
     */
    private function requireHookFile(Plugin $plugin, string $event, string $hookFile): void
    {
        $key = $plugin->slug() . '|' . $event;
        if (isset(self::$manifestHooksLoaded[$key])) {
            return;
        }
        self::$manifestHooksLoaded[$key] = true;

        $fullPath = $plugin->path() . DIRECTORY_SEPARATOR . $hookFile;

        if (!is_file($fullPath)) {
            Log::warning('Plugin hook file not found', [
                'plugin' => $plugin->slug(),
                'event' => $event,
                'file' => $fullPath,
            ]);
            return;
        }

        try {
            $callback = self::loadHookFile($fullPath);
        } catch (\Throwable $e) {
            Log::error('Failed to load plugin hook', [
                'plugin' => $plugin->slug(),
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
            return;
        }

        if (!is_callable($callback)) {
            Log::warning('Plugin hook does not return a callable', [
                'plugin' => $plugin->slug(),
                'event' => $event,
                'file' => $fullPath,
            ]);
            return;
        }

        Events::on($event, $callback);
        $plugin->registerHookListener($event, $callback, $hookFile);
    }

    /**
     * Read a manifest hook file at most once per process and keep what it returned.
     *
     * require_once answers bool(true) for a file that was already included, so the
     * return value of the first read is cached and reused (C34).
     *
     * @param string $fullPath Absolute path of the hook file.
     * @return mixed The value the file returned on its first read.
     */
    private static function loadHookFile(string $fullPath): mixed
    {
        $fileKey = realpath($fullPath) ?: $fullPath;

        if (array_key_exists($fileKey, self::$manifestHookFiles)) {
            return self::$manifestHookFiles[$fileKey];
        }

        $callback = require_once $fullPath;
        self::$manifestHookFiles[$fileKey] = $callback;

        return $callback;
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

        // C39: the read below yields false for an unreadable file, and
        // decoding a bool throws under strict types - one SELinux-labelled
        // settings file moved into the served tree took down every page and
        // every endpoint. Read "cannot read" as "nothing activated", the same
        // shape as the userStateFile read in getUserState().
        $content = @file_get_contents($this->settingsFile);
        if ($content === false) {
            Log::error('Failed to read plugin settings file - treating every plugin as not activated: ' . $this->settingsFile);
            return [];
        }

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

        // Atomic write: temp file + rename. tempnam() in the target's own
        // directory keeps the rename on one filesystem and the name
        // unpredictable (C19).
        $tempFile = tempnam($this->pluginsDir, '.settings.');
        if ($tempFile === false) {
            Log::error('Failed to create temporary settings file.');
            return;
        }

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
     * Get list of active plugins that depend on the given plugin slug.
     *
     * @param string $slug The plugin slug to check dependencies for.
     * @return array<int, string> List of slugs of active plugins depending on $slug.
     */
    protected function getDependentPlugins(string $slug): array
    {
        $dependents = [];
        $activePlugins = $this->getActivated();

        foreach ($activePlugins as $activePlugin) {
            if ($activePlugin->slug() === $slug) {
                continue;
            }

            $dependencies = $activePlugin->getDependencies();
            if (isset($dependencies[$slug])) {
                $dependents[] = $activePlugin->slug();
            }
        }

        return $dependents;
    }

    /**
     * Register plugin hooks from manifest.
     *
     * Called by activate(): every hook file the manifest names is loaded and its
     * callback registered. The shared loader keeps this idempotent against the
     * lazy event path, which may reach the same file later in the same request.
     *
     * @param Plugin $plugin The plugin to register hooks for.
     * @return void
     */
    private function registerPluginHooks(Plugin $plugin): void
    {
        foreach ($plugin->hooks() as $event => $hookFile) {
            if (is_string($hookFile) && $hookFile !== '') {
                $this->requireHookFile($plugin, (string) $event, $hookFile);
            }
        }
    }

    /**
     * Unregister plugin hooks.
     *
     * Detaches every listener requireHookFile() registered for this plugin from
     * the dispatcher, and releases the loader's (plugin, event) guard. Only the
     * Plugin's own registry used to be cleared, so the listener stayed in the
     * process-global Events::$listeners and a deactivated plugin kept serving
     * every hook of the current request - and the guard then blocked the new
     * registration, so a deactivate + activate round-trip in one request ran the
     * OLD callback (C46, see PluginHookUnregisterTest).
     *
     * A plugin that registers listeners itself in its bootstrap is still its own
     * business: only what the manager registered is detached here.
     *
     * @param Plugin $plugin The plugin to unregister hooks for.
     * @return void
     */
    private function unregisterPluginHooks(Plugin $plugin): void
    {
        foreach ($plugin->getAllHookListeners() as $event => $listeners) {
            foreach ($listeners as $listener) {
                Events::removeListener($event, $listener);
            }
            unset(self::$manifestHooksLoaded[$plugin->slug() . '|' . $event]);
        }

        $plugin->clearHookListeners();
    }

    /**
     * Reset the loaded state (for testing).
     */
    /**
     * Check if a plugin is active for a specific user.
     *
     * If the plugin does not support multi-user mode, falls back to global activation state.
     *
     * @param string $slug Plugin slug.
     * @param int|null $userId User ID (falls back to session user or global state).
     * @return bool True if the plugin is active for the given user.
     */
    public function isPluginActiveForUser(string $slug, ?int $userId = null): bool
    {
        $plugin = $this->get($slug);

        if (!$plugin) {
            return false;
        }

        // If plugin doesn't support multi-user, use global activation state
        if (!$plugin->isMultiUser()) {
            return $plugin->isActivated();
        }

        // Check user-specific state
        $userState = $this->loadUserState();

        if (!isset($userState[$slug])) {
            // No per-user config yet, fall back to global activation
            return $plugin->isActivated();
        }

        $pluginState = $userState[$slug];

        // If a specific user ID is provided, check their state
        if ($userId !== null) {
            $userKey = (string) $userId;
            if (array_key_exists($userKey, $pluginState)) {
                return (bool) $pluginState[$userKey];
            }
        }

        // Fall back to the default state for this plugin
        return (bool) ($pluginState['default'] ?? $plugin->isActivated());
    }

    /**
     * Set the activation state for a plugin and a specific user.
     *
     * @param string $slug Plugin slug.
     * @param int $userId User ID.
     * @param bool $active Whether the plugin should be active for this user.
     * @return array{success: bool, message: string}
     */
    public function setPluginUserState(string $slug, int $userId, bool $active): array
    {
        $plugin = $this->get($slug);

        if (!$plugin) {
            return ['success' => false, 'message' => 'Plugin not found.'];
        }

        if (!$plugin->isMultiUser()) {
            return ['success' => false, 'message' => 'This plugin does not support per-user activation.'];
        }

        $userState = $this->loadUserState();

        if (!isset($userState[$slug])) {
            $userState[$slug] = ['default' => $plugin->isActivated()];
        }

        $userKey = (string) $userId;
        $userState[$slug][$userKey] = $active;

        if ($this->saveUserState($userState)) {
            return ['success' => true, 'message' => 'Plugin user state updated successfully.'];
        }

        return ['success' => false, 'message' => 'Failed to save plugin user state.'];
    }

    /**
     * Get the per-user activation state for a plugin.
     *
     * @param string $slug Plugin slug.
     * @return array<string, mixed>|null User state data or null if not configured.
     */
    public function getPluginUserState(string $slug): ?array
    {
        $plugin = $this->get($slug);

        if (!$plugin) {
            return null;
        }

        $userState = $this->loadUserState();

        return $userState[$slug] ?? null;
    }

    /**
     * Load user state from the storage file.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function loadUserState(): array
    {
        if (!is_file($this->userStateFile)) {
            return [];
        }

        $content = file_get_contents($this->userStateFile);
        if ($content === false) {
            return [];
        }

        $data = json_decode($content, true);

        if (!is_array($data)) {
            return [];
        }

        return $data;
    }

    /**
     * Save user state to the storage file.
     *
     * @param array<string, mixed> $state User state data to persist.
     * @return bool True on success, false on failure.
     */
    protected function saveUserState(array $state): bool
    {
        // Ensure .data directory exists
        $dir = dirname($this->userStateFile);
        if (!is_dir($dir)) {
            if (@mkdir($dir, 0755, true) === false) {
                return false;
            }
        }

        $tempFile = $this->userStateFile . '.tmp';
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            return false;
        }

        if (file_put_contents($tempFile, $json) === false) {
            return false;
        }

        if (@rename($tempFile, $this->userStateFile) === false) {
            @unlink($tempFile);
            return false;
        }

        return true;
    }
}
