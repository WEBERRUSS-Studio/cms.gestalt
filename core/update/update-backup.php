<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The backup seam of the update layer, split out of `Updater`
 * (QUALITY-08 split #7 — pure move, bodies verbatim).
 *
 * Scope: everything that snapshots and restores the software tree — the
 * backup layout (what a backup carries), the restore walk, the backup list
 * the panel reads, and the recursive copy they share. The backup directory
 * is derived here, exactly where `Updater` derived it before (same
 * BASE_PATH/.backups, same fallback); the manager keeps the public names —
 * restoreBackup/getBackups — and delegates to a store instance, the same
 * shape as the other layer seams. createBackup was the apply side's door
 * and left with it: UpdateApplier owns the store (QUALITY-08 apply-side
 * cut — the manager's private delegator lost its only caller).
 *
 * What stays in `Updater` and why: `rollback` (it joins the backup with the
 * update LOG, a different reason to change), `logUpdate`/`getUpdateLog`
 * (the log), and the apply side (`applyUpdate`/`downloadUpdate` — they call
 * into this seam through the manager's names, unchanged).
 */
class UpdateBackup
{

    /**
     * Backup directory.
     *
     * @var string
     */
    private string $backupDir;

    /**
     * The store is a collaborator, built per call by the manager — the
     * directory derivation moved here with the code that uses it.
     */
    public function __construct()
    {
        $this->backupDir = defined('BASE_PATH')
            ? BASE_PATH . DIRECTORY_SEPARATOR . '.backups'
            : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.backups';
    }

    /**
     * The backup directory. The rollback guard in `Updater` reads it — the
     * guard distinguishes "no backups directory" from "directory exists but
     * holds no backups", and both answers are pinned (the behaviour net).
     */
    public function directory(): string
    {
        return $this->backupDir;
    }

    /**
     * Create a backup of the current installation.
     *
     * @return string|false Path to backup or false on failure.
     */
    public function createBackup(): string|false
    {
        if (!is_dir($this->backupDir)) {
            @mkdir($this->backupDir, 0755, true);
        }

        $timestamp = date('Y-m-d_H-i-s');
        $backupPath = $this->backupDir . DIRECTORY_SEPARATOR . "backup_$timestamp";

        if (!is_dir($backupPath)) {
            @mkdir($backupPath, 0755, true);
        }

        $baseDir = defined('BASE_PATH') ? BASE_PATH : __DIR__ . DIRECTORY_SEPARATOR . '..';

        // Validate base directory
        if (!is_dir($baseDir)) {
            return false;
        }

        // Backup core files (exclude .backups directory)
        $dirsToBackup = ['core', 'api', 'panel', 'site'];
        foreach ($dirsToBackup as $dir) {
            $sourceDir = $baseDir . DIRECTORY_SEPARATOR . $dir;
            $targetDir = $backupPath . DIRECTORY_SEPARATOR . $dir;

            if (is_dir($sourceDir)) {
                $this->copyDirectory($sourceDir, $targetDir, [$this->backupDir]);
            }
        }

        // The single files a swap rewrites outside the directories above:
        // the config, the version marker, and — since SEC-13 — the root files
        // a release also swaps. A rollback must restore the WHOLE swap: a
        // failure after the root swap used to put old directories back under
        // new root files, a version mix nobody chose. (What deliberately
        // stays out: user content under content/ and uploads/, and the
        // markdown docs a release may also carry — the posture is recorded
        // with the decision that closed the finding.)
        $this->copyNamedFiles($baseDir, $backupPath, [
            'site' . DIRECTORY_SEPARATOR . 'config.php',
            'core' . DIRECTORY_SEPARATOR . 'version.php',
            'index.php',
            '.htaccess',
            'nginx.conf',
            'composer.json',
        ]);

        return is_dir($backupPath) ? $backupPath : false;
    }

    /**
     * Copy the named install-relative files into the backup, creating parent
     * directories as needed. Absent files are skipped — a backup of an
     * install without, say, nginx.conf is still a complete backup of it.
     *
     * @param list<string> $relativePaths
     */
    private function copyNamedFiles(string $baseDir, string $backupPath, array $relativePaths): void
    {
        foreach ($relativePaths as $relative) {
            $source = $baseDir . DIRECTORY_SEPARATOR . $relative;
            if (!is_file($source)) {
                continue;
            }
            $target = $backupPath . DIRECTORY_SEPARATOR . $relative;
            $targetDir = dirname($target);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }
            copy($source, $target);
        }
    }

    /**
     * Restore from a backup.
     *
     * @param string $backupPath Path to the backup directory.
     * @return bool
     */
    public function restoreBackup(string $backupPath): bool
    {
        if (!is_dir($backupPath)) {
            return false;
        }

        $baseDir = defined('BASE_PATH') ? BASE_PATH : __DIR__ . DIRECTORY_SEPARATOR . '..';

        // Restore core files
        $dirsToRestore = ['core', 'api', 'panel', 'site'];
        foreach ($dirsToRestore as $dir) {
            $sourceDir = $backupPath . DIRECTORY_SEPARATOR . $dir;
            $targetDir = $baseDir . DIRECTORY_SEPARATOR . $dir;

            if (is_dir($sourceDir)) {
                $this->copyDirectory($sourceDir, $targetDir);
            }
        }

        // SEC-13: the single files the backup took at its root (the release
        // swaps them too) come back the same way. The backup directory is the
        // source of truth — whatever it carries at the top level is what a
        // complete restore puts back, so the restore can never lag the scope.
        foreach ((array) scandir($backupPath) as $entry) {
            $source = $backupPath . DIRECTORY_SEPARATOR . $entry;
            if ($entry === '.' || $entry === '..' || !is_file($source)) {
                continue;
            }
            copy($source, $baseDir . DIRECTORY_SEPARATOR . $entry);
        }

        // Clear cache
        cache()->flush();

        return true;
    }

    /**
     * Get available backups for rollback.
     *
     * @return array<int, string>
     */
    public function getBackups(): array
    {
        if (!is_dir($this->backupDir)) {
            return [];
        }

        $backups = glob($this->backupDir . DIRECTORY_SEPARATOR . 'backup_*');
        rsort($backups);

        return $backups;
    }

    /**
     * Copy a directory recursively.
     *
     * @param string $source Source directory.
     * @param string $dest Destination directory.
     * @param array $excludeDirs Directories to exclude (absolute paths).
     */
    private function copyDirectory(string $source, string $dest, array $excludeDirs = []): void
    {
        // Check if source is in excluded directories
        $realSource = realpath($source);
        foreach ($excludeDirs as $excludeDir) {
            $realExclude = realpath($excludeDir);
            if ($realSource !== false && $realExclude !== false && strpos($realSource, $realExclude) === 0) {
                return; // Skip excluded directory
            }
        }

        if (!is_dir($dest)) {
            @mkdir($dest, 0755, true);
        }

        $dir = opendir($source);
        if ($dir === false) return;

        while (false !== ($entry = readdir($dir))) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $srcPath = $source . DIRECTORY_SEPARATOR . $entry;
            $dstPath = $dest . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($srcPath)) {
                $this->copyDirectory($srcPath, $dstPath, $excludeDirs);
            } else {
                copy($srcPath, $dstPath);
            }
        }
        closedir($dir);
    }
}
