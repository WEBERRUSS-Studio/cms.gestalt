<?php

declare(strict_types=1);

namespace gestalt;

/**
 * ManagedMode — the installation-level structure lock (Decision 0060).
 *
 * The mode is the file `site/managed.php` (addressed through the
 * site_managed_file() helper): existence plus a truthy return means the
 * installation runs managed — structure changes happen through the operator
 * channel (cli/gestalt), not the panel. Missing, unreadable or malformed
 * means OFF plus one warning line: the mode is an accident guard, not a
 * security boundary, and a broken flag file must never take the site down.
 *
 * The flag is read per request (one is_file()) and never cached in a static —
 * a request must see the operator's latest act. The CLI is the only writer
 * (managed:on|off, atomic temp + rename); no panel write path touches the
 * file (pinned by ManagedModeTest).
 *
 * The file sits in its own core/ subdirectory because that is the shape the
 * autoloader resolves for multi-word class names (the root-level search takes
 * exact + lowercase only) — the same placement Auth carries under
 * core/security/.
 */
final class ManagedMode
{
    /**
     * Is managed mode on?
     *
     * @return bool true only when the flag file exists and returns truthy.
     */
    public static function enabled(): bool
    {
        $file = site_managed_file();

        if (!is_file($file)) {
            return false; // The normal state of every self-hosted install — silence.
        }

        if (!is_readable($file)) {
            Log::warning('Managed-mode flag is unreadable — mode off', ['file' => $file]);
            return false;
        }

        try {
            // A parse error in an included file is a Throwable since PHP 7:
            // a broken flag file is logged and ignored, never fatal.
            $flag = include $file;
        } catch (\Throwable $error) {
            Log::warning('Managed-mode flag is malformed — mode off', [
                'file' => $file,
                'error' => $error->getMessage(),
            ]);
            return false;
        }

        if ($flag) {
            return true;
        }

        // The file exists but returns nothing truthy: the CLI writes
        // `return true;` and removes the file to turn the mode off, so a
        // present-but-falsy flag is a hand-edited anomaly — the operator
        // gets one line about it.
        Log::warning('Managed-mode flag does not return true — mode off', ['file' => $file]);
        return false;
    }

    /**
     * The flag's state as a diagnosis, for the operator surfaces (doctor,
     * managed:status --json). Pure: no logging, no behaviour change — the
     * per-request path stays enabled(), whose warning lines are the runtime
     * contract (missing/malformed = off + one warning).
     *
     * @return string one of: on | absent | unreadable | malformed | falsy
     */
    public static function state(): string
    {
        $file = site_managed_file();

        if (!is_file($file)) {
            return 'absent'; // The normal state of every unmanaged install.
        }
        if (!is_readable($file)) {
            return 'unreadable';
        }
        try {
            $flag = include $file;
        } catch (\Throwable $error) {
            return 'malformed';
        }

        return $flag ? 'on' : 'falsy';
    }

    /**
     * The flag's path — the one address, through the site_managed_file()
     * helper (constant first, then SITE_DIR, then the install-root fallback).
     */
    public static function flagFile(): string
    {
        return site_managed_file();
    }

    /**
     * The preamble guard for a gated endpoint (Decision 0060's gate matrix).
     *
     * Returns immediately when the mode is off. When on, it emits the one
     * API response path (jsonApiError, Decision 0052) with a 403 and a
     * message naming managed mode — no new wire fields. It is a preamble
     * guard, not a redirect.
     */
    public static function requireOff(): void
    {
        if (!self::enabled()) {
            return;
        }

        jsonApiError(
            'This installation runs in managed mode — structure changes are made by the operator through cli/gestalt, not the panel.',
            403
        );
    }
}
