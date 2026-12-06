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
     * @var array<string, extension>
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
                $this->warnOnContentDrift($extension, $settings[$slug] ?? []);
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
     * @param string $slug Extension slug.
     * @return array{success: bool, message: string}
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
        $this->registerExtensionHooks($extension);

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
        Events::dispatch('extension.activated', $extension);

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
        $this->unregisterExtensionHooks($extension);

        // Mark as deactivated
        $extension->setActivated(false);

        // Save settings
        $settings = $this->getSettings();
        $settings[$slug]['activated'] = false;
        $this->saveSettings($settings);

        // Dispatch event
        Events::dispatch('extension.deactivated', $extension);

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
        Events::dispatch('extension.uninstalled', $extension);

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
        $backupPath = $this->backupExtension($slug, $extensionPath);
        $this->uninstall($slug);

        if (!$this->deleteExtensionTree($extensionPath)) {
            return ['success' => false, 'status' => 500, 'message' => 'Failed to delete extension files.'];
        }

        // Retention-policy cleanup of .backups/extensions (the endpoint's call).
        $this->cleanupExtensionBackups();

        $message = 'Extension deleted successfully.';
        if (is_dir($backupPath)) {
            $message .= ' Backup created at ' . basename($backupPath) . '.';
        }

        return ['success' => true, 'status' => 200, 'message' => $message];
    }

    /**
     * Copy the extension directory into .backups/extensions before deletion
     * (the endpoint's backup step, moved). Returns the backup path whether or
     * not the copy succeeded — the caller reports the backup by the directory's
     * presence, exactly as the endpoint's message did.
     */
    private function backupExtension(string $slug, string $extensionPath): string
    {
        $backupDir = dirname($this->extensionsDir) . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'extensions';

        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0755, true);
        }

        $timestamp = date('Y-m-d_H-i-s');
        $backupPath = $backupDir . DIRECTORY_SEPARATOR . $slug . '_' . $timestamp;

        if (!$this->copyExtensionTree($extensionPath, $backupPath)) {
            Log::warning('Failed to create backup before deleting extension', ['slug' => $slug]);
            // Continue with deletion even if backup fails, but log the warning.
        }

        return $backupPath;
    }

    /**
     * Recursively delete a directory and all its contents (the endpoint's
     * deleteDirectory(), moved verbatim).
     */
    private function deleteExtensionTree(string $dir): bool
    {
        if (!is_dir($dir)) {
            return false;
        }

        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            if (is_dir($path)) {
                $this->deleteExtensionTree($path);
            } else {
                unlink($path);
            }
        }

        return rmdir($dir);
    }

    /**
     * Recursively copy a directory and all its contents (the endpoint's
     * copyDirectory(), moved verbatim).
     */
    private function copyExtensionTree(string $source, string $dest): bool
    {
        if (!is_dir($source)) {
            return false;
        }

        if (!mkdir($dest, 0755, true)) {
            return false;
        }

        $dir = opendir($source);
        if ($dir === false) {
            return false;
        }

        while (false !== ($entry = readdir($dir))) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $srcPath = $source . DIRECTORY_SEPARATOR . $entry;
            $dstPath = $dest . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($srcPath)) {
                if (!$this->copyExtensionTree($srcPath, $dstPath)) {
                    closedir($dir);
                    return false;
                }
            } else {
                if (!copy($srcPath, $dstPath)) {
                    closedir($dir);
                    return false;
                }
            }
        }
        closedir($dir);

        return true;
    }

    /**
     * Clean up old extension backups under the configured retention policy
     * (the endpoint's cleanupExtensionBackups(), moved verbatim).
     */
    private function cleanupExtensionBackups(): void
    {
        $backupDir = dirname($this->extensionsDir) . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'extensions';

        // Load retention config from site config
        $maxCount = 10;
        $maxAgeDays = 30;

        if (is_file(site_config_file())) {
            $siteConfig = include site_config_file();
            if (is_array($siteConfig) && isset($siteConfig['backup_retention'])) {
                $maxCount = (int) ($siteConfig['backup_retention']['max_count'] ?? 10);
                $maxAgeDays = (int) ($siteConfig['backup_retention']['max_age_days'] ?? 30);
            }
        }

        $result = BackupCleanup::cleanupBackups($backupDir, $maxCount, $maxAgeDays);

        if (!empty($result['errors'])) {
            Log::error('[Extension Delete] Backup cleanup errors: ' . implode(', ', $result['errors']));
        }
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
        Events::dispatch('cms.extensions_loaded');
    }

    /**
     * Manifest hook listeners already registered in this process, keyed
     * "slug|event", so one event never carries the same extension's listener twice -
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
     * registered twice, so that extension's filter ran twice per request; and a hook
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
     * Dispatch an event to activated extensions and return the listener results.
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
        $this->loadManifestHooksForEvent($event);

        return Events::dispatch($event, $data);
    }

    /**
     * Apply filter listeners for a value, loading manifest hooks on demand.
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
        $this->loadManifestHooksForEvent($event);

        if (Events::getListeners($event) === []) {
            return $value;
        }

        try {
            // Chain, not first-non-null: several extensions may rewrite the
            // same value (meta here, assets there) — skipping the rest of
            // the chain after the first rewrite silently starves them.
            return Events::filterChain($event, $value, $data);
        } catch (\Throwable $e) {
            Log::error('Extension filter failed, keeping unfiltered value', [
                'event' => $event,
                'error' => $e->getMessage(),
            ]);

            return $value;
        }
    }

    /**
     * Require the manifest hook files of activated extensions that listen to an
     * event, once per process.
     *
     * @param string $event Event name.
     * @return void
     */
    private function loadManifestHooksForEvent(string $event): void
    {
        $settings = $this->getSettings();

        foreach ($this->getAll() as $slug => $extension) {
            if (empty($settings[$slug]['activated'])) {
                continue;
            }

            $hookFile = $extension->hooks()[$event] ?? null;
            if (!is_string($hookFile) || $hookFile === '') {
                continue;
            }

            $this->requireHookFile($extension, $event, $hookFile);
        }
    }

    /**
     * Load a single hook file and register its callback with the event system.
     *
     * Idempotent per (extension, event), and the file itself is read at most once per
     * process - see self::$manifestHookFiles for the measurement that made this
     * necessary. Both entry points (the lazy event path and activate()) go through
     * here, so neither can load a hook file behind the other's back.
     *
     * @param Extension $extension   Extension owning the hook file.
     * @param string $event    Event name from the manifest.
     * @param string $hookFile Path relative to the extension directory.
     * @return void
     */
    private function requireHookFile(Extension $extension, string $event, string $hookFile): void
    {
        $key = $extension->slug() . '|' . $event;
        if (isset(self::$manifestHooksLoaded[$key])) {
            return;
        }
        self::$manifestHooksLoaded[$key] = true;

        $fullPath = $extension->path() . DIRECTORY_SEPARATOR . $hookFile;

        if (!is_file($fullPath)) {
            Log::warning('Extension hook file not found', [
                'extension' => $extension->slug(),
                'event' => $event,
                'file' => $fullPath,
            ]);
            return;
        }

        try {
            $callback = self::loadHookFile($fullPath);
        } catch (\Throwable $e) {
            Log::error('Failed to load extension hook', [
                'extension' => $extension->slug(),
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
            return;
        }

        if (!is_callable($callback)) {
            Log::warning('Extension hook does not return a callable', [
                'extension' => $extension->slug(),
                'event' => $event,
                'file' => $fullPath,
            ]);
            return;
        }

        Events::on($event, $callback);
        $extension->registerHookListener($event, $callback, $hookFile);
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
            Log::error('Failed to read extension settings file - treating every extension as not activated: ' . $this->settingsFile);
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
        if (!is_dir($this->extensionsDir)) {
            @mkdir($this->extensionsDir, 0755, true);
        }

        $content = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($content === false) {
            Log::error('Failed to encode extension settings as JSON.');
            return;
        }

        // Atomic write: temp file + rename. tempnam() in the target's own
        // directory keeps the rename on one filesystem and the name
        // unpredictable (C19).
        $tempFile = tempnam($this->extensionsDir, '.settings.');
        if ($tempFile === false) {
            Log::error('Failed to create temporary settings file.');
            return;
        }

        if (file_put_contents($tempFile, $content) === false) {
            Log::error('Failed to write extension settings to temporary file.');
            return;
        }

        // Atomic rename (same filesystem guaranteed)
        if (!rename($tempFile, $this->settingsFile)) {
            @unlink($tempFile);
            Log::error('Failed to atomically move extension settings file.');
            return;
        }
    }

    /**
     * Check if a extension is compatible with the current CMS version.
     */
    public function isCompatible(extension $extension): bool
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
     * Register extension hooks from manifest.
     *
     * Called by activate(): every hook file the manifest names is loaded and its
     * callback registered. The shared loader keeps this idempotent against the
     * lazy event path, which may reach the same file later in the same request.
     *
     * @param Extension $extension The extension to register hooks for.
     * @return void
     */
    private function registerExtensionHooks(Extension $extension): void
    {
        foreach ($extension->hooks() as $event => $hookFile) {
            if (is_string($hookFile) && $hookFile !== '') {
                $this->requireHookFile($extension, (string) $event, $hookFile);
            }
        }
    }

    /**
     * Unregister extension hooks.
     *
     * Detaches every listener requireHookFile() registered for this extension from
     * the dispatcher, and releases the loader's (extension, event) guard. Only the
     * Extension's own registry used to be cleared, so the listener stayed in the
     * process-global Events::$listeners and a deactivated extension kept serving
     * every hook of the current request - and the guard then blocked the new
     * registration, so a deactivate + activate round-trip in one request ran the
     * OLD callback (C46, see ExtensionHookUnregisterTest).
     *
     * A extension that registers listeners itself in its bootstrap is still its own
     * business: only what the manager registered is detached here.
     *
     * @param Extension $extension The extension to unregister hooks for.
     * @return void
     */
    private function unregisterExtensionHooks(Extension $extension): void
    {
        foreach ($extension->getAllHookListeners() as $event => $listeners) {
            foreach ($listeners as $listener) {
                Events::removeListener($event, $listener);
            }
            unset(self::$manifestHooksLoaded[$extension->slug() . '|' . $event]);
        }

        $extension->clearHookListeners();
    }

    /**
     * Reset the loaded state (for testing).
     */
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
