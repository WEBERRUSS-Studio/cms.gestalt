<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the extension lifecycle
 *
 * GODFILE-11 split: the activation lifecycle — the lifecycle-bootstrap guard
 * ($lifecycleBootstrap + inLifecycleBootstrap), callLifecycleHook, the four
 * transitions (activate/deactivate/uninstall/delete) and loadActivated, the
 * boot loader they all lean on. Reason: these change when a lifecycle rule
 * changes (the hook call order, the failure shapes, the cascade); the
 * registry, the discovery and the settings API do not. The code-length rows
 * of activate (99) and deactivate (52) move with the bodies.
 *
 * The trait is the seam that moves code with zero substitution: its
 * self::/$this-> calls (stateStore(), hookWiring(), getSettings(),
 * getDependentExtensions(), the $loaded/$extensions properties) resolve
 * against the composing ExtensionManager, and the public surface never
 * moves. Bodies verbatim.
 */
trait ExtensionLifecycle
{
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
     * The failure shapes are a contract: the caller branches on
     * `unmet_dependencies` and `conflicts` to pick its refusal shape — the
     * retired panel endpoint chose 422 over 400 with them, `ext:activate`
     * lists each unmet item — so both keys are part of the return shape, not
     * extras (pinned by ExtensionActivateFailureShapeTest).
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
}
