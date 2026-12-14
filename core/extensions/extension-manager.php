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
    // The two named masses of the QUALITY-08 seam table that remain (the event
    // wiring, seam (c), landed as split 5 — ExtensionHookWiring): the lifecycle
    // transitions and the registry queries live in traits (GODFILE-11). Zero
    // substitution — the trait's self::/$this-> calls resolve against this
    // class, and the public surface never moves.
    use ExtensionRegistry;
    use ExtensionLifecycle;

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
        return new \gestalt\ExtensionHookWiring($this->getAll());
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
     * The tree this manager discovers from.
     *
     * Additive accessor (EXTUX-03): the `ext:install` directory form checks
     * its source against THIS, not against a recomputed BASE_PATH join — an
     * injected (temp-bound) manager answers its own tree, the default
     * instance() answers BASE_PATH/extensions exactly as before.
     */
    public function extensionsDir(): string
    {
        return $this->extensionsDir;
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

            // DES-06: an explicit settings entry is always the operator's act
            // and stands — including activated:false against a default. With
            // no entry yet, a manifest default fires ONLY for a package the
            // operator's trust list names (0031 §2, 0064, SEC-3's reach rule).
            $verified = $this->isAllowlisted($slug);
            $activated = array_key_exists($slug, $settings)
                ? !empty($settings[$slug]['activated'])
                : ($verified && !empty($manifest['default_activated']));
            // Verified is assigned by the server, never by the extension: the
            // manifest's own "verified" key is ignored (audit SEC-3) and only
            // reported, so a tampered or naive ZIP cannot mark itself trusted.
            if (array_key_exists('verified', $manifest)) {
                Log::info('Extension manifest declares "verified" — ignored, verification is server-side only', [
                    'slug' => $slug,
                    'declared' => $manifest['verified'],
                ]);
            }
            $extension = new Extension($slug, $extensionPath, $manifest, $activated, $verified);
            $this->extensions[$slug] = $extension;

            if ($activated && isset($settings[$slug])) {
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
