<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Updater;

/**
 * The update:* family — the operator-side update path (Decision 0060 E5,
 * OPR-03, assessment finding F1).
 *
 * Managed mode gates the mutating update endpoints (MGD-03); these commands
 * drive the SAME applier the web updater uses (Updater::instance()), so the
 * check / apply / rollback semantics, the backup, and the migration run are
 * the ones the panel would run — on the terminal, where a managed install's
 * operator actually is. The CLI is the operator's door: it is NOT gated by
 * ManagedMode (that gate is for the panel). Two switches still apply, and
 * they are the operator's:
 *
 *   - `update.enabled` (site/config.php) — the self-update switch;
 *     applyUpdate() refuses when it is off.
 *   - a git checkout blocks self-update (Updater::selfUpdateBlockedReason) —
 *     there the operator updates with `git pull` (the vendor-free path the
 *     developer guide documents), not the signed channel.
 *
 * The trust anchor the applier verifies against is OPR-01's shape (Decision
 * 0064): the union of the code pin and the operator-owned
 * site/update-trust.php.
 */

/** update:status — where this install stands. */
class UpdateStatusCommand extends Command
{
    public function getName(): string
    {
        return 'update:status';
    }

    public function getDescription(): string
    {
        return 'Current version, update switch, blocked reason, backups';
    }

    public function execute(array $args, Console $console): int
    {
        $updater = Updater::instance();
        $enabled = (bool) config('update.enabled', false);
        $blocked = $updater->selfUpdateBlockedReason();

        $console->info('Version: ' . $updater->currentVersion() . ' (code ' . $updater->currentVersionCode() . ')');
        $console->info('update.enabled: ' . ($enabled ? 'true' : 'false'));
        $console->info('Self-update: ' . ($blocked === null ? 'available' : 'blocked — ' . $blocked));

        $backups = $updater->getBackups();
        $console->info('Backups: ' . (count($backups) > 0 ? count($backups) : 'none'));

        // UPDATE-03 / Decision 0086 — the debt is named before the act: the
        // pending ids ride the same predicate the doctor gate uses, so the
        // status line and the gate can never tell different stories.
        $migrations = DoctorChecks::migrationState(defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2));
        if ($migrations['pending'] === []) {
            $console->info('Migrations: none pending (the record matches the tree)');
        } else {
            $console->info(
                'Migrations: ' . count($migrations['pending']) . ' pending — '
                . implode(', ', $migrations['pending']) . ' (run: php cli/gestalt migrate:run)'
            );
        }

        return 0;
    }
}

/** update:check — is there a newer version, and is it reachable? */
class UpdateCheckCommand extends Command
{
    public function getName(): string
    {
        return 'update:check';
    }

    public function getDescription(): string
    {
        return 'Check the channel for a newer version';
    }

    public function execute(array $args, Console $console): int
    {
        $updater = Updater::instance();
        $result = $updater->checkForUpdates();

        // The checker distinguishes success, a newer release, and a dead
        // channel (and marks a cached fallback `stale`) — the door must keep
        // all three. An unreachable platform answering "Up to date" is the
        // exact lie the panel once shipped and fixed (OPR-13, measured
        // 2026-12-15: dead channel → "Up to date" exit 0; cached candidate
        // printed bare).
        if (!($result['success'] ?? false)) {
            $console->error(
                ($result['message'] ?? '') !== ''
                    ? $result['message']
                    : 'Unable to check for updates: the update platform did not answer.'
            );
            return 1;
        }

        $stale = (bool) ($result['stale'] ?? false);
        $staleNote = $stale ? ' [cached — the platform was not reachable]' : '';

        if (($result['update_available'] ?? false) === true) {
            $latest = $result['latest'] ?? $updater->latestVersion();
            $version = is_array($latest) ? ($latest['version'] ?? '?') : '?';
            $console->info('Update available: ' . $version . ' (current ' . $updater->currentVersion() . ').' . $staleNote);
            // The candidate stays applicable: `update:apply` re-downloads and
            // re-verifies at apply time, so a cached check does not weaken it.
            $console->info('Apply with: update:apply ' . $version);
        } else {
            $console->info('Up to date (current ' . $updater->currentVersion() . ').' . $staleNote);
        }

        return 0;
    }
}

/** update:apply <version> — run the update, migrations included. */
class UpdateApplyCommand extends Command
{
    public function getName(): string
    {
        return 'update:apply';
    }

    public function getDescription(): string
    {
        return 'Apply an update (backup → swap → migrate); needs update.enabled';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional] = self::parse($args);
        $version = $positional[0] ?? '';
        $updater = Updater::instance();

        if ($version === '') {
            $console->error('Usage: update:apply <version>. Run update:check to see what is available.');
            return 1;
        }

        // The operator's switches, the same ones the applier enforces — the
        // CLI surfaces the reason instead of letting the applier refuse it.
        $blocked = $updater->selfUpdateBlockedReason();
        if ($blocked !== null) {
            $console->error('Self-update is blocked: ' . $blocked);
            return 1;
        }

        // The applier applies staged bytes; fetching them is this door's job
        // (measured on the REL-03 rehearsal: a fresh install answered
        // "Download it first" — and no other door hands the operator one).
        // downloadUpdate re-checks the channel, fetches over the signed URL,
        // and runs ArtifactVerifier before a byte is trusted.
        $download = $updater->downloadUpdate($version);
        if (!($download['success'] ?? false)) {
            $console->error('Download failed: ' . ($download['message'] ?? 'unknown'));
            return 1;
        }
        $console->info($download['message'] ?? ('Downloaded ' . $version . '.'));

        $result = $updater->applyUpdate($version);
        if (!($result['success'] ?? false)) {
            $console->error('Update failed: ' . ($result['message'] ?? 'unknown'));
            return 1;
        }

        $console->info($result['message'] ?? ('Updated to ' . $version . '.'));
        $migrations = $result['migrations'] ?? null;
        if (is_array($migrations) && ($migrations['message'] ?? '') !== '') {
            $console->info('Migrations: ' . $migrations['message']);
        }
        return 0;
    }
}

/** update:rollback [version] — restore the latest backup. */
class UpdateRollbackCommand extends Command
{
    public function getName(): string
    {
        return 'update:rollback';
    }

    public function getDescription(): string
    {
        return 'Roll back to the latest backup';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional] = self::parse($args);
        $version = $positional[0] ?? '';
        $updater = Updater::instance();

        $result = $updater->rollback($version);
        if (!($result['success'] ?? false)) {
            $console->error('Rollback failed: ' . ($result['message'] ?? 'unknown'));
            return 1;
        }
        $console->info($result['message'] ?? 'Rolled back.');
        return 0;
    }
}
