<?php

declare(strict_types=1);

namespace ProtectedMedia;

/**
 * protected-media — token state (MEDIA-03).
 *
 * The storage domain of the token service: the boot wiring, the config
 * accessor + settings gate, the runtime tree (with the guard that travels
 * with it — the C23 lesson), the signing key file (Preview's custody order:
 * touch → chmod 0600 → write, tightened on read) and the audience store
 * (hashes only, written atomically).
 *
 * Split from the service facade (TokenService) the way the password gate
 * splits GateState from Gate: this class is where bytes land, the facade is
 * the pure decisions. Every method here is the single path to the runtime
 * tree — nothing else json_decodes or touches a key.
 */
final class TokenState
{
    /** Audience TTL ceiling: a year. The config cap sits below it. */
    public const AUDIENCE_TTL_CEILING = 31536000;

    /** Audience TTL floor: one minute — the file-link floor, one vocabulary. */
    public const AUDIENCE_TTL_MIN = 60;

    private static ?string $extensionDir = null;
    private static ?string $runtimeDirOverride = null;
    private static ?array $configOverride = null;
    private static ?array $configMemo = null;

    /**
     * Wire the service to this installation. Idempotent.
     *
     * @param string $extensionDir Absolute path of the extension directory
     * @return void
     */
    public static function boot(string $extensionDir): void
    {
        if (self::$extensionDir === null) {
            self::$extensionDir = rtrim($extensionDir, '/');
        }
    }

    /**
     * Clear every memo. Tests only.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$extensionDir = null;
        self::$runtimeDirOverride = null;
        self::$configOverride = null;
        self::$configMemo = null;
    }

    /**
     * Replace the merged config wholesale. Tests only.
     *
     * @param array<string, mixed>|null $config
     * @return void
     */
    public static function useConfigForTests(?array $config): void
    {
        self::$configOverride = $config;
        self::$configMemo = null;
    }

    /**
     * Point every runtime write at a scratch directory. Tests only — a test
     * must never write into the live tree (house isolation rule).
     *
     * @return void
     */
    public static function useRuntimeDirForTests(?string $dir): void
    {
        self::$runtimeDirOverride = $dir;
        self::$configMemo = null;
    }

    // ── Config ──────────────────────────────────────────────────────────────

    /**
     * The runtime tree: extensionDir/runtime in production, the test
     * override when one is set.
     *
     * @return string
     */
    public static function runtimeDir(): string
    {
        if (self::$runtimeDirOverride !== null) {
            return rtrim(self::$runtimeDirOverride, '/');
        }

        return (self::$extensionDir ?? '') . '/runtime';
    }

    /**
     * Merged config: defaults < extensions/protected-media/config.json
     * (committed, portable) < runtime/config.json (machine-local) < site
     * config section extensions.protected-media.
     *
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        if (self::$configOverride !== null) {
            return self::$configOverride;
        }
        if (self::$configMemo !== null) {
            return self::$configMemo;
        }

        $merged = function_exists('\protected_media_defaults') ? \protected_media_defaults() : [];
        $merged = \array_replace_recursive($merged, self::fileConfig());
        $merged = \array_replace_recursive($merged, self::runtimeConfig());

        if (function_exists('config')) {
            $site = \config('extensions.protected-media', []);
            if (is_array($site)) {
                $merged = \array_replace_recursive($merged, $site);
            }
        }

        return self::$configMemo = $merged;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fileConfig(): array
    {
        if (self::$extensionDir === null) {
            return [];
        }

        return self::readJson(self::$extensionDir . '/config.json');
    }

    /**
     * @return array<string, mixed>
     */
    public static function runtimeConfig(): array
    {
        return self::readJson(self::runtimeDir() . '/config.json');
    }

    /**
     * Persist validated settings as machine-local state: atomic write
     * (temp file, fsync, rename) into the runtime tree. The committed
     * config.json is never touched — per-site values never become a
     * repository change.
     *
     * @param array<string, mixed> $settings
     * @return array{ok: bool, message?: string}
     */
    public static function saveConfig(array $settings): array
    {
        $dir = self::runtimeDir();
        if (!self::ensureRuntime()['ok']) {
            return ['ok' => false, 'message' => 'Could not prepare the runtime tree.'];
        }

        $json = json_encode(
            $settings,
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE
        );
        if ($json === false) {
            return ['ok' => false, 'message' => 'Settings are not JSON-serializable.'];
        }

        $written = self::atomicWrite($dir . '/config.json', $json);
        if ($written !== true) {
            return ['ok' => false, 'message' => $written];
        }

        self::$configMemo = null;
        return ['ok' => true];
    }

