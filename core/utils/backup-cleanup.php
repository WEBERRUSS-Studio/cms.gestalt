<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Backup Cleanup Utility
 *
 * Automatically removes old backups based on configurable retention policies.
 * Supports cleanup by maximum count and maximum age in days.
 */
class BackupCleanup
{
    /**
     * Expected backup directory name pattern (e.g., 'my_extension_2024-06-10_12-30-00').
     * Backups must match this format to be considered for cleanup.
     */
    private const BACKUP_NAME_PATTERN = '/^[a-zA-Z0-9_-]+_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}$/';

    /** Suffix that separates a type from its timestamp inside a backup name. */
    private const TYPE_SUFFIX_PATTERN = '/_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}$/';

    /**
     * C21: a backup that is being removed is first renamed to
     * '{name}.removing-{unix}-{seq}'. While a tree carries a backup name it looks
     * like a restore point; a delete that fails halfway must therefore never sit
     * under one. The marker is not a backup name, so it is neither counted nor
     * matched, and a later run sweeps it.
     */
    private const MARKER_PATTERN = '/\.removing-[\d-]+$/';

    /** Sequences marker names inside one second so two removals cannot collide. */
    private static int $markerSeq = 0;

    /**
     * Clean up old backups in a directory based on retention policy.
     *
     * C21 — the contract, measured in tests/core/utils/BackupCleanupTest.php:
     *  - `maxCount` counts **per type** (the name before '_YYYY-MM-DD_HH-MM-SS',
     *    e.g. one type per extension in the extension-delete backup path). A global count let a
     *    busy extension's churn delete another extension's last restore point.
     *  - The newest backup **of every type** is always preserved, so an age sweep
     *    can never wipe a type entirely.
     *  - A backup is moved to a removal marker before any byte of it is deleted.
     *    If the delete then fails, the remainder sits at the marker (reported, and
     *    retried by a later run) — never half-deleted under the backup's own name.
     *    If the move itself fails, nothing was touched and the backup stays listed
     *    as kept.
     *
     * @param string $directory Path to the backup directory.
     * @param int $maxCount Maximum number of backups to retain per type.
     * @param int $maxAgeDays Maximum age in days before a backup is eligible for deletion.
     * @return array{deleted: array<int, string>, kept: array<int, string>, errors: array<int, string>}
     */
    public static function cleanupBackups(
        string $directory,
        int $maxCount = 10,
        int $maxAgeDays = 30
    ): array {
        $deleted = [];
        $kept = [];
        $errors = self::sweepRemovalMarkers($directory);

        // Validate directory
        if (!is_dir($directory)) {
            return ['deleted' => $deleted, 'kept' => $kept, 'errors' => ["Directory does not exist: {$directory}"]];
        }

        // Collect valid backup directories
        $backups = self::getBackupDirectories($directory);

        if (empty($backups)) {
            return ['deleted' => $deleted, 'kept' => $kept, 'errors' => $errors];
        }

        // C21: retention is per type, so the ordering and the "always keep the
        // newest" rule are applied inside each type, not across the directory.
        $byType = [];
        foreach ($backups as $backup) {
            $byType[self::backupType($backup['name'])][] = $backup;
        }
        foreach ($byType as $typeBackups) {
            self::retainType($typeBackups, $maxCount, $maxAgeDays, $deleted, $kept, $errors);
        }

        return [
            'deleted' => $deleted,
            'kept' => $kept,
            'errors' => $errors,
        ];
    }

