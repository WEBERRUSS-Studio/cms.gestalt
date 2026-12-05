<?php

declare(strict_types=1);

namespace gestalt\extensions;

use gestalt\Log;
use gestalt\ManifestValidator;
use gestalt\ExtensionManager;

/**
 * gestalt - Extension Installer
 *
 * The local ZIP-install pipeline — the one install path of decision 0006: a ZIP
 * upload (or a manual copy into extensions/) is extracted, validated against
 * extension.json, moved into extensions/ and rediscovered. There is no remote
 * catalogue behind it — the marketplace machinery is deleted, not left
 * disabled (decision 0031 §5).
 */
class ExtensionInstaller
{
    /**
     * Maximum size of an extension package (10 MB).
     */
    private const MAX_PACKAGE_SIZE = 10 * 1024 * 1024;

    /**
     * Install a extension from a local ZIP file.
     *
     * @param string $zipPath Absolute path to the ZIP archive.
     * @return array{success: bool, message?: string, slug?: string, version?: string, error?: string}
     */
    public function installFromZip(string $zipPath): array
    {
        if (!is_file($zipPath)) {
            return ['success' => false, 'error' => 'Extension ZIP file not found.'];
        }

        // Validate ZIP size
        if (filesize($zipPath) > self::MAX_PACKAGE_SIZE) {
            return ['success' => false, 'error' => 'Extension package exceeds maximum allowed size.'];
        }

        return $this->processInstallation($zipPath);
    }

