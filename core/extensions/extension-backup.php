<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The backup-and-tree seam of extension deletion, split out of
 * `ExtensionManager` (QUALITY-08 split #1).
 *
 * Seam chosen by cohesion, not size: these operations changed only for
 * deletion reasons (backup layout, retention, tree walking), carried exactly
 * one piece of manager state — `extensionsDir`, and only to derive the
 * backup root — and had exactly one caller (`delete()`). Bodies moved
 * verbatim; the state dependency became an explicit parameter.
 *
 * Why `.backups/extensions` hangs off the INSTALL root rather than inside
 * `extensions/`: the backup tree must never sit inside a web-served package
 * directory (the shipped deny sets refuse `.backups/` at the web level —
 * this keeps that true from the filesystem side too).
 */
class ExtensionBackup
{
    /**
     * The backup root for an installation, given its extensions directory.
     */
    public static function directory(string $extensionsDir): string
    {
        return dirname($extensionsDir) . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'extensions';
    }

    /**
     * Snapshot one extension directory before deletion. A failed copy logs
     * and continues — deletion is not blocked by backup problems (the
     * shipped shape, kept deliberately).
     *
     * @return string the intended backup path (may not exist if the copy failed)
     */
    public static function create(string $extensionsDir, string $slug, string $extensionPath): string
    {
        $backupDir = self::directory($extensionsDir);

        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0755, true);
        }

        $timestamp = date('Y-m-d_H-i-s');
        $backupPath = $backupDir . DIRECTORY_SEPARATOR . $slug . '_' . $timestamp;

        if (!self::copyTree($extensionPath, $backupPath)) {
            Log::warning('Failed to create backup before deleting extension', ['slug' => $slug]);
            // Continue with deletion even if backup fails, but log the warning.
        }

        return $backupPath;
    }

    /**
     * Recursively delete a directory and all its contents (the endpoint's
     * deleteDirectory(), moved verbatim).
     */
    public static function deleteTree(string $dir): bool
    {
        if (!is_dir($dir)) {
            return false;
        }

        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            if (is_dir($path)) {
                self::deleteTree($path);
            } else {
                unlink($path);
            }
        }

        return rmdir($dir);
    }

    /**
     * Recursively copy a directory and all its contents (the endpoint's
     * copyDirectory(), moved verbatim).
     */
    public static function copyTree(string $source, string $dest): bool
    {
        if (!is_dir($source)) {
            return false;
        }

        if (!mkdir($dest, 0755, true)) {
            return false;
        }

        $dir = opendir($source);
        if ($dir === false) {
            return false;
        }

        while (false !== ($entry = readdir($dir))) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $srcPath = $source . DIRECTORY_SEPARATOR . $entry;
            $dstPath = $dest . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($srcPath)) {
                if (!self::copyTree($srcPath, $dstPath)) {
                    closedir($dir);
                    return false;
                }
            } else {
                if (!copy($srcPath, $dstPath)) {
                    closedir($dir);
                    return false;
                }
            }
        }
        closedir($dir);

        return true;
    }

    /**
     * Clean up old extension backups under the configured retention policy
     * (the endpoint's cleanupExtensionBackups(), moved verbatim).
     */
    public static function cleanup(string $extensionsDir): void
    {
        $backupDir = self::directory($extensionsDir);

        // Load retention config from site config
        $maxCount = 10;
        $maxAgeDays = 30;

        if (is_file(site_config_file())) {
            $siteConfig = include site_config_file();
            if (is_array($siteConfig) && isset($siteConfig['backup_retention'])) {
                $maxCount = (int) ($siteConfig['backup_retention']['max_count'] ?? 10);
                $maxAgeDays = (int) ($siteConfig['backup_retention']['max_age_days'] ?? 30);
            }
        }

        $result = BackupCleanup::cleanupBackups($backupDir, $maxCount, $maxAgeDays);

        if (!empty($result['errors'])) {
            Log::error('[Extension Delete] Backup cleanup errors: ' . implode(', ', $result['errors']));
        }
    }
}