    /**
     * Apply the retention policy to one backup type (oldest first): everything too
     * old or beyond `maxCount` is retired, except the newest one of the type.
     *
     * @param array<int, array{name: string, path: string, mtime: int}> $typeBackups
     * @param array<int, string> $deleted
     * @param array<int, string> $kept
     * @param array<int, string> $errors
     */
    private static function retainType(
        array $typeBackups,
        int $maxCount,
        int $maxAgeDays,
        array &$deleted,
        array &$kept,
        array &$errors
    ): void {
        usort($typeBackups, function (array $a, array $b): int {
            return $a['mtime'] <=> $b['mtime'];
        });

        $cutoffTimestamp = time() - ($maxAgeDays * 86400);
        $newestIndex = count($typeBackups) - 1;

        foreach ($typeBackups as $index => $backup) {
            // Always keep the newest backup of this type.
            if ($index === $newestIndex) {
                $kept[] = $backup['path'];
                continue;
            }

            $isTooOld = $backup['mtime'] < $cutoffTimestamp;
            // Keep the newest `maxCount` of this type: everything older than the
            // (count - maxCount) boundary is beyond the retention count.
            $isOverCount = count($typeBackups) > $maxCount && $index < count($typeBackups) - $maxCount;

            if ($isTooOld || $isOverCount) {
                self::retireBackup($backup['path'], $deleted, $kept, $errors);
            } else {
                $kept[] = $backup['path'];
            }
        }
    }

    /**
     * C21: move the backup out of the backup namespace first, then delete.
     *
     * @param array<int, string> $deleted
     * @param array<int, string> $kept
     * @param array<int, string> $errors
     */
    private static function retireBackup(string $path, array &$deleted, array &$kept, array &$errors): void
    {
        self::$markerSeq++;
        $marker = $path . '.removing-' . time() . '-' . self::$markerSeq;

        if (!@rename($path, $marker)) {
            // Nothing was touched: the backup is still whole, so it is reported as kept.
            $kept[] = $path;
            $errors[] = "Failed to move to a removal marker: {$path}";
            return;
        }

        if (self::removeBackup($marker)) {
            $deleted[] = $path;
            return;
        }

        // The name no longer claims to be a backup; the remainder is reported so a
        // later run (or an operator) can finish or recover it.
        $errors[] = "Incomplete removal, remainder at {$marker}";
    }

    /**
     * Retry the removal markers an earlier run left behind, so a blocked delete
     * cannot accumulate silently in the backup directory.
     *
     * @return array<int, string> Errors for markers that are still undeletable.
     */
    private static function sweepRemovalMarkers(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $errors = [];
        foreach (scandir($directory) ?: [] as $item) {
            if ($item === '.' || $item === '..' || !preg_match(self::MARKER_PATTERN, $item)) {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $item;
            if (!is_dir($path)) {
                continue;
            }
            if (!self::removeBackup($path)) {
                $errors[] = "Removal marker still undeletable: {$item}";
            }
        }

        return $errors;
    }

    /**
     * The type of a backup name: everything before the timestamp suffix. A type
     * may itself contain underscores ('site_config' -> 'site_config').
     */
    private static function backupType(string $name): string
    {
        return (string) preg_replace(self::TYPE_SUFFIX_PATTERN, '', $name);
    }

    /**
     * Get all valid backup directories within a parent directory.
     *
     * Only includes subdirectories whose names match the expected backup format
     * ({name}_{YYYY-MM-DD_HH-MM-SS}).
     *
     * @param string $directory Parent directory path.
     * @return array<int, array{name: string, path: string, mtime: int}>
     */
    private static function getBackupDirectories(string $directory): array
    {
        $backups = [];

        $items = scandir($directory);
        if ($items === false) {
            return $backups;
        }

        foreach ($items as $item) {
            // Skip . and ..
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $directory . DIRECTORY_SEPARATOR . $item;

            // Only process directories with valid backup name format
            if (is_dir($fullPath) && preg_match(self::BACKUP_NAME_PATTERN, $item)) {
                $backups[] = [
                    'name' => $item,
                    'path' => $fullPath,
                    'mtime' => filemtime($fullPath),
                ];
            }
        }

        return $backups;
    }

    /**
     * Recursively remove a backup directory.
     *
     * @param string $dir Path to the directory to remove.
     * @return bool True on success, false on failure.
     */
    private static function removeBackup(string $dir): bool
    {
        if (!is_dir($dir)) {
            return false;
        }

        $scanned = @scandir($dir);
        if ($scanned === false) {
            return false;
        }

        $files = array_diff($scanned, ['.', '..']);

        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            if (is_dir($path)) {
                if (!self::removeBackup($path)) {
                    return false;
                }
            } else {
                if (@unlink($path) === false) {
                    return false;
                }
            }
        }

        return @rmdir($dir);
    }
}