    /**
     * Core installation logic: extracts, validates and moves a extension package to its target directory.
     *
     * @param string $zipPath Path to the ZIP archive.
     * @return array{success: bool, message?: string, slug?: string, version?: string, error?: string}
     */
    private function processInstallation(string $zipPath): array
    {
        // Extract ZIP to a temporary staging directory first
        $tempDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . '.updates' : sys_get_temp_dir();
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        // tempnam() names are unpredictable — a local user could pre-create a
        // guessable uniqid() directory and redirect the extraction (C19).
        $stagingDir = tempnam($tempDir, 'extension-install-');
        if ($stagingDir === false) {
            return ['success' => false, 'error' => 'Failed to create temporary directory.'];
        }
        @unlink($stagingDir);
        if (!@mkdir($stagingDir, 0755, true)) {
            return ['success' => false, 'error' => 'Failed to create temporary directory.'];
        }

        $extractResult = $this->extractZip($zipPath, $stagingDir);

        if (!$extractResult['valid']) {
            $this->cleanupDirectory($stagingDir);
            return ['success' => false, 'error' => $extractResult['message']];
        }

        // Locate extension.json in the extracted contents
        $manifestPath = $this->findManifestInStaging($stagingDir);
        if ($manifestPath === null) {
            // Decide the refusal before the staging directory is removed —
            // the module detection scans it.
            $refusal = $this->missingManifestResult($stagingDir);
            $this->cleanupDirectory($stagingDir);
            return $refusal;
        }

        // Validate the extracted manifest
        $manifestContent = file_get_contents($manifestPath);
        if ($manifestContent === false) {
            $this->cleanupDirectory($stagingDir);
            return ['success' => false, 'error' => 'Unable to read extension manifest.'];
        }

        $manifest = json_decode($manifestContent, true);
        if (!is_array($manifest)) {
            $this->cleanupDirectory($stagingDir);
            return ['success' => false, 'error' => 'Extension manifest contains invalid JSON.'];
        }

        $validation = ManifestValidator::validateExtensionManifest($manifest);
        if (!$validation['valid']) {
            $this->cleanupDirectory($stagingDir);
            Log::warning('Extension manifest validation failed', [
                'slug' => $manifest['slug'] ?? 'unknown',
                'errors' => $validation['errors'],
            ]);
            return ['success' => false, 'error' => 'Extension manifest is invalid: ' . implode(', ', $validation['errors'])];
        }

        $slug = $manifest['slug'];

        // Check if already installed (prevent overwriting via ZIP upload)
        $manager = ExtensionManager::instance();
        if ($manager->get($slug)) {
            $this->cleanupDirectory($stagingDir);
            return ['success' => false, 'error' => 'Extension "' . $slug . '" is already installed.'];
        }

        // Determine target directory inside extensions/
        $extensionsDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . 'extensions' : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'extensions';
        if (!is_dir($extensionsDir)) {
            @mkdir($extensionsDir, 0755, true);
        }

        $targetDir = $extensionsDir . DIRECTORY_SEPARATOR . $slug;

        // Move staged files to target
        if (!@rename($stagingDir, $targetDir)) {
            // Fallback: copy then cleanup
            $copyResult = $this->recursiveCopy($stagingDir, $targetDir);
            $this->cleanupDirectory($stagingDir);

            if (!$copyResult) {
                return ['success' => false, 'error' => 'Failed to install extension files.'];
            }
        }

        // Verify the manifest exists at the expected location in target
        $finalManifest = $targetDir . DIRECTORY_SEPARATOR . 'extension.json';
        if (!is_file($finalManifest)) {
            // The manifest might be nested; try to find and move it
            $foundManifest = $this->findManifestInStaging($targetDir);
            if ($foundManifest !== null && $foundManifest !== $finalManifest) {
                @rename($foundManifest, $finalManifest);
            }
        }

        // Invalidate caches so the new extension is discovered
        cache()->flush();
        $manager->discover();

        $installedVersion = $manifest['version'] ?? 'unknown';

        Log::info('Extension installed', ['slug' => $slug, 'version' => $installedVersion]);

        return [
            'success' => true,
            'message' => 'Extension "' . ($manifest['name'] ?? $slug) . '" was installed successfully.',
            'slug' => $slug,
            'version' => $installedVersion,
        ];
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------
    /**
     * Extract a ZIP archive to the target directory with security checks.
     *
     * Validates every entry for path traversal and ensures files land inside
     * the extraction directory only.
     *
     * @return array{valid: bool, message?: string}
     */
    private function extractZip(string $zipPath, string $targetDir): array
    {
        if (!class_exists('ZipArchive')) {
            return ['valid' => false, 'message' => 'ZIP extension is required to install extensions.'];
        }

        // Resolve the real target directory for validation
        $realTarget = realpath($targetDir);
        if ($realTarget === false || !is_dir($realTarget)) {
            return ['valid' => false, 'message' => 'Invalid extraction directory.'];
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['valid' => false, 'message' => 'Failed to open extension package (invalid ZIP).'];
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            if ($filename === false) {
                continue;
            }

            // Path traversal protection
            if (strpos($filename, '..') !== false || strpos($filename, "\0") !== false) {
                $zip->close();
                return ['valid' => false, 'message' => 'Extension package contains invalid file paths.'];
            }

            // Reject absolute paths
            if (strpos($filename, '/') === 0 || strpos($filename, '\\') === 0) {
                $zip->close();
                return ['valid' => false, 'message' => 'Extension package contains absolute paths.'];
            }

            // Compute the real target path for this entry
            $entryPath = $realTarget . DIRECTORY_SEPARATOR . $filename;
            $entryDir = dirname($entryPath);

            // Ensure the resolved directory is still inside our staging root
            if (!is_dir($entryDir)) {
                @mkdir($entryDir, 0755, true);
            }

            $resolvedEntryDir = realpath($entryDir);
            if ($resolvedEntryDir === false || strpos($resolvedEntryDir, $realTarget) !== 0) {
                $zip->close();
                return ['valid' => false, 'message' => 'Extension package contains files outside the allowed directory.'];
            }

            // Extract file content
            $content = $zip->getFromIndex($i);
            if ($content !== false) {
                if (file_put_contents($entryPath, $content) === false) {
                    $zip->close();
                    return ['valid' => false, 'message' => 'Failed to write extension file: ' . $filename];
                }
            }
        }

        $zip->close();
        return ['valid' => true];
    }

    /**
     * Locate extension.json inside a staging directory.
     * Searches the root first, then recurses one level deep.
     *
     * @return string|null Full path to extension.json or null.
     */
    private function findManifestInStaging(string $dir): ?string
    {
        // Check root of staging directory
        $rootManifest = $dir . DIRECTORY_SEPARATOR . 'extension.json';
        if (is_file($rootManifest)) {
            return $rootManifest;
        }

        // Look one level deep — the ZIP may contain a top-level folder
        if (is_dir($dir)) {
            $entries = scandir($dir);
            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $nestedDir = $dir . DIRECTORY_SEPARATOR . $entry;
                    if (is_dir($nestedDir)) {
                        $nestedManifest = $nestedDir . DIRECTORY_SEPARATOR . 'extension.json';
                        if (is_file($nestedManifest)) {
                            // If found in a subdirectory, flatten: move contents up
                            $this->flattenDirectory($nestedDir, $dir);
                            return $dir . DIRECTORY_SEPARATOR . 'extension.json';
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * The refusal for a staging directory that holds no extension.json.
     *
     * A package whose manifest is module.json is a module, and modules do
     * not install through the extensions pipeline (decision 0031 §4: "the
     * runtime refuses a module where an extension is expected"). It gets a
     * kind-specific error; a package without any manifest keeps the generic
     * one.
     *
     * @return array{success: bool, error: string}
     */
    private function missingManifestResult(string $stagingDir): array
    {
        if ($this->findModuleManifestInStaging($stagingDir) !== null) {
            return [
                'success' => false,
                'error' => 'Package is a module (module.json) — the extension pipeline installs extension.json packages only.',
            ];
        }

        return [
            'success' => false,
            'error' => 'Extension package is missing a valid extension.json manifest.',
        ];
    }

    /**
     * Locate module.json inside a staging directory — root first, then one
     * level deep, like findManifestInStaging(). Detection only: a module
     * package is refused, never flattened or installed.
     *
     * @return string|null Full path to module.json or null.
     */
    private function findModuleManifestInStaging(string $dir): ?string
    {
        $rootManifest = $dir . DIRECTORY_SEPARATOR . 'module.json';
        if (is_file($rootManifest)) {
            return $rootManifest;
        }

        if (is_dir($dir)) {
            $entries = scandir($dir);
            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $nestedManifest = $dir . DIRECTORY_SEPARATOR . $entry . DIRECTORY_SEPARATOR . 'module.json';
                    if (is_file($nestedManifest)) {
                        return $nestedManifest;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Move all files from a subdirectory to its parent (flatten one level).
     */
    private function flattenDirectory(string $source, string $dest): void
    {
        if (!is_dir($source)) {
            return;
        }

        $entries = scandir($source);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $srcPath = $source . DIRECTORY_SEPARATOR . $entry;
            $dstPath = $dest . DIRECTORY_SEPARATOR . $entry;

            // If destination already exists, skip (preserve existing)
            if (file_exists($dstPath)) {
                continue;
            }

            if (is_dir($srcPath)) {
                @mkdir($dstPath, 0755, true);
                $this->recursiveCopy($srcPath, $dstPath);
            } else {
                @rename($srcPath, $dstPath);
            }
        }

        // Remove the now-empty source directory
        $this->cleanupDirectory($source);
    }

    /**
     * Recursively copy a directory.
     */
    private function recursiveCopy(string $source, string $dest): bool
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

        while (false !== ($entry = readdir($dir))) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $srcPath = $source . '/' . $entry;
            $dstPath = $dest . '/' . $entry;

            if (is_dir($srcPath)) {
                if (!$this->recursiveCopy($srcPath, $dstPath)) {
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
     * Recursively remove a directory and all its contents.
     */
    private function cleanupDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $entries = scandir($dir);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path)) {
                $this->cleanupDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
