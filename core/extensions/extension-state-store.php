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
 *  - C19 + QUALITY-80: writes ride the atomic write seam — temp file in the
 *    target's own directory (same filesystem, unpredictable name), short
 *    writes and failed flushes refused, every failure path leaves no temp.
 *    The per-user writer used to roll a FIXED `<target>.tmp` name: fully
 *    predictable (the tripwire's uniqid scan cannot see a fixed suffix), a
 *    symlink pre-created at that name carried the write onto its target.
 *
 * The policy on top (merge semantics, multi-user fallback, activation rules)
 * stays in the manager: that code changes for activation reasons, this for
 * storage reasons.
 */
class ExtensionStateStore
{
    private string $settingsFile;
    private string $userStateFile;

    public function __construct(string $settingsFile, string $userStateFile)
    {
        $this->settingsFile = $settingsFile;
        $this->userStateFile = $userStateFile;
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
     * Save activation settings using the atomic write seam.
     *
     * The seam owns the write (QUALITY-80): temp file in the target's own
     * directory with an unpredictable name (C19), short writes and failed
     * flushes refused, and every failure path unlinks the temp. The writer
     * used to roll the shape itself and carried two holes the audit measured:
     * a write-failure branch that returned without cleaning its temp, and an
     * unguarded rename that leaked an E_WARNING when the target refused.
     *
     * @param array<string, array<string, mixed>> $settings
     */
    public function writeSettings(array $settings): void
    {
        $content = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($content === false) {
            Log::error('Failed to encode extension settings as JSON.');
            return;
        }

        if (atomicFilePutContents($this->settingsFile, $content) === false) {
            Log::error('Failed to write extension settings atomically: ' . $this->settingsFile);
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
     * Save user state to the storage file, through the atomic write seam.
     *
     * The seam, not a fixed `<target>.tmp` name (QUALITY-80): the fixed name
     * was fully predictable — the C19 tripwire scans for uniqid()
     * concatenation and cannot see a fixed suffix, so a local user could
     * pre-create the name as a symlink and the write would follow it onto
     * the target. The seam's tempnam name is unpredictable, short writes and
     * failed flushes are refused, and every failure path leaves no temp.
     *
     * @param array<string, mixed> $state User state data to persist.
     * @return bool True on success, false on failure.
     */
    public function writeUserState(array $state): bool
    {
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }

        return atomicFilePutContents($this->userStateFile, $json) !== false;
    }
}
