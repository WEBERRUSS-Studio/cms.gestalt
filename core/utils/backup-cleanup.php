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
     * Expected backup directory name pattern (e.g., 'my_plugin_2024-06-10_12-30-00').
     * Backups must match this format to be considered for cleanup.
     */
    private const BACKUP_NAME_PATTERN = '/^[a-zA-Z0-9_-]+_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}$/';

    /**
     * Clean up old backups in a directory based on retention policy.
     *
     * Backups are sorted by modification time (oldest first). They are removed
     * when their count exceeds maxCount OR their age exceeds maxAgeDays.
     * The newest backup is always preserved (at least one remains).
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
        $errors = [];

        // Validate directory
        if (!is_dir($directory)) {
            return ['deleted' => $deleted, 'kept' => $kept, 'errors' => ["Directory does not exist: {$directory}"]];
        }

        // Collect valid backup directories
        $backups = self::getBackupDirectories($directory);

        if (empty($backups)) {
            return ['deleted' => $deleted, 'kept' => $kept, 'errors' => []];
        }

        // Sort by modification time, oldest first
        usort($backups, function (array $a, array $b): int {
            return $a['mtime'] <=> $b['mtime'];
        });

        // Calculate cutoff timestamp for max age
        $cutoffTimestamp = time() - ($maxAgeDays * 86400);

        // Always keep at least the newest backup (last in sorted array)
        $newestIndex = count($backups) - 1;

        foreach ($backups as $index => $backup) {
            $isTooOld = $backup['mtime'] < $cutoffTimestamp;
            $isOverCount = count($backups) > $maxCount && $index < $newestIndex;

            // Skip the newest backup — always preserve at least one
            if ($index === $newestIndex) {
                $kept[] = $backup['path'];
                continue;
            }

            if ($isTooOld || $isOverCount) {
                $result = self::removeBackup($backup['path']);
                if ($result) {
                    $deleted[] = $backup['path'];
                } else {
                    $errors[] = "Failed to delete: {$backup['path']}";
                }
            } else {
                $kept[] = $backup['path'];
            }
        }

        return [
            'deleted' => $deleted,
            'kept' => $kept,
            'errors' => $errors,
        ];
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

        $files = array_diff(scandir($dir), ['.', '..']);
        if ($files === false) {
            return false;
        }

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
