<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Update Manager
 *
 * Handles CMS version checking, update downloading, and applying.
 * Provides safe update operations with backup and rollback support.
 */
class Updater
{
    /**
     * Singleton instance.
     *
     * @var self|null
     */
    private static ?self $instance = null;


    /** How far above an installation a tracking repository may sit and still count. */
    private const GIT_ROOT_MAX_HOPS = 4;


    /**
     * Update log file path.
     *
     * @var string
     */
    private string $logFile;


    /**
     * Private constructor - use instance() to access.
     */
    private function __construct()
    {
        $this->logFile = defined('BASE_PATH')
            ? BASE_PATH . DIRECTORY_SEPARATOR . '.logs' . DIRECTORY_SEPARATOR . 'updates.json'
            : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.logs' . DIRECTORY_SEPARATOR . 'updates.json';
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
     * The update checker (QUALITY-08 split #6). Stateless, built per call —
     * the same shape as the other layer seams: a cached collaborator could
     * carry a stale world, and the construction is free.
     */
    private function checker(): \gestalt\UpdateChecker
    {
        return new \gestalt\UpdateChecker();
    }

    /**
     * The apply-side collaborator, built per call (split 5's shape): the
     * manager, the backup store and the log travel with it.
     */
    private function applier(): UpdateApplier
    {
        return new UpdateApplier(
            $this,
            new UpdateBackup(),
            fn (string $version, string $status, int $files = 0) => $this->logUpdate($version, $status, $files)
        );
    }

    /**
     * The backup store (QUALITY-08 split #7). Stateless, built per call —
     * the same shape as the other layer seams.
     */
    private function backup(): \gestalt\UpdateBackup
    {
        return new \gestalt\UpdateBackup();
    }

    /**
     * Get the current CMS version string.
     * The check side lives in UpdateChecker (QUALITY-08 split #6); the name
     * stays — every update call site reads through here.
     */
    public function currentVersion(): string
    {
        return $this->checker()->currentVersion();
    }

    /**
     * Get the current CMS version code.
     */
    public function currentVersionCode(): int
    {
        return defined('GESTALT_VERSION_CODE') ? GESTALT_VERSION_CODE : 0;
    }

    /**
     * Ask the release platform which release this installation's channel offers.
     * The check side lives in UpdateChecker (QUALITY-08 split #6); the name
     * stays — every update call site reads through here.
     *
     * The answer is cached for CACHE_TTL: the panel checks on every open, and
     * the platform rate-limits per caller.
     *
     * @return array{
     *     success: bool,
     *     current_version: string,
     *     latest_version: string|null,
     *     update_available: bool,
     *     channel: string,
     *     release_id: string|null,
     *     artifact_id: string|null,
     *     filename: string|null,
     *     sha256: string|null,
     *     signing_key_id: string|null,
     *     requirements: array<string, string>,
     *     release_notes: array<int, string>,
     *     published_at: string|null,
     *     last_checked: string|null,
     *     stale: bool,
     *     message: string
     * }
     */
    public function checkForUpdates(): array
    {
        return $this->checker()->checkForUpdates();
    }


    /**
     * Check for updates with a longer cache TTL for notification purposes.
     * The check side lives in UpdateChecker (QUALITY-08 split #6); the name
     * stays — every update call site reads through here.
     *
     * Uses a separate cache key to avoid polluting the short-lived manifest cache.
     * This is ideal for login/panel-open checks where checking every 6 hours is sufficient.
     *
     * @param int $ttl Cache time-to-live in seconds (default: 6 hours).
     * @return array{
     *     success: bool,
     *     current_version: string,
     *     latest_version: string|null,
     *     update_available: bool,
     *     last_checked: string|null
     * }
     */
    public function checkForUpdatesCached(int $ttl = 21600): array
    {
        return $this->checker()->checkForUpdatesCached($ttl);
    }

    /**
     * Check if an update is available.
     * The check side lives in UpdateChecker (QUALITY-08 split #6); the name
     * stays — every update call site reads through here.
     */
    public function hasUpdateAvailable(): bool
    {
        return $this->checker()->hasUpdateAvailable();
    }

    /**
     * Get the latest version info.
     * The check side lives in UpdateChecker (QUALITY-08 split #6); the name
     * stays — every update call site reads through here.
     *
     * @return array|null
     */
    public function latestVersion(): ?array
    {
        return $this->checker()->latestVersion();
    }

    /**
     * Why self-updating is blocked for this installation — or null if allowed.
     *
     * Two independent guards (checking for updates stays allowed either way):
     * 1. Git checkouts (development, git-based deploys) must never be
     *    overwritten by the self-updater — release ZIPs contain no .git
     *    directory (bin/build-release.sh uses an explicit include list),
     *    so this only ever triggers on checkouts. A checkout counts whether
     *    `.git` sits **on** the installation or on a directory above it that
     *    tracks it: a project that ships the core as a committed subdirectory
     *    (weberruss.studio/www) is a git-based deploy, and a self-updater
     *    there would overwrite files the repository owns.
     * 2. Self-update is **opt-in**: it applies only when
     *    `'update' => ['enabled' => true]` is set in site/config.php. The
     *    default is disabled, because a self-updater that rewrites a live
     *    site must be a deliberate decision, not a shipped default (see
     *    .agents/decisions/0007-update-manifest-signing-required.md).
     *    Checking for updates stays available either way.
     *
     * @param string|null $basePath Override for testing (defaults to BASE_PATH).
     * @param bool|null $enabled Override for testing (defaults to config).
     */
    public function selfUpdateBlockedReason(?string $basePath = null, ?bool $enabled = null): ?string
    {
        $basePath = $basePath ?? (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2));
        $enabled = $enabled ?? (bool) config('update.enabled', false);

        $gitRoot = $this->gitRootOf($basePath);
        if ($gitRoot !== null) {
            $own = rtrim((string) realpath($basePath), '/');
            $where = $gitRoot === $own ? '' : ' (tracked by the repository at ' . $gitRoot . ')';

            return 'This installation is a git checkout' . $where
                . ' — update it with "git pull" instead of the self-updater.';
        }
        if (!$enabled) {
            return 'Self-update is disabled — set update.enabled = true in site/config.php to enable it.';
        }
        return null;
    }

    /**
     * The repository that tracks this installation, or null when nothing above
     * it is a git working tree.
     *
     * A worktree's .git is a file ("gitdir: ..."), not a directory — both forms
     * count. The walk is bounded (self::GIT_ROOT_MAX_HOPS above the installation)
     * on purpose: it answers "is this directory under version control", not
     * "does this machine have a repository somewhere".
     */
    private function gitRootOf(string $basePath): ?string
    {
        $dir = realpath($basePath);
        if ($dir === false) {
            return null;
        }

        for ($hop = 0; $hop <= self::GIT_ROOT_MAX_HOPS; $hop++) {
            if (is_dir($dir . '/.git') || is_file($dir . '/.git')) {
                return $dir;
            }

            $parent = dirname($dir);
            if ($parent === $dir) {
                break; // filesystem root
            }
            $dir = $parent;
        }

        return null;
    }

    /**
     * Download an update package.
     *
     * The mechanics live in UpdateApplier (QUALITY-08 — the apply side); the
     * name stays — every download call site reads through here.
     *
     * @param string $version Version to download.
     * @return array{success: bool, message: string, path?: string}
     */
    public function downloadUpdate(string $version): array
    {
        return $this->applier()->downloadUpdate($version);
    }

    /**
     * Apply a downloaded update using atomic staging.
     *
     * The process works in three phases:
     * 1. Extract the ZIP into a staging directory (non-destructive)
     * 2. Atomically swap staged files into place using rename()
     * 3. On failure at any point, clean up staging and roll back from backup
     *
     * Creates a backup before applying.
     *
     * The mechanics live in UpdateApplier (QUALITY-08 — the apply side); the
     * name stays — every apply call site reads through here.
     *
     * @param string $version Version to apply.
     * @return array{success: bool, message: string, backup?: string}
     */
    public function applyUpdate(string $version): array
    {
        return $this->applier()->applyUpdate($version);
    }

    /**
     * Restore from a backup.
     * The backup tree ops live in UpdateBackup (QUALITY-08 split #7); the
     * name stays — every backup call site reads through here.
     *
     * @param string $backupPath Path to the backup directory.
     * @return bool
     */
    public function restoreBackup(string $backupPath): bool
    {
        return $this->backup()->restoreBackup($backupPath);
    }

    /**
     * Rollback to a previous version using the latest backup.
     *
     * @param string $version Version to rollback to.
     * @return array{success: bool, message: string}
     */
    public function rollback(string $version): array
    {
        $backupDir = $this->backup()->directory();

        if (!is_dir($backupDir)) {
            return ['success' => false, 'message' => 'No backups found.'];
        }

        // Find the latest backup
        $backups = glob($backupDir . DIRECTORY_SEPARATOR . 'backup_*');
        if (empty($backups)) {
            return ['success' => false, 'message' => 'No backups available for rollback.'];
        }

        // Sort by name (timestamp) descending
        rsort($backups);
        $latestBackup = $backups[0];

        $success = $this->restoreBackup($latestBackup);

        if ($success) {
            $this->logUpdate($version, 'rollback');
            return ['success' => true, 'message' => 'Rolled back successfully.'];
        }

        return ['success' => false, 'message' => 'Rollback failed.'];
    }

    /**
     * Get the update history log.
     *
     * @return array<int, array{version: string, status: string, files?: int, timestamp: string}>
     */
    public function getUpdateLog(): array
    {
        if (!is_file($this->logFile)) {
            return [];
        }

        $content = file_get_contents($this->logFile);
        $log = json_decode($content, true);

        return is_array($log) ? $log : [];
    }

    /**
     * Log an update event.
     *
     * @param string $version Version that was updated.
     * @param string $status Status: success, failed, rollback.
     * @param int $files Number of files updated.
     */
    private function logUpdate(string $version, string $status, int $files = 0): void
    {
        $log = $this->getUpdateLog();

        $log[] = [
            'version' => $version,
            'status' => $status,
            'files' => $files,
            'timestamp' => date('c'),
        ];

        // Keep only last 50 entries
        if (count($log) > 50) {
            $log = array_slice($log, -50);
        }

        // Ensure log directory exists
        $logDir = dirname($this->logFile);
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        file_put_contents(
            $this->logFile,
            json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }


    /**
     * Get available backups for rollback.
     * The backup tree ops live in UpdateBackup (QUALITY-08 split #7); the
     * name stays — every backup call site reads through here.
     *
     * @return array<int, string>
     */
    public function getBackups(): array
    {
        return $this->backup()->getBackups();
    }

    /**
     * Check if a file path in the update ZIP belongs to user-owned data.
     *
     * User-owned files must never be overwritten by an update package, as they
     * contain content, uploads, and live configuration that would cause data loss.
     *
     * Public on purpose: this is the one predicate that says what belongs to an
     * installation rather than to the software, and the release build is supposed
     * to agree with it — a package that carries installation state does not just
     * waste bytes, it replaces the live install's state on every update.
     *
     * @param string $filename Normalized filename from the ZIP archive.
     * @return bool True if the file is user-owned and should be skipped.
     *
     * The mechanics live in UpdateApplier (QUALITY-08 — the
     * apply side); the name stays — every call site reads
     * through here.
     */
    public function isUserOwnedFile(string $filename): bool
    {
        return $this->applier()->isUserOwnedFile($filename);
    }
}
