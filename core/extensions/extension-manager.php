<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Extension Manager
 *
 * Singleton manager for discovering, loading, activating, and controlling extensions.
 * Maintains activation state in a JSON settings file.
 */
class ExtensionManager
{
    /**
     * Singleton instance.
     *
     * @var self|null
     */
    private static ?self $instance = null;

    /**
     * Discovered extensions indexed by slug.
     *
     * @var array<string, Extension>
     */
    private array $extensions = [];

    /**
     * Extensions directory path.
     *
     * @var string
     */
    private string $extensionsDir;

    /**
     * Settings file path.
     *
     * @var string
     */
    private string $settingsFile;

    /**
     * User state file path (per-user extension activation).
     *
     * @var string
     */
    private string $userStateFile;

    /**
     * Whether extensions have been loaded (bootstrapped).
     *
     * @var bool
     */
    private bool $loaded = false;

    /**
     * Private constructor - use instance() to access.
     */
    private function __construct()
    {
        $this->extensionsDir = defined('BASE_PATH')
            ? BASE_PATH . DIRECTORY_SEPARATOR . 'extensions'
            : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'extensions';

        $this->settingsFile = $this->extensionsDir . DIRECTORY_SEPARATOR . '.settings.json';
        
        $base = defined('BASE_PATH') ? BASE_PATH : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..';
        $this->userStateFile = $base . DIRECTORY_SEPARATOR . '.data' . DIRECTORY_SEPARATOR . 'extension-user-state.json';
    }

    /**
     * The state store bound to the CURRENT file paths (QUALITY-08 split #2).
     * Built per call on purpose: tests inject settings paths by reflection on
     * an instance built without the constructor, and a cached store could
     * then carry stale paths — the file IO is cheap to bind, and staleness in
     * a state store is exactly what C39 was about.
     */
    private function stateStore(): \gestalt\ExtensionStateStore
    {
        return new \gestalt\ExtensionStateStore($this->settingsFile, $this->userStateFile, $this->extensionsDir);
    }

    /**
     * The hook wiring bound to the CURRENT extension set and state store
     * (QUALITY-08 split #5). Built per call, the same reasoning as
     * stateStore(): the extension set changes under install/uninstall and
     * activation state is a file read — a cached wiring could carry a stale
     * world.
     */
    private function hookWiring(): \gestalt\ExtensionHookWiring
    {
        return new \gestalt\ExtensionHookWiring($this->getAll(), $this->stateStore());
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
     * Discover all extensions in the extensions directory.
     * Scans subdirectories for valid extension.json manifests.
     *
     * @return array<string, Extension>
     */
    public function discover(): array
    {
        $this->extensions = [];

        if (!is_dir($this->extensionsDir)) {
            // Create extensions directory if it doesn't exist
            @mkdir($this->extensionsDir, 0755, true);
            return $this->extensions;
        }

        $settings = $this->getSettings();
        $seenSlugs = [];

        foreach (scandir($this->extensionsDir) as $entry) {
            if ($entry[0] === '.' || $entry[0] === '/') {
                continue;
            }

            $extensionPath = $this->extensionsDir . DIRECTORY_SEPARATOR . $entry;

            if (!is_dir($extensionPath)) {
                continue;
            }

            $manifestFile = $extensionPath . DIRECTORY_SEPARATOR . 'extension.json';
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
                Log::warning("Duplicate extension slug detected: '$slug' in {$extensionPath} (already seen in {$seenSlugs[$slug]})");
                continue;
            }
            $seenSlugs[$slug] = $extensionPath;

            $activated = !empty($settings[$slug]['activated']);
            // Verified is assigned by the server, never by the extension: the
            // manifest's own "verified" key is ignored (audit SEC-3) and only
            // reported, so a tampered or naive ZIP cannot mark itself trusted.
            if (array_key_exists('verified', $manifest)) {
                Log::info('Extension manifest declares "verified" — ignored, verification is server-side only', [
                    'slug' => $slug,
                    'declared' => $manifest['verified'],
                ]);
            }
            $verified = $this->isAllowlisted($slug);

            $extension = new Extension($slug, $extensionPath, $manifest, $activated, $verified);
            $this->extensions[$slug] = $extension;

            if ($activated) {
                $this->warnOnContentDrift($extension, $settings[$slug]);
            }
        }

        return $this->extensions;
    }

