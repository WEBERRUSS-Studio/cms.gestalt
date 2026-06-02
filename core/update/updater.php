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

    /**
     * Cache key for remote manifest.
     */
    private const CACHE_KEY = 'update_manifest';

    /**
     * Cache TTL in seconds (5 minutes).
     */
    private const CACHE_TTL = 300;

    /**
     * Update log file path.
     *
     * @var string
     */
    private string $logFile;

    /**
     * Backup directory.
     *
     * @var string
     */
    private string $backupDir;

    /**
     * Private constructor - use instance() to access.
     */
    private function __construct()
    {
        $this->logFile = defined('BASE_PATH')
            ? BASE_PATH . DIRECTORY_SEPARATOR . '.logs' . DIRECTORY_SEPARATOR . 'updates.json'
            : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.logs' . DIRECTORY_SEPARATOR . 'updates.json';

        $this->backupDir = defined('BASE_PATH')
            ? BASE_PATH . DIRECTORY_SEPARATOR . '.backups'
            : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.backups';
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
     * Get the current CMS version string.
     */
    public function currentVersion(): string
    {
        return defined('GESTALT_VERSION') ? GESTALT_VERSION : 'unknown';
    }

    /**
     * Get the current CMS version code.
     */
    public function currentVersionCode(): int
    {
        return defined('GESTALT_VERSION_CODE') ? GESTALT_VERSION_CODE : 0;
    }

    /**
     * Check for updates from the remote manifest.
     * Uses cached result if available (5 min TTL).
     *
     * @return array{
     *     success: bool,
     *     current_version: string,
     *     latest_version: string|null,
     *     update_available: bool,
     *     download_url: string|null,
     *     release_notes: array<int, string>|null,
     *     changelog_url: string|null,
     *     last_checked: string|null,
     *     message: string
     * }
     */
    public function checkForUpdates(): array
    {
        // Try to get cached manifest
        $cached = cache()->get(self::CACHE_KEY);

        if (is_array($cached) && isset($cached['checked_at'])) {
            $cacheAge = time() - strtotime($cached['checked_at']);
            if ($cacheAge < self::CACHE_TTL) {
                return $this->parseManifest($cached);
            }
        }

        // Fetch remote manifest
        $manifest = $this->fetchRemoteManifest();

        if ($manifest !== null) {
            $manifest['checked_at'] = date('c');
            cache()->set(self::CACHE_KEY, $manifest, self::CACHE_TTL);
        } else {
            // No remote manifest available - use cached if available
            if (is_array($cached)) {
                $manifest = $cached;
            } else {
                $manifest = null;
            }
        }

        // Dispatch event
        $result = $this->parseManifest($manifest);
        Events::dispatch('update.checked', $result);

        return $result;
    }

    /**
     * Parse manifest data into a response array.
     *
     * @param array|null $manifest
     * @return array{
     *     success: bool,
     *     current_version: string,
     *     latest_version: string|null,
     *     update_available: bool,
     *     download_url: string|null,
     *     release_notes: array<int, string>|null,
     *     changelog_url: string|null,
     *     last_checked: string|null,
     *     message: string
     * }
     */
    private function parseManifest(?array $manifest): array
    {
        $current = $this->currentVersion();
        $currentCode = $this->currentVersionCode();

        if ($manifest === null || empty($manifest['version'])) {
            return [
                'success' => true,
                'current_version' => $current,
                'latest_version' => null,
                'update_available' => false,
                'download_url' => null,
                'release_notes' => null,
                'changelog_url' => null,
                'last_checked' => $manifest['checked_at'] ?? null,
                'message' => 'Unable to check for updates. No remote manifest configured.',
            ];
        }

        // Parse remote version code
        $remoteVersion = $manifest['version'];
        $parts = array_map('intval', explode('.', $remoteVersion));
        $remoteCode = ($parts[0] ?? 0) * 10000 + ($parts[1] ?? 0) * 100 + ($parts[2] ?? 0);

        $updateAvailable = $remoteCode > $currentCode;

        return [
            'success' => true,
            'current_version' => $current,
            'latest_version' => $remoteVersion,
            'update_available' => $updateAvailable,
            'download_url' => $manifest['download_url'] ?? null,
            'release_notes' => $manifest['release_notes'] ?? [],
            'changelog_url' => $manifest['changelog_url'] ?? null,
            'last_checked' => $manifest['checked_at'] ?? date('c'),
            'message' => $updateAvailable
                ? 'Update available: version ' . $remoteVersion . '.'
                : 'You are running the latest version.',
        ];
    }

    /**
     * Check if an update is available.
     */
    public function hasUpdateAvailable(): bool
    {
        $result = $this->checkForUpdates();
        return $result['update_available'] ?? false;
    }

    /**
     * Get the latest version info.
     *
     * @return array|null
     */
    public function latestVersion(): ?array
    {
        $result = $this->checkForUpdates();
        if ($result['update_available'] ?? false) {
            return [
                'version' => $result['latest_version'],
                'download_url' => $result['download_url'],
                'release_notes' => $result['release_notes'],
            ];
        }
        return null;
    }

    /**
     * Fetch the remote update manifest.
     *
     * @return array|null
     */
    private function fetchRemoteManifest(): ?array
    {
        $url = defined('CMS_UPDATE_MANIFEST_URL') ? CMS_UPDATE_MANIFEST_URL : null;

        if (empty($url)) {
            return null;
        }

        // Use cURL if available, fallback to file_get_contents
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'gestalt/' . $this->currentVersion(),
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error || $httpCode !== 200) {
                Log::warning('Failed to fetch update manifest', ['url' => $url, 'error' => $error]);
                return null;
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 10,
                    'user_agent' => 'gestalt/' . $this->currentVersion(),
                ],
            ]);

            $response = @file_get_contents($url, false, $context);
            if ($response === false) {
                return null;
            }
        }

        $manifest = json_decode($response, true);
        return is_array($manifest) ? $manifest : null;
    }

    /**
     * Download an update package.
     *
     * @param string $version Version to download.
     * @return array{success: bool, message: string, path?: string}
     */
    public function downloadUpdate(string $version): array
    {
        $latest = $this->latestVersion();

        if (!$latest) {
            return ['success' => false, 'message' => 'No update available to download.'];
        }

        if ($latest['version'] !== $version) {
            return ['success' => false, 'message' => 'Requested version is not available.'];
        }

        $downloadUrl = $latest['download_url'];

        if (empty($downloadUrl)) {
            return ['success' => false, 'message' => 'No download URL available.'];
        }

        // Create temp directory for downloads
        $tempDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . '.updates' : sys_get_temp_dir();
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $zipPath = $tempDir . DIRECTORY_SEPARATOR . 'update-' . $version . '.zip';

        // Download the file
        if (function_exists('curl_init')) {
            $ch = curl_init($downloadUrl);
            $fp = fopen($zipPath, 'wb');

            curl_setopt_array($ch, [
                CURLOPT_FILE => $fp,
                CURLOPT_TIMEOUT => 120,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'gestalt/' . $this->currentVersion(),
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $success = curl_exec($ch) !== false;
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            fclose($fp);

            if (!$success || $httpCode !== 200) {
                @unlink($zipPath);
                return ['success' => false, 'message' => 'Failed to download update package.'];
            }
        } else {
            $content = @file_get_contents($downloadUrl);
            if ($content === false) {
                return ['success' => false, 'message' => 'Failed to download update package.'];
            }
            file_put_contents($zipPath, $content);
        }

        if (!is_file($zipPath)) {
            return ['success' => false, 'message' => 'Download failed - file not saved.'];
        }

        return [
            'success' => true,
            'message' => 'Update package downloaded successfully.',
            'path' => $zipPath,
        ];
    }

    /**
     * Apply a downloaded update.
     * Creates a backup before applying.
     *
     * @param string $version Version to apply.
     * @return array{success: bool, message: string, backup?: string}
     */
    public function applyUpdate(string $version): array
    {
        $tempDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . '.updates' : sys_get_temp_dir();
        $zipPath = $tempDir . DIRECTORY_SEPARATOR . 'update-' . $version . '.zip';

        if (!is_file($zipPath)) {
            return ['success' => false, 'message' => 'Update package not found. Download it first.'];
        }

        // Check PHP ZIP extension
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'ZIP extension is required to apply updates.'];
        }

        // Validate base directory
        $baseDir = defined('BASE_PATH') ? BASE_PATH : __DIR__ . DIRECTORY_SEPARATOR . '..';
        $realBaseDir = realpath($baseDir);
        if ($realBaseDir === false || !is_dir($realBaseDir)) {
            return ['success' => false, 'message' => 'Invalid base directory.'];
        }

        // Create backup
        $backupPath = $this->createBackup();
        if ($backupPath === false) {
            return ['success' => false, 'message' => 'Failed to create backup. Aborting update.'];
        }

        // Extract update
        $zip = new \ZipArchive();

        if ($zip->open($zipPath) !== true) {
            return ['success' => false, 'message' => 'Failed to open update package.'];
        }

        $extracted = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);

            if ($filename === false) {
                continue;
            }

            // Security: prevent path traversal and null bytes
            if (strpos($filename, '..') !== false || strpos($filename, "\0") !== false) {
                $zip->close();
                $this->restoreBackup($backupPath);
                return ['success' => false, 'message' => 'Invalid update package (path traversal detected).'];
            }

            // Ensure the file path is within base directory
            $targetPath = $realBaseDir . DIRECTORY_SEPARATOR . $filename;
            $realTargetPath = realpath(dirname($targetPath));
            if ($realTargetPath === false || strpos($realTargetPath, $realBaseDir) !== 0) {
                $zip->close();
                $this->restoreBackup($backupPath);
                return ['success' => false, 'message' => 'Invalid update package (file outside base directory).'];
            }

            // Ensure target directory exists
            $targetDir = dirname($targetPath);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }

            $content = $zip->getFromIndex($i);
            if ($content !== false) {
                file_put_contents($targetPath, $content);
                $extracted++;
            }
        }
        $zip->close();

        if ($extracted === 0) {
            // Rollback on failure
            $this->restoreBackup($backupPath);
            return ['success' => false, 'message' => 'No files were extracted. Update rolled back.'];
        }

        // Clear cache
        cache()->flush();

        // Log the update
        $this->logUpdate($version, 'success', $extracted);

        // Clean up downloaded package
        @unlink($zipPath);

        // Dispatch event
        Events::dispatch('update.applied', $version);

        return [
            'success' => true,
            'message' => "Update applied successfully ($extracted files updated).",
            'backup' => $backupPath,
        ];
    }

    /**
     * Create a backup of the current installation.
     *
     * @return string|false Path to backup or false on failure.
     */
    private function createBackup(): string|false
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

        // Backup config
        $configFile = $baseDir . DIRECTORY_SEPARATOR . 'site' . DIRECTORY_SEPARATOR . 'config.php';
        if (is_file($configFile)) {
            $targetConfigDir = $backupPath . DIRECTORY_SEPARATOR . 'site';
            if (!is_dir($targetConfigDir)) {
                @mkdir($targetConfigDir, 0755, true);
            }
            copy($configFile, $targetConfigDir . DIRECTORY_SEPARATOR . 'config.php');
        }

        // Backup version file
        $versionFile = $baseDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'version.php';
        if (is_file($versionFile)) {
            $targetCoreDir = $backupPath . DIRECTORY_SEPARATOR . 'core';
            if (!is_dir($targetCoreDir)) {
                @mkdir($targetCoreDir, 0755, true);
            }
            copy($versionFile, $targetCoreDir . DIRECTORY_SEPARATOR . 'version.php');
        }

        return is_dir($backupPath) ? $backupPath : false;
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

        // Clear cache
        cache()->flush();

        return true;
    }

    /**
     * Rollback to a previous version using the latest backup.
     *
     * @param string $version Version to rollback to.
     * @return array{success: bool, message: string}
     */
    public function rollback(string $version): array
    {
        if (!is_dir($this->backupDir)) {
            return ['success' => false, 'message' => 'No backups found.'];
        }

        // Find the latest backup
        $backups = glob($this->backupDir . DIRECTORY_SEPARATOR . 'backup_*');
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
}
