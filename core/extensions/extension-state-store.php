<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The activation-state persistence seam of the extension layer, split out of
 * `ExtensionManager` (QUALITY-08 split #2 — pure move, bodies verbatim).
 *
 * Scope: the FILE IO of the two state files — global activation settings
 * (`.settings.json` under the extensions directory) and per-user activation
 * (`.data/extension-user-state.json`). Both carry hard-won read/write shapes:
 *  - C39: an unreadable or corrupt settings file must read as "nothing
 *    activated", never throw — one SELinux-labelled file once answered every
 *    page and endpoint with a fatal;
 *  - C19: writes are atomic — temp file in the target's own directory (same
 *    filesystem, unpredictable name), then rename.
 *
 * The policy on top (merge semantics, multi-user fallback, activation rules)
 * stays in the manager: that code changes for activation reasons, this for
 * storage reasons.
 */
class ExtensionStateStore
{
    private string $settingsFile;
    private string $userStateFile;
    private string $extensionsDir;

    public function __construct(string $settingsFile, string $userStateFile, string $extensionsDir)
    {
        $this->settingsFile = $settingsFile;
        $this->userStateFile = $userStateFile;
        $this->extensionsDir = $extensionsDir;
    }

    /**
     * Load activation settings from the JSON file.
     *
     * @return array<string, array<string, mixed>>
     */
    public function readSettings(): array
    {
        if (!is_file($this->settingsFile)) {
            return [];
        }

        // C39: the read below yields false for an unreadable file, and
        // decoding a bool throws under strict types - one SELinux-labelled
        // settings file moved into the served tree took down every page and
        // every endpoint. Read "cannot read" as "nothing activated", the same
        // shape as the user-state read below.
        $content = @file_get_contents($this->settingsFile);
        if ($content === false) {
            Log::error('Failed to read extension settings file - treating every extension as not activated: ' . $this->settingsFile);
            return [];
        }

        $settings = json_decode($content, true);

        return is_array($settings) ? $settings : [];
    }

    /**
     * Save activation settings using an atomic write.
     *
     * Writes to a temporary file first, then atomically renames it
     * to the target path. This prevents corruption on crash during write.
     *
     * @param array<string, array<string, mixed>> $settings
     */
    public function writeSettings(array $settings): void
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
     * Load user state from the storage file.
     *
     * @return array<string, array<string, mixed>>
     */
    public function readUserState(): array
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
    public function writeUserState(array $state): bool
    {
        $dir = dirname($this->userStateFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }

        $tempFile = $this->userStateFile . '.tmp';
        if (@file_put_contents($tempFile, $json) === false) {
            return false;
        }

        if (@rename($tempFile, $this->userStateFile) === false) {
            @unlink($tempFile);
            return false;
        }

        return true;
    }
}