    /**
     * Server-side allowlist of trusted extensions.
     *
     * The list is one tracked config value (`extensions.verified` in
     * site/config.php; the release's bundled slugs are documented in
     * site/config.example.php). Core names no extension slug — not even as a
     * default (decision 0031 §2, the one-tracked-list pattern of decision
     * 0021). There is deliberately no path from a extension's own
     * extension.json to this list.
     *
     * @return list<string>
     */
    public function verifiedSlugs(): array
    {
        $configured = config('extensions.verified', []);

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
     * Did the extension's files change since the hash stored in $stored?
     *
     * Cheap fingerprint first (discovery runs on every request): the full
     * content hash is only computed when the fingerprint moved, so the normal
     * case costs a handful of stat() calls. False when nothing is stored yet
     * (extension activated before this baseline existed).
     *
     * @param array<string, mixed> $stored Settings entry for this slug.
     */
    public function hasContentDrifted(Extension $extension, array $stored): bool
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

        if ($storedFingerprint !== null && $storedFingerprint === $extension->contentFingerprint()) {
            return false;
        }

        // Fingerprint moved: could be a touch/restore, so confirm by content.
        return $extension->contentHash() !== $storedHash;
    }

    /**
     * Log when an activated extension's files changed since activation.
     *
     * @param array<string, mixed> $stored Settings entry for this slug.
     */
    private function warnOnContentDrift(Extension $extension, array $stored): void
    {
        if (!$this->hasContentDrifted($extension, $stored)) {
            return;
        }

        Log::warning('Extension files changed since activation', [
            'slug' => $extension->slug(),
            'path' => $extension->path(),
            'expected_hash' => $stored['content_hash'],
            'actual_hash' => $extension->contentHash(),
        ]);
    }

    /**
     * Get all discovered extensions.
     *
     * @return array<string, Extension>
     */
    public function getAll(): array
    {
        if (empty($this->extensions)) {
            $this->discover();
        }
        return $this->extensions;
    }

    /**
     * Get a single extension by slug.
     *
     * @param string $slug Extension slug.
     * @return Extension|null
     */
    public function get(string $slug): ?Extension
    {
        $extensions = $this->getAll();
        return $extensions[$slug] ?? null;
    }

    /**
     * Get only activated extensions.
     *
     * @return array<string, Extension>
     */
    public function getActivated(): array
    {
        return array_filter($this->getAll(), fn($p) => $p->isActivated());
    }

    /**
     * Get only inactive extensions.
     *
     * @return array<string, Extension>
     */
    public function getInactive(): array
    {
        return array_filter($this->getAll(), fn($p) => !$p->isActivated());
    }

    /**
     * Get all unverified extensions (potential security risk).
     *
     * @return array<string, Extension>
     */
    public function getUnverified(): array
    {
        return array_filter($this->getAll(), fn($p) => !$p->isVerified());
    }

    /**
     * Check if there are any unverified extensions installed.
     *
     * @return bool True if there are unverified extensions.
     */
    public function hasUnverifiedExtensions(): bool
    {
        return !empty($this->getUnverified());
    }

    /**
     * True while the manager loads a extension bootstrap in order to call a
     * lifecycle hook (activate / deactivate / uninstall).
     *
     * A bootstrap is a plain PHP file: whatever it runs at top level runs in
     * the request that is switching the extension on or off. A whole-site gate
     * answers 401 and exits - loaded this way it hijacks its own activation:
     * the panel request dies inside the extension and the new activation state is
     * never written, so the gate can never be armed again once a password
     * exists. Extensions with request-time behaviour must consult this flag and
     * stay inert during a lifecycle load.
     *
     * @see self::callLifecycleHook()
     */
    private static bool $lifecycleBootstrap = false;

    /**
     * Is the current moment a lifecycle load of a extension bootstrap?
     */
    public static function inLifecycleBootstrap(): bool
    {
        return self::$lifecycleBootstrap;
    }

