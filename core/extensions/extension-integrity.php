<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - extension integrity
 *
 * GODFILE-08 split: the integrity block — contentFingerprint (the cheap
 * hot-path change detector: count, size, newest mtime) and contentHash (the
 * SHA-256 over every file, the allowlist-verification hash) over collectFiles.
 * Reason: these change when an integrity rule changes; the extension's
 * identity and manifest reading do not.
 *
 * The trait is the seam that moves instance-state code with ZERO substitution:
 * both read $this->path; collectFiles travels as trait-private. GODFILE-04
 * BlueprintAccessors precedent. Bodies verbatim.
 */
trait ExtensionIntegrity
{
    /**
     * Cheap change detector for the extension directory: file count, total size
     * and newest mtime. Use this on hot paths (discovery runs per request);
     * when it differs from a stored value, confirm with contentHash().
     */
    public function contentFingerprint(): string
    {
        $files = $this->collectFiles();
        $size = 0;
        $newest = 0;

        foreach ($files as $relative) {
            $absolute = $this->path . DIRECTORY_SEPARATOR . $relative;
            $size += (int) @filesize($absolute);
            $newest = max($newest, (int) @filemtime($absolute));
        }

        return hash('sha256', count($files) . ':' . $size . ':' . $newest);
    }

    /**
     * SHA-256 over every file in the extension directory (paths + contents).
     * Deterministic: file order is sorted, so a rename changes the hash.
     */
    public function contentHash(): string
    {
        $material = '';

        foreach ($this->collectFiles() as $relative) {
            $absolute = $this->path . DIRECTORY_SEPARATOR . $relative;
            $material .= $relative . chr(0) . (string) @file_get_contents($absolute) . chr(0);
        }

        return hash('sha256', $material);
    }

    /**
     * Relative paths of all files in the extension directory, sorted.
     *
     * @return list<string>
     */
    private function collectFiles(): array
    {
        if (!is_dir($this->path)) {
            return [];
        }

        $prefix = $this->path . DIRECTORY_SEPARATOR;
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = str_replace($prefix, '', $file->getPathname());
            }
        }

        sort($files);
        return $files;
    }
}
