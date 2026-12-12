<?php

declare(strict_types=1);

namespace PasswordGate;

/**
 * password — gate state engine (GODFILE-20).
 *
 * The state domain of the gate engine: the boot wiring, the test override,
 * the merged config accessor and the machine-local persisted state (the
 * runtime config file). Split out of Gate (948 lines) verbatim — the
 * declared rewrites are the complete change set: self::RUNTIME_CONFIG_FILE
 * resolves through the Gate facade, which keeps the constants. Gate is the
 * public API; this class is its state + config implementation.
 *
 * The name avoids "config" in the FILE name on purpose: the site-config
 * isolation gate (SiteConfigIsolationTest) refuses any line that names a
 * config path by hand, and "gate-config.php" would trip it as a substring —
 * a false positive the allowlist must not carry.
 */
final class GateState
{
    private static ?string $extensionDir = null;
    private static ?array $configOverride = null;
    private static ?array $configMemo = null;

    /**
     * Wire the engine to this installation. Idempotent.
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
    }

    // ── Config ─────────────────────────────────────────────────────────────

    /**
     * Merged config: extension defaults < extensions/password/config.json
     * (committed defaults) < extensions/password/runtime/config.json
     * (machine-local persisted state) < site config section extensions.password.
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

        $merged = function_exists('\password_gate_defaults') ? \password_gate_defaults() : [];
        $merged = \array_replace_recursive($merged, self::fileConfig());
        $merged = \array_replace_recursive($merged, self::runtimeConfig());

        if (function_exists('config')) {
            $site = \config('extensions.password', []);
            if (is_array($site)) {
                $merged = \array_replace_recursive($merged, $site);
            }
        }

        return self::$configMemo = $merged;
    }

    /**
     * Read the committed config from extensions/password/config.json. Kept
     * readable for backwards compatibility: an install that still carries
     * state in this file keeps working until its next save moves the state
     * into the runtime file.
     *
     * @return array<string, mixed>
     */
    public static function fileConfig(): array
    {
        if (self::$extensionDir === null) {
            return [];
        }

        $file = self::$extensionDir . '/config.json';
        if (!is_file($file)) {
            return [];
        }

        $json = @file_get_contents($file);
        if ($json === false) {
            return [];
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        return $decoded;
    }

    /**
     * Read the machine-local persisted state from
     * extensions/password/runtime/config.json (gitignored).
     *
     * @return array<string, mixed>
     */
    public static function runtimeConfig(): array
    {
        if (self::$extensionDir === null) {
            return [];
        }

        $file = self::$extensionDir . '/' . Gate::RUNTIME_CONFIG_FILE;
        if (!is_file($file)) {
            return [];
        }

        $json = @file_get_contents($file);
        if ($json === false) {
            return [];
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        return $decoded;
    }

    /**
     * Persist the settings as machine-local state: create the runtime
     * directory if needed, write to a temp file in it, fsync, rename over
     * runtime/config.json. The committed config.json is never touched, so a
     * saved password never shows up as a repository change.
     *
     * @param array<string, mixed> $settings
     * @return array{ok: bool, message?: string}
     */
    public static function saveConfig(array $settings): array
    {
        if (self::$extensionDir === null) {
            return ['ok' => false, 'message' => 'Extension is not booted.'];
        }

        $file = self::$extensionDir . '/' . Gate::RUNTIME_CONFIG_FILE;
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return ['ok' => false, 'message' => 'Could not create ' . basename($dir) . '.'];
        }

        $tmp = $file . '.tmp';

        $json = json_encode(
            $settings,
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE
        );
        if ($json === false) {
            return ['ok' => false, 'message' => 'Config is not JSON-serializable.'];
        }

        $handle = @fopen($tmp, 'c+');
        if ($handle === false) {
            return ['ok' => false, 'message' => 'Could not write ' . basename($file) . '.'];
        }

        $written = @fwrite($handle, $json);
        if ($written === false || $written !== strlen($json)) {
            @fclose($handle);
            @unlink($tmp);
            return ['ok' => false, 'message' => 'Could not write ' . basename($file) . '.'];
        }

        fflush($handle);
        @fsync($handle);
        fclose($handle);

        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return ['ok' => false, 'message' => 'Could not finalize ' . basename($file) . '.'];
        }

        self::$configMemo = null;
        return ['ok' => true];
    }

    /**
     * Apply a settings form submission: sanitize via the extension's
     * password_gate_apply_form(), persist, report which keys changed.
     *
     * @param array<string, mixed> $raw
     * @return array{ok: bool, config: array<string, mixed>, changed: string[], errors: string[]}
     */
    public static function updateConfig(array $raw): array
    {
        [$clean, $errors] = \password_gate_apply_form($raw, self::config());

        if ($errors !== []) {
            return [
                'ok' => false,
                'config' => self::config(),
                'changed' => [],
                'errors' => $errors,
            ];
        }

        $before = self::config();
        $saved = self::saveConfig($clean);
        if (!$saved['ok']) {
            return [
                'ok' => false,
                'config' => self::config(),
                'changed' => [],
                'errors' => [$saved['message'] ?? 'Could not save config.'],
            ];
        }

        $changed = [];
        foreach (array_keys($clean) as $key) {
            if (!array_key_exists($key, $before) || $before[$key] !== $clean[$key]) {
                $changed[] = (string) $key;
            }
        }

        return [
            'ok' => true,
            'config' => self::config(),
            'changed' => $changed,
            'errors' => [],
        ];
    }
}