    /**
     * Load a extension bootstrap and call one lifecycle hook, with the lifecycle
     * guard set around both.
     *
     * The bootstrap is loaded here on purpose. API endpoints never run
     * loadActivated(), so without this require the hook function does not exist
     * and the hook is silently skipped - a deactivation then leaves no trace in
     * the log (measured 2026-10-03 on weberruss.studio: switching the password
     * gate off produced no extension log entry at all).
     *
     * @param Extension $extension
     * @param string $hook       Function name to call after the load.
     * @param string $failureLog Log message prefix for a throwing hook.
     * @return bool Whether the hook was called.
     */
    private function callLifecycleHook(Extension $extension, string $hook, string $failureLog): bool
    {
        $bootstrapFile = $extension->path() . DIRECTORY_SEPARATOR . 'index.php';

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
            Log::warning($failureLog . ' ' . $extension->slug(), ['error' => $e->getMessage()]);
            return false;
        } finally {
            self::$lifecycleBootstrap = false;
        }
    }

    /**
     * Activate a extension.
     *
     * The failure shapes are a contract: api/extensions/activate.php branches
     * on `unmet_dependencies` and `conflicts` to pick 422 over 400, so both
     * keys are part of the return shape, not extras (pinned by
     * ExtensionActivateFailureShapeTest).
     *
     * @param string $slug Extension slug.
     * @return array{success: bool, message: string, unmet_dependencies?: array<int, string>, conflicts?: array<int, string>}
     */
    public function activate(string $slug): array
    {
        $extension = $this->get($slug);

        if (!$extension) {
            return ['success' => false, 'message' => 'Extension not found.'];
        }

        if (!$extension->isCompatible()) {
            return [
                'success' => false,
                'message' => 'Extension is not compatible with this CMS version. Requires ' . $extension->minimumCmsVersion() . '.',
            ];
        }

        if ($extension->isActivated()) {
            return ['success' => false, 'message' => 'Extension is already activated.'];
        }

        // Check dependencies before activating
        $activeExtensions = $this->getActivated();
        $unmetDependencies = $extension->checkDependencies($activeExtensions);
        if (!empty($unmetDependencies)) {
            $messages = implode(' ', $unmetDependencies);
            return [
                'success' => false,
                'message' => 'Unmet dependencies: ' . $messages,
                'unmet_dependencies' => $unmetDependencies,
            ];
        }

        // Check conflicts before activating
        $conflicts = $extension->checkConflicts($activeExtensions);
        if (!empty($conflicts)) {
            $messages = implode(' ', $conflicts);
            return [
                'success' => false,
                'message' => 'Extension conflicts: ' . $messages,
                'conflicts' => $conflicts,
            ];
        }

        // Load the extension bootstrap to make hook functions available, then call
        // the activation hook - both inside the lifecycle guard, so a bootstrap
        // with request-time behaviour knows it is not serving a page.
        //
        // The activation hook runs BEFORE marking as activated: if it fails, no
        // activation state is persisted and the extension stays inactive next request.
        $bootstrapFile = $extension->path() . DIRECTORY_SEPARATOR . 'index.php';
        $hook = $extension->activationHook();

        if (is_file($bootstrapFile)) {
            $failure = null;
            self::$lifecycleBootstrap = true;

            try {
                try {
                    require_once $bootstrapFile;
                } catch (\Exception $e) {
                    $failure = ['success' => false, 'message' => 'Error loading extension: ' . $e->getMessage()];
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

        // Register extension hooks from manifest
        $this->hookWiring()->registerExtensionHooks($extension);

        // Only mark as activated after the hook succeeded
        $extension->setActivated(true);

        // Save settings atomically
        $settings = $this->getSettings();
        $settings[$slug]['activated'] = true;
        $settings[$slug]['activated_at'] = date('c');
        // Baseline for the drift warning in discover(): an unattended change
        // to an activated extension becomes visible in the log (audit SEC-3).
        $settings[$slug]['content_hash'] = $extension->contentHash();
        $settings[$slug]['content_fingerprint'] = $extension->contentFingerprint();
        $this->saveSettings($settings);

        // Dispatch event
        Events::dispatch(HookNames::EXTENSION_ACTIVATED, $extension);

        return ['success' => true, 'message' => 'Extension activated successfully.'];
    }

    /**
     * Deactivate a extension.
     *
     * @param string $slug Extension slug.
     * @return array{success: bool, message: string}
     */
    public function deactivate(string $slug): array
    {
        $extension = $this->get($slug);

        if (!$extension) {
            return ['success' => false, 'message' => 'Extension not found.'];
        }

        if (!$extension->isActivated()) {
            return ['success' => false, 'message' => 'Extension is not activated.'];
        }

        // Check if other active extensions depend on this one
        $dependentExtensions = $this->getDependentExtensions($slug);
        if (!empty($dependentExtensions)) {
            // Automatically deactivate dependent extensions
            $deactivated = [];
            foreach ($dependentExtensions as $depSlug) {
                $result = $this->deactivate($depSlug);
                if ($result['success']) {
                    $deactivated[] = $depSlug;
                }
            }

            if (!empty($deactivated)) {
                // Continue with deactivation but include info about cascading deactivation
                Log::warning('Cascading deactivation', [
                    'extension' => $slug,
                    'deactivated' => $deactivated,
                ]);
            }
        }

        // Call deactivation hook if defined (bootstrap loaded under the lifecycle
        // guard - see callLifecycleHook()).
        $this->callLifecycleHook($extension, $extension->deactivationHook(), 'Deactivation hook failed for');

        // Unregister extension hooks
        $this->hookWiring()->unregisterExtensionHooks($extension);

        // Mark as deactivated
        $extension->setActivated(false);

        // Save settings
        $settings = $this->getSettings();
        $settings[$slug]['activated'] = false;
        $this->saveSettings($settings);

        // Dispatch event
        Events::dispatch(HookNames::EXTENSION_DEACTIVATED, $extension);

        return ['success' => true, 'message' => 'Extension deactivated successfully.'];
    }

    /**
     * Uninstall a extension (deactivate and remove settings).
     * Does NOT delete the extension files - only removes configuration.
     *
     * @param string $slug Extension slug.
     * @return array{success: bool, message: string}
     */
    public function uninstall(string $slug): array
    {
        $extension = $this->get($slug);

        if (!$extension) {
            return ['success' => false, 'message' => 'Extension not found.'];
        }

        // Deactivate first if active
        if ($extension->isActivated()) {
            $this->deactivate($slug);
        }

        // Call uninstall hook if defined (bootstrap loaded under the lifecycle
        // guard - see callLifecycleHook()).
        $this->callLifecycleHook($extension, $extension->uninstallHook(), 'Uninstall hook failed for');

        // Remove settings
        $settings = $this->getSettings();
        unset($settings[$slug]);
        $this->saveSettings($settings);

        // Remove from cache
        unset($this->extensions[$slug]);

        // Dispatch event
        Events::dispatch(HookNames::EXTENSION_UNINSTALLED, $extension);

        return ['success' => true, 'message' => 'Extension uninstalled successfully.'];
    }

    /**
     * Delete an extension completely: settings, uninstall hook and files.
     *
     * This is the lifecycle api/extensions/delete.php used to carry inline
     * (PILLAR-07 subtask 2): deactivate, back up, uninstall, delete the tree.
     * The backup lands beside the instance root — the dirname of the
     * extensions directory — exactly where the endpoint put it, and a failed
     * backup is logged, never fatal: deletion continues.
     *
     * Containment compares whole path segments (PathValidator::isInsideRoot):
     * a relocated or symlinked extension directory resolving outside the
     * extensions directory is refused. The bare-prefix form this replaces was
     * the security-audit finding-3 pattern; ExtensionDeleteContainmentTest
     * pins the comparison across endpoint and manager.
     *
     * @param string $slug Extension slug.
     * @return array{success: bool, status: int, message: string}
     */
    public function delete(string $slug): array
    {
        if ($slug === '') {
            return ['success' => false, 'status' => 400, 'message' => 'Extension slug is required.'];
        }

        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            return ['success' => false, 'status' => 400, 'message' => 'Invalid extension slug. Must be kebab-case.'];
        }

        $extension = $this->get($slug);
        if (!$extension) {
            return ['success' => false, 'status' => 404, 'message' => 'Extension not found.'];
        }

        // Deactivate first if active.
        if ($extension->isActivated()) {
            $this->deactivate($slug);
        }

        // The resolved path must stay inside the extensions directory —
        // segment comparison, not the bare prefix the endpoint carried before
        // this move (security audit 2026-11-28, finding 3).
        $extensionPath = $extension->path();
        $realPath = realpath($extensionPath);
        $realDir = realpath(dirname($extensionPath));
        if ($realPath === false || $realDir === false
            || !PathValidator::isInsideRoot($realPath, $realDir)) {
            return ['success' => false, 'status' => 400, 'message' => 'Invalid extension path.'];
        }

        // Backup, then uninstall (settings + hook + event), then the tree.
        // A failed backup is logged, never fatal — the endpoint's contract.
        $backupPath = \gestalt\ExtensionBackup::create($this->extensionsDir, $slug, $extensionPath);
        $this->uninstall($slug);

        if (!\gestalt\ExtensionBackup::deleteTree($extensionPath)) {
            return ['success' => false, 'status' => 500, 'message' => 'Failed to delete extension files.'];
        }

        // Retention-policy cleanup of .backups/extensions (the endpoint's call).
        \gestalt\ExtensionBackup::cleanup($this->extensionsDir);

        $message = 'Extension deleted successfully.';
        if (is_dir($backupPath)) {
            $message .= ' Backup created at ' . basename($backupPath) . '.';
        }

        return ['success' => true, 'status' => 200, 'message' => $message];
    }

    /**
     * Load all activated extensions.
     * Called during CMS bootstrap to initialize active extensions.
     */
    public function loadActivated(): void
    {
        if ($this->loaded) {
            return;
        }

        $activated = $this->getActivated();

        foreach ($activated as $extension) {
            if (!$extension->isCompatible()) {
                Log::warning('Extension ' . $extension->slug() . ' is not compatible with gestalt version ' . GESTALT_VERSION);
                continue;
            }

            $bootstrapFile = $extension->path() . DIRECTORY_SEPARATOR . 'index.php';
            if (is_file($bootstrapFile)) {
                try {
                    require_once $bootstrapFile;
                } catch (\Exception $e) {
                    Log::error('Failed to load extension ' . $extension->slug(), ['error' => $e->getMessage()]);
                }
            }
        }

        $this->loaded = true;

        // Dispatch CMS events for extensions
        Events::dispatch(HookNames::CMS_EXTENSIONS_LOADED);
    }

    /**
     * Dispatch an event to activated extensions and return the listener results.
     *
     * The wiring lives in ExtensionHookWiring (QUALITY-08 split #5);
     * the name stays — every event call site reads through here.
     *
     * The API endpoints are served directly by nginx/Apache, so unlike the
     * frontend they never run loadActivated(). This is the lazy entry point
     * they use: for the requested event it requires the manifest hook files of
     * every activated extension (the bootstrap `index.php` stays unloaded — the
     * extension author decided via extension.json which files belong to which event)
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
        return $this->hookWiring()->dispatchEvent($event, $data);
    }

    /**
     * Apply filter listeners for a value, loading manifest hooks on demand.
     *
     * The wiring lives in ExtensionHookWiring (QUALITY-08 split #5);
     * the name stays — every event call site reads through here.
     *
     * A throwing listener is logged and skipped: one broken extension must not
     * take down the rendered output of the whole site.
     *
     * @param string $event Event name (a filter event, e.g. HookNames::CONTENT_MARKDOWN).
     * @param mixed  $value Value to be filtered.
     * @param mixed  $data  Optional context passed to the listeners.
     * @return mixed The filtered value, or $value when no listener modified it.
     */
    public function filterEvent(string $event, mixed $value, mixed $data = null): mixed
    {
        return $this->hookWiring()->filterEvent($event, $value, $data);
    }


    /**
     * Update extension settings.
     *
     * @param string $slug Extension slug.
     * @param array<string, mixed> $settings Key-value settings to merge.
     * @return array{success: bool, message: string}
     */
    public function updateSettings(string $slug, array $settings): array
    {
        $extension = $this->get($slug);

        if (!$extension) {
            return ['success' => false, 'message' => 'Extension not found.'];
        }

        // v1.3 TASK-13: a package that declares `settings` declared the
        // shape of every write too — undeclared keys and type-mismatched
        // values are refused before anything touches the state file.
        // No schema keeps the shipped loose merge (programmatic settings).
        $schema = $extension->settings();
        if ($schema !== []) {
            $checked = ExtensionSettingsValidator::apply($schema, $settings);
            if ($checked['errors'] !== []) {
                return ['success' => false, 'message' => implode(' ', $checked['errors'])];
            }
            $settings = $checked['values'];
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
     * Get extension settings.
     *
     * @param string $slug Extension slug.
     * @return array<string, mixed>
     */
    public function getSettingsForExtension(string $slug): array
    {
        $allSettings = $this->getSettings();
        return $allSettings[$slug]['settings'] ?? [];
    }

    /**
     * Load activation settings (IO lives in ExtensionStateStore since
     * QUALITY-08 split #2; the name stays — every activation call site reads
     * through here).
     *
     * @return array<string, array<string, mixed>>
     */
    private function getSettings(): array
    {
        return $this->stateStore()->readSettings();
    }


    /**
     * Save activation settings (atomic-write IO in ExtensionStateStore,
     * QUALITY-08 split #2).
     *
     * @param array<string, array<string, mixed>> $settings
     */
    private function saveSettings(array $settings): void
    {
        $this->stateStore()->writeSettings($settings);
    }


    /**
     * Check if a extension is compatible with the current CMS version.
     */
    public function isCompatible(Extension $extension): bool
    {
        return $extension->isCompatible();
    }

    /**
     * Get list of active extensions that depend on the given extension slug.
     *
     * @param string $slug The extension slug to check dependencies for.
     * @return array<int, string> List of slugs of active extensions depending on $slug.
     */
    protected function getDependentExtensions(string $slug): array
    {
        $dependents = [];
        $activeExtensions = $this->getActivated();

        foreach ($activeExtensions as $activeExtension) {
            if ($activeExtension->slug() === $slug) {
                continue;
            }

            $dependencies = $activeExtension->getDependencies();
            if (isset($dependencies[$slug])) {
                $dependents[] = $activeExtension->slug();
            }
        }

        return $dependents;
    }

    /**
     * Check if a extension is active for a specific user.
     *
     * If the extension does not support multi-user mode, falls back to global activation state.
     *
     * @param string $slug Extension slug.
     * @param int|null $userId User ID (falls back to session user or global state).
     * @return bool True if the extension is active for the given user.
     */
    public function isExtensionActiveForUser(string $slug, ?int $userId = null): bool
    {
        $extension = $this->get($slug);

        if (!$extension) {
            return false;
        }

        // If extension doesn't support multi-user, use global activation state
        if (!$extension->isMultiUser()) {
            return $extension->isActivated();
        }

        // Check user-specific state
        $userState = $this->loadUserState();

        if (!isset($userState[$slug])) {
            // No per-user config yet, fall back to global activation
            return $extension->isActivated();
        }

        $extensionState = $userState[$slug];

        // If a specific user ID is provided, check their state
        if ($userId !== null) {
            $userKey = (string) $userId;
            if (array_key_exists($userKey, $extensionState)) {
                return (bool) $extensionState[$userKey];
            }
        }

        // Fall back to the default state for this extension
        return (bool) ($extensionState['default'] ?? $extension->isActivated());
    }

    /**
     * Set the activation state for a extension and a specific user.
     *
     * @param string $slug Extension slug.
     * @param int $userId User ID.
     * @param bool $active Whether the extension should be active for this user.
     * @return array{success: bool, message: string}
     */
    public function setExtensionUserState(string $slug, int $userId, bool $active): array
    {
        $extension = $this->get($slug);

        if (!$extension) {
            return ['success' => false, 'message' => 'Extension not found.'];
        }

        if (!$extension->isMultiUser()) {
            return ['success' => false, 'message' => 'This extension does not support per-user activation.'];
        }

        $userState = $this->loadUserState();

        if (!isset($userState[$slug])) {
            $userState[$slug] = ['default' => $extension->isActivated()];
        }

        $userKey = (string) $userId;
        $userState[$slug][$userKey] = $active;

        if ($this->saveUserState($userState)) {
            return ['success' => true, 'message' => 'Extension user state updated successfully.'];
        }

        return ['success' => false, 'message' => 'Failed to save extension user state.'];
    }

    /**
     * Get the per-user activation state for a extension.
     *
     * @param string $slug Extension slug.
     * @return array<string, mixed>|null User state data or null if not configured.
     */
    public function getExtensionUserState(string $slug): ?array
    {
        $extension = $this->get($slug);

        if (!$extension) {
            return null;
        }

        $userState = $this->loadUserState();

        return $userState[$slug] ?? null;
    }

    /**
     * Load user state (file IO in ExtensionStateStore, QUALITY-08 split #2).
     *
     * @return array<string, array<string, mixed>>
     */
    protected function loadUserState(): array
    {
        return $this->stateStore()->readUserState();
    }


    /**
     * Save user state (file IO in ExtensionStateStore, QUALITY-08 split #2).
     *
     * @param array<string, mixed> $state User state data to persist.
     * @return bool True on success, false on failure.
     */
    protected function saveUserState(array $state): bool
    {
        return $this->stateStore()->writeUserState($state);
    }

}