    /**
     * The settings gate: one validator for every write path (panel, API,
     * CLI). Types and ranges checked here; the spec's bounds (link_ttl
     * 60 s … 7 d) are the contract, not a suggestion.
     *
     * @param array<string, mixed> $raw
     * @return array{ok: bool, errors?: list<string>}
     */
    public static function updateConfig(array $raw): array
    {
        $errors = [];
        $patch = [];

        if (\array_key_exists('protected_dirs', $raw)) {
            $value = self::sanitizeDirs($raw['protected_dirs']);
            if (is_string($value)) {
                $errors[] = $value;
            } else {
                $patch['protected_dirs'] = $value;
            }
        }

        if (\array_key_exists('auth_mode', $raw)) {
            $value = (string) $raw['auth_mode'];
            if (!in_array($value, [TokenService::MODE_SIGNED, TokenService::MODE_SESSION, TokenService::MODE_EITHER], true)) {
                $errors[] = 'auth_mode must be signed, session or either';
            } else {
                $patch['auth_mode'] = $value;
            }
        }

        foreach (['link_ttl' => TokenService::TTL_MIN, 'audience_ttl_max' => 60] as $key => $floor) {
            if (!\array_key_exists($key, $raw)) {
                continue;
            }
            $value = $raw[$key];
            $ceiling = $key === 'link_ttl' ? TokenService::TTL_MAX : TokenState::AUDIENCE_TTL_CEILING;
            if ((!is_int($value) && !ctype_digit((string) $value)) || (int) $value < $floor || (int) $value > $ceiling) {
                $errors[] = $key . ' must be an integer between ' . $floor . ' and ' . $ceiling;
            } else {
                $patch[$key] = (int) $value;
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $saved = self::saveConfig($patch);
        if (!$saved['ok']) {
            return ['ok' => false, 'errors' => [(string) ($saved['message'] ?? 'save failed')]];
        }

        return ['ok' => true];
    }

    /**
     * Directory entries: non-empty strings relative to the uploads root,
     * no traversal segments, no leading slash. This row (MEDIA-05) widens
     * the gate: an entry must live under the protected root (`protected` or
     * `protected/...`) — the endpoint's root is uploads/protected/, so an
     * entry outside it could never be served and would mint dead links.
     *
     * @param mixed $raw
     * @return list<string>|string an error string when invalid
     */
    private static function sanitizeDirs(mixed $raw): array|string
    {
        if (!is_array($raw)) {
            return 'protected_dirs must be a list of directories';
        }

        $dirs = [];
        foreach ($raw as $entry) {
            if (!is_string($entry)) {
                return 'protected_dirs entries must be strings';
            }
            $entry = rtrim(trim($entry), '/');
            if ($entry === '' || str_contains($entry, '..') || str_starts_with($entry, '/')) {
                return 'protected_dirs entries must be non-empty relative paths without ".."';
            }
            if ($entry !== 'protected' && !str_starts_with($entry, 'protected/')) {
                return 'protected_dirs entries must live under the protected root (protected/...)';
            }
            $dirs[] = $entry;
        }

        return $dirs;
    }

    // ── Runtime tree + the travelling guard ─────────────────────────────────

    /**
     * Create the runtime tree and drop the deny guard into it when it is
     * missing. The guard travels with the tree (the C23 lesson): the shipped
     * configs deny every package's runtime/ as defense in depth, but on
     * Apache a parent guard is not final — the tree carries its own.
     *
     * @return array{ok: bool, message?: string}
     */
    public static function ensureRuntime(): array
    {
        $dir = self::runtimeDir();
        if ($dir === '/runtime' || $dir === '') {
            return ['ok' => false, 'message' => 'Extension is not booted.'];
        }

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return ['ok' => false, 'message' => 'Could not create the runtime tree.'];
        }

        $guard = $dir . '/.htaccess';
        if (is_file($guard)) {
            return ['ok' => true];
        }

        $content = "# protected-media runtime state — signing key, audience hashes, settings.\n"
            . "# Written by the extension at first use (the C23 lesson: the guard travels).\n"
            . "Require all denied\n";
        if (@file_put_contents($guard, $content) === false) {
            return ['ok' => false, 'message' => 'Could not write the runtime guard.'];
        }

        return ['ok' => true];
    }

    // ── Signing key ─────────────────────────────────────────────────────────

    /**
     * The signing key: 32 random bytes, hex, mode 0600 — the Preview
     * custody order (touch → chmod → write, tightened on read). Generated on
     * first use; never logged, never exported, never a content field.
     *
     * @return string|null null when the key cannot be stored (fail closed —
     *                      a signature with an unpersisted key would verify
     *                      against nothing)
     */
    public static function signingKey(): ?string
    {
        $file = self::runtimeDir() . '/signing.key';

        // No unprotected read: the API error handler turns warnings into
        // 500s (the Preview lesson). A CLI-created key can be unreadable
        // for the web user — then it is regenerated, not trusted.
        if (is_file($file) && is_readable($file)) {
            $key = @file_get_contents($file);
            if (is_string($key) && strlen($key) >= 32) {
                self::tightenMode($file);

                return $key;
            }
        }

        if (!self::ensureRuntime()['ok']) {
            return null;
        }

        $key = bin2hex(random_bytes(32));
        // Mode BEFORE the write: between write and chmod the file would sit
        // briefly at umask rights inside the denied tree.
        if (!is_file($file)) {
            @touch($file);
        }
        @chmod($file, 0600);
        if (@file_put_contents($file, $key, \LOCK_EX) === false) {
            return null;
        }
        self::tightenMode($file);

        return $key;
    }

    /**
     * Rotation is the documented operator act: the old key dies, every
     * outstanding signed URL dies with it. Stated, not hidden.
     *
     * @return array{ok: bool, message?: string}
     */
    public static function rotateKey(): array
    {
        $file = self::runtimeDir() . '/signing.key';
        if (is_file($file) && !@unlink($file)) {
            return ['ok' => false, 'message' => 'Could not remove the old key.'];
        }

        return self::signingKey() === null
            ? ['ok' => false, 'message' => 'Could not store the new key.']
            : ['ok' => true];
    }

    private static function tightenMode(string $file): void
    {
        $perms = @fileperms($file);
        if ($perms !== false && ($perms & 0777) !== 0600) {
            @chmod($file, 0600);
        }
    }

    // ── Audience store ──────────────────────────────────────────────────────

    /**
     * The audience store as read. readJson guarantees an array; malformed
     * records are refused at use (verifyAudienceToken/listAudiences access
     * defensively), never at read.
     *
     * @return array<string, mixed>
     */
    public static function audienceStore(): array
    {
        return self::readJson(self::runtimeDir() . '/audiences.json');
    }

    /**
     * @param array<string, array<string, mixed>> $store
     * @return true|string true on success, the error message otherwise
     */
    public static function saveAudiences(array $store): bool|string
    {
        if (!self::ensureRuntime()['ok']) {
            return 'Could not prepare the runtime tree.';
        }

        $json = json_encode(
            $store,
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE
        );
        if ($json === false) {
            return 'Audience store is not JSON-serializable.';
        }

        return self::atomicWrite(self::runtimeDir() . '/audiences.json', $json);
    }

    // ── Small IO helpers ────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private static function readJson(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        $json = @file_get_contents($file);
        if ($json === false) {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Atomic write: temp file in the same directory, fsync, rename over.
     *
     * @return true|string true on success, the error message otherwise
     */
    private static function atomicWrite(string $file, string $json): bool|string
    {
        $tmp = $file . '.tmp';
        $handle = @fopen($tmp, 'c+');
        if ($handle === false) {
            return 'Could not write ' . basename($file) . '.';
        }

        $written = @fwrite($handle, $json);
        if ($written === false || $written !== strlen($json)) {
            @fclose($handle);
            @unlink($tmp);

            return 'Could not write ' . basename($file) . '.';
        }

        fflush($handle);
        @fsync($handle);
        fclose($handle);

        if (!@rename($tmp, $file)) {
            @unlink($tmp);

            return 'Could not finalize ' . basename($file) . '.';
        }

        self::$configMemo = null;

        return true;
    }
}