<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - File System Utility Class
 *
 * Static utility methods for file system operations.
 */
class FileUtil
{
    /**
     * Recursively copy a directory and all its contents.
     *
     * Creates the destination directory if it does not exist and copies
     * all files and subdirectories from the source directory recursively.
     *
     * @param string $source Path to the source directory.
     * @param string $dest Path to the destination directory.
     * @return bool True on success, false on failure.
     */
    public static function recursiveCopy(string $source, string $dest): bool
    {
        if (!is_dir($source)) {
            return false;
        }

        if (!is_dir($dest)) {
            if (!mkdir($dest, 0755, true)) {
                return false;
            }
        }

        $dir = opendir($source);
        if ($dir === false) {
            return false;
        }

        $success = true;
        try {
            while (false !== ($entry = readdir($dir))) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $srcPath = $source . '/' . $entry;
                $dstPath = $dest . '/' . $entry;

                if (is_dir($srcPath)) {
                    if (!self::recursiveCopy($srcPath, $dstPath)) {
                        $success = false;
                        break;
                    }
                } else {
                    if (!copy($srcPath, $dstPath)) {
                        $success = false;
                        break;
                    }
                }
            }
        } finally {
            closedir($dir);
        }

        return $success;
    }
}
