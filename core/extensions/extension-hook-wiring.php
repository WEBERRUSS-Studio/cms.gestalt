<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The hook-wiring seam of the extension layer, split out of
 * `ExtensionManager` (QUALITY-08 split #5 — pure move, bodies verbatim).
 *
 * Scope: everything between an extension's manifest and the event bus — the
 * lazy per-event loading of manifest hook files, the read-once cache that
 * makes it idempotent, and the register/unregister pair the activation
 * lifecycle calls. The manager keeps the public entry points
 * (`dispatchEvent()`/`filterEvent()` — every event call site reads through
 * them) and delegates to a wiring instance bound per call, the same shape as
 * `stateStore()` since split #2. The wiring gates on the Extension's
 * RESOLVED activation state (DES-06) — the settings store is the manager's
 * concern, no longer handed down.
 *
 * Hard-won shapes that live here and travel with the code:
 *  - C34: a hook file is read at most once per process — require_once answers
 *    bool(true) for a file already included, so the return value of the first
 *    read is cached and reused; a hook file that declares a function dies with
 *    a compile-time fatal if it runs twice, which catch (\Throwable) cannot
 *    catch.
 *  - C46: unregistering detaches every listener from the process-global
 *    Events::$listeners AND releases the (extension, event) guard — a
 *    deactivated extension must not keep serving hooks, and a deactivate +
 *    activate round-trip in one request must run the NEW callback.
 */
class ExtensionHookWiring
{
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

    /** @var array<string, Extension> The extensions to consider, bound per call. */
    private array $extensions;

    public function __construct(array $extensions)
    {
        $this->extensions = $extensions;
    }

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
     * Register extension hooks from manifest.
     *
     * Called by activate(): every hook file the manifest names is loaded and its
     * callback registered. The shared loader keeps this idempotent against the
     * lazy event path, which may reach the same file later in the same request.
     *
     * @param Extension $extension The extension to register hooks for.
     * @return void
     */
    public function registerExtensionHooks(Extension $extension): void
    {
        foreach ($extension->hooks() as $event => $hookFile) {
            if ((string) $event === HookNames::TEMPLATE_FILE) {
                // One listener per (extension, event) — the template.file
                // event also carries the manifest `templates` directory, so
                // hook file and directory are registered as one composite.
                $this->requireTemplateFileHook($extension, $hookFile !== '' ? $hookFile : null);
                continue;
            }
            if ($hookFile !== '') {
                $this->requireHookFile($extension, (string) $event, $hookFile);
            }
        }

        // A design extension that declares templates but no hook file still
        // needs its lookup — the directory half of the composite, guarded
        // like the file half.
        $key = $extension->slug() . '|' . HookNames::TEMPLATE_FILE;
        if (!isset(self::$manifestHooksLoaded[$key])) {
            $this->requireTemplateFileHook($extension, null);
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
    public function unregisterExtensionHooks(Extension $extension): void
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
     * Is this extension's registered listener for an event still alive in the
     * process-global dispatcher?
     *
     * QUALITY-69: the load-once guard saves a lookup, it must not outlive its
     * listener. The registry alone cannot answer — a direct
     * Events::removeListener (churn, or what once() uses) leaves the registry
     * entry standing while the dispatcher forgot the callback. The dispatcher
     * is the source of truth; the guard only decides whether to ask.
     *
     * @param Extension $extension The extension to check.
     * @param string    $event     The event whose listeners to inspect.
     * @return bool
     */
    private static function listenerAlive(Extension $extension, string $event): bool
    {
        $registered = $extension->getHookListeners($event);
        if ($registered === []) {
            return false;
        }
        foreach ($registered as $listener) {
            foreach (Events::getListeners($event) as $item) {
                if ($item['listener'] === $listener) {
                    return true;
                }
            }
        }
        return false;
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
        // DES-06: the gate is the RESOLVED activation state the manager
        // computed (explicit settings, or trust-listed default_activated) —
        // never the raw settings file. Gating on the file made a
        // default-activated design silent to this filter (measured: pages
        // answered 404 on a fresh install even though Router-side
        // activation said active).
        foreach ($this->extensions as $extension) {
            if (!$extension->isActivated()) {
                continue;
            }

            $hookFile = $extension->hooks()[$event] ?? null;

            if ($event === HookNames::TEMPLATE_FILE) {
                $this->requireTemplateFileHook(
                    $extension,
                    is_string($hookFile) && $hookFile !== '' ? $hookFile : null
                );
                continue;
            }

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
        if (isset(self::$manifestHooksLoaded[$key]) && self::listenerAlive($extension, $event)) {
            return;
        }
        // QUALITY-69: the guard saves a lookup, it never decides wiring alone —
        // a guard whose listener is gone from the dispatcher (direct churn) or
        // never got one (the failure paths below) releases, so the next attempt
        // wires again.
        unset(self::$manifestHooksLoaded[$key]);
        self::$manifestHooksLoaded[$key] = true;

        $fullPath = $extension->path() . DIRECTORY_SEPARATOR . $hookFile;

        if (!is_file($fullPath)) {
            Log::warning('Extension hook file not found', [
                'extension' => $extension->slug(),
                'event' => $event,
                'file' => $fullPath,
            ]);
            unset(self::$manifestHooksLoaded[$key]); // no listener was registered — the guard goes with it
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
            unset(self::$manifestHooksLoaded[$key]);
            return;
        }

        if (!is_callable($callback)) {
            Log::warning('Extension hook does not return a callable', [
                'extension' => $extension->slug(),
                'event' => $event,
                'file' => $fullPath,
            ]);
            unset(self::$manifestHooksLoaded[$key]);
            return;
        }

        Events::on($event, $callback);
        $extension->registerHookListener($event, $callback, $hookFile);
    }

    /**
     * Register the ONE template.file listener of an extension (v1.3 TASK-14).
     *
     * The event has two halves: a manifest hook file (code that filters the
     * path) and the manifest `templates` directory (pure config — Core
     * performs the lookup itself, Decision 0010: the author writes template
     * files, not PHP). The C46 load-once guard is per (extension, event),
     * so both halves must travel in one listener — this is the composite.
     * The directory is the last word: config over code, the same order the
     * settings field has everywhere.
     *
     * @param Extension  $extension The package to wire.
     * @param string|null $hookFile Manifest hook file for template.file, if any.
     * @return void
     */
    private function requireTemplateFileHook(Extension $extension, ?string $hookFile): void
    {
        $key = $extension->slug() . '|' . HookNames::TEMPLATE_FILE;
        if (isset(self::$manifestHooksLoaded[$key]) && self::listenerAlive($extension, HookNames::TEMPLATE_FILE)) {
            return;
        }
        // QUALITY-69, same rule as requireHookFile: a guard whose composite
        // listener is gone from the dispatcher must not block re-wiring — the
        // template door is the one event whose loss is invisible until a
        // template name resolves to nothing (measured on the DES-07 full run).
        unset(self::$manifestHooksLoaded[$key]);

        $templatesDir = $extension->templatesDir();
        if (($hookFile === null || $hookFile === '') && $templatesDir === '') {
            return; // nothing to register; the guard stays released
        }
        self::$manifestHooksLoaded[$key] = true;

        $fileCallback = $hookFile !== null && $hookFile !== ''
            ? $this->loadTemplateFileCallback($extension, $hookFile)
            : null;

        $lookup = $templatesDir === '' ? null : self::templateLookupCallback($templatesDir);
        if ($fileCallback === null && $lookup === null) {
            unset(self::$manifestHooksLoaded[$key]); // no listener — the guard goes with it
            return;
        }

        $callback = static function (mixed $value, mixed $data) use ($fileCallback, $lookup): mixed {
            foreach ([$fileCallback, $lookup] as $half) {
                if ($half !== null) {
                    $filtered = $half($value, $data);
                    if ($filtered !== null) {
                        $value = $filtered;
                    }
                }
            }

            return $value;
        };

        Events::on(HookNames::TEMPLATE_FILE, $callback);
        $extension->registerHookListener(HookNames::TEMPLATE_FILE, $callback, $hookFile ?? 'templates');
    }

    /**
     * Read the manifest hook file of the template.file event, with the same
     * C34 read-once cache every manifest hook goes through.
     *
     * @return callable|null the file's callback, null (and logged) when the
     *                       file is missing or does not return one.
     */
    private function loadTemplateFileCallback(Extension $extension, string $hookFile): ?callable
    {
        $fullPath = $extension->path() . DIRECTORY_SEPARATOR . $hookFile;

        if (!is_file($fullPath)) {
            Log::warning('Extension hook file not found', [
                'extension' => $extension->slug(),
                'event' => HookNames::TEMPLATE_FILE,
                'file' => $fullPath,
            ]);

            return null;
        }

        $loaded = self::loadHookFile($fullPath);
        if (!is_callable($loaded)) {
            Log::warning('Extension hook does not return a callable', [
                'extension' => $extension->slug(),
                'event' => HookNames::TEMPLATE_FILE,
                'file' => $fullPath,
            ]);

            return null;
        }

        return $loaded;
    }

    /**
     * The config half: resolve {name}.php inside the declared directory.
     *
     * The name gate is duplicated from Router::templateFile deliberately —
     * the name is content and content is never trusted, whichever door a
     * lookup runs through (audit finding 1 stays closed for themes too).
     *
     * @param string $templatesDir Absolute, containment-checked package directory.
     * @return callable Filter callback for HookNames::TEMPLATE_FILE.
     */
    private static function templateLookupCallback(string $templatesDir): callable
    {
        return static function (mixed $value, mixed $data) use ($templatesDir): ?string {
            // Decision 0067 R1's order inside the filter: an already
            // resolved answer — the site/ override, or a DES-07 preview
            // seed — stands. The directory half of a package answers only
            // while the chain has answered nothing; the hook-file half
            // above it stays a code door (config vs code ordering).
            if ($value !== null) {
                return null;
            }

            $name = is_array($data) ? (string) ($data['name'] ?? '') : '';
            if ($name === '' || !preg_match('/^[a-zA-Z0-9._-]+$/', $name) || strpos($name, '..') !== false) {
                return null;
            }

            $candidate = $templatesDir . '/' . $name . '.php';
            if (!is_file($candidate)) {
                return null;
            }

            return realpath($candidate) ?: null;
        };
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
}
