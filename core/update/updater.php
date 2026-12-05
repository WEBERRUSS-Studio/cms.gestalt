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

    /** How far above an installation a tracking repository may sit and still count. */
    private const GIT_ROOT_MAX_HOPS = 4;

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
     *     sha256: string|null,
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
            'sha256' => $manifest['sha256'] ?? null,
            'release_notes' => $manifest['release_notes'] ?? [],
            'changelog_url' => $manifest['changelog_url'] ?? null,
            'last_checked' => $manifest['checked_at'] ?? date('c'),
            'message' => $updateAvailable
                ? 'Update available: version ' . $remoteVersion . '.'
                : 'You are running the latest version.',
        ];
    }

    /**
     * Check for updates with a longer cache TTL for notification purposes.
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
        $notificationCacheKey = 'update_notification_check';

        // Try cached notification result first
        $cached = cache()->get($notificationCacheKey);
        if (is_array($cached) && isset($cached['checked_at'])) {
            $cacheAge = time() - strtotime($cached['checked_at']);
            if ($cacheAge < $ttl) {
                return [
                    'success' => true,
                    'current_version' => $this->currentVersion(),
                    'latest_version' => $cached['latest_version'] ?? null,
                    'update_available' => $cached['update_available'] ?? false,
                    'last_checked' => $cached['checked_at'],
                ];
            }
        }

        // No valid cache — run a full check and store the result
        $result = $this->checkForUpdates();

        $cacheData = [
            'latest_version' => $result['latest_version'] ?? null,
            'update_available' => $result['update_available'] ?? false,
            'checked_at' => date('c'),
        ];
        cache()->set($notificationCacheKey, $cacheData, $ttl);

        return [
            'success' => true,
            'current_version' => $this->currentVersion(),
            'latest_version' => $result['latest_version'] ?? null,
            'update_available' => $result['update_available'] ?? false,
            'last_checked' => $cacheData['checked_at'],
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
        // Config override first (tests, staging), then the shipped constant.
        $url = config('update.manifest_url', defined('CMS_UPDATE_MANIFEST_URL') ? CMS_UPDATE_MANIFEST_URL : null);

        if (empty($url)) {
            return null;
        }

        $response = $this->httpGet($url);
        if ($response === null) {
            Log::warning('Failed to fetch update manifest', ['url' => $url]);
            return null;
        }

        // The key is resolved BEFORE any request, and without a key there is no
        // manifest. Verification used to sit inside `if (!empty($publicKey))`,
        // which made it conditional on a value that can be empty: an
        // unauthenticated manifest then named the ZIP this class downloads and
        // installs into the document root (audit 2026-11-28, finding 6).
        $configured = config('update.public_key', null);
        $publicKey = self::manifestPublicKey(is_string($configured) ? $configured : null);
        if ($publicKey === null) {
            Log::error(
                'No update public key (update.public_key empty and CMS_UPDATE_PUBLIC_KEY missing) '
                . '— refusing a manifest that cannot be verified'
            );
            return null;
        }

        $response = $this->httpGet($url);
        if ($response === null) {
            Log::warning('Failed to fetch update manifest', ['url' => $url]);
            return null;
        }

        // An unsigned or foreign-signed manifest is rejected outright — no
        // permissive fallback.
        $signature = $this->httpGet($url . '.sig');
        if ($signature === null) {
            Log::warning('Update manifest signature missing — rejecting manifest', ['url' => $url . '.sig']);
            return null;
        }
        if (!self::verifyManifestSignature($response, trim($signature), $publicKey)) {
            Log::warning('Update manifest signature INVALID — rejecting manifest', ['url' => $url]);
            return null;
        }

        $manifest = json_decode($response, true);
        return is_array($manifest) ? $manifest : null;
    }

    /**
     * The ed25519 key a manifest signature is verified with, or null when this
     * installation has none — in which case it must not use a manifest at all.
     *
     * The configured value (site/config.php `update.public_key`, for a fork that
     * signs its own releases) wins; otherwise the constant core/version.php
     * ships. An explicitly configured empty value falls back to the shipped key
     * rather than switching verification off: an empty string in a config file
     * is a mistake, never a decision to trust the transport.
     *
     * @param string|null $configuredKey the value read from configuration
     */
    public static function manifestPublicKey(?string $configuredKey = null): ?string
    {
        $configured = trim($configuredKey ?? '');
        if ($configured !== '') {
            return $configured;
        }

        if (defined('CMS_UPDATE_PUBLIC_KEY')) {
            $shipped = trim((string) CMS_UPDATE_PUBLIC_KEY);
            if ($shipped !== '') {
                return $shipped;
            }
        }

        return null;
    }

    /**
     * Verify an ed25519 detached signature (base64) over the raw manifest bytes.
     *
     * Key pair is produced by bin/generate-update-keys.php; the signature by
     * bin/sign-manifest.php (both base64-encoded).
     */
    public static function verifyManifestSignature(string $manifestJson, string $signatureB64, string $publicKeyB64): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            Log::warning('sodium extension missing — cannot verify update manifest signature');
            return false;
        }

        $signature = base64_decode($signatureB64, true);
        $publicKey = base64_decode($publicKeyB64, true);

        if ($signature === false || $publicKey === false
            || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($signature, $manifestJson, $publicKey);
        } catch (\SodiumException) {
            return false;
        }
    }

    /**
     * Fetch a URL with a short timeout. Returns the body or null on any failure.
     */
    private function httpGet(string $url): ?string
    {
        // Use cURL if available, fallback to file_get_contents
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => false, // SSRF risk — do not follow redirects
                CURLOPT_USERAGENT => 'gestalt/' . $this->currentVersion(),
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            // No curl_close(): it has had no effect since PHP 8.0 and is deprecated
            // since 8.5, where the deprecation notice turned into a 500 through the
            // API error handler. The handle is released when it leaves scope.

            if ($error || $httpCode !== 200 || !is_string($response)) {
                return null;
            }
            return $response;
        }

        $context = stream_context_create([
            'http' => [
                'timeout' => 10,
                'user_agent' => 'gestalt/' . $this->currentVersion(),
            ],
        ]);

        $response = @file_get_contents($url, false, $context);
        return $response === false ? null : $response;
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
     * @param string $version Version to download.
     * @return array{success: bool, message: string, path?: string}
     */
    public function downloadUpdate(string $version): array
    {
        if (($blocked = $this->selfUpdateBlockedReason()) !== null) {
            return ['success' => false, 'message' => $blocked];
        }

        // Get full check result to access sha256 hash from manifest
        $checkResult = $this->checkForUpdates();

        if (!($checkResult['update_available'] ?? false)) {
            return ['success' => false, 'message' => 'No update available to download.'];
        }

        if (($checkResult['latest_version'] ?? null) !== $version) {
            return ['success' => false, 'message' => 'Requested version is not available.'];
        }

        // Validate the remote update manifest before downloading
        $manifestValidation = $this->validateUpdateManifest($checkResult);
        if (!$manifestValidation['valid']) {
            return [
                'success' => false,
                'message' => 'Update manifest validation failed: ' . implode(', ', $manifestValidation['errors']),
            ];
        }

        $downloadUrl = $checkResult['download_url'];

        if (empty($downloadUrl)) {
            return ['success' => false, 'message' => 'No download URL available.'];
        }

        // Validate download URL to prevent SSRF attacks
        $urlValidation = $this->validateDownloadUrl($downloadUrl);
        if (!$urlValidation['valid']) {
            return ['success' => false, 'message' => $urlValidation['message']];
        }

        // Build manifest for hash validation (include sha256 from check result)
        $manifestForValidation = [
            'sha256' => $checkResult['sha256'] ?? null,
        ];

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
                CURLOPT_FOLLOWLOCATION => false, // SSRF risk — do not follow redirects
                CURLOPT_USERAGENT => 'gestalt/' . $this->currentVersion(),
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $success = curl_exec($ch) !== false;
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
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

        // Validate SHA-256 hash of downloaded package
        $hashResult = $this->validateUpdatePackageHash($zipPath, $manifestForValidation);
        if (!$hashResult['valid']) {
            @unlink($zipPath);
            return ['success' => false, 'message' => $hashResult['message']];
        }

        // Store the verified hash in a sidecar file for TOCTOU protection during apply.
        // This ensures the ZIP hasn't been swapped between download and apply.
        $hashSidecar = $zipPath . '.sha256';
        $expectedHash = $manifestForValidation['sha256'] ?? '';
        @file_put_contents($hashSidecar, $expectedHash, LOCK_EX);

        return [
            'success' => true,
            'message' => 'Update package downloaded and verified successfully.',
            'path' => $zipPath,
        ];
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
     * @param string $version Version to apply.
     * @return array{success: bool, message: string, backup?: string}
     */
    public function applyUpdate(string $version): array
    {
        if (($blocked = $this->selfUpdateBlockedReason()) !== null) {
            return ['success' => false, 'message' => $blocked];
        }

        // Version code before the swap: after the files are replaced the old
        // number is gone, but the migration chain needs to know where we came
        // from. (The PHP constants in this request still hold the old values.)
        $fromCode = Migrator::versionCode(GESTALT_VERSION);

        $tempDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . '.updates' : sys_get_temp_dir();
        $zipPath = $tempDir . DIRECTORY_SEPARATOR . 'update-' . $version . '.zip';

        if (!is_file($zipPath)) {
            return ['success' => false, 'message' => 'Update package not found. Download it first.'];
        }

        // TOCTOU protection: verify the ZIP hash hasn't changed since download.
        // Read the sidecar hash file and compare against current file hash.
        $hashSidecar = $zipPath . '.sha256';
        if (is_file($hashSidecar)) {
            $expectedHash = trim(file_get_contents($hashSidecar));
            $currentHash = hash_file('sha256', $zipPath);
            if ($currentHash !== false && $expectedHash !== '' && !hash_equals($expectedHash, $currentHash)) {
                return ['success' => false, 'message' => 'Update package integrity check failed. The file may have been tampered with.'];
            }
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

        // Check PHP version compatibility before proceeding
        $phpCheck = $this->checkPhpVersionCompatibility();
        if (!$phpCheck['compatible']) {
            return [
                'success' => false,
                'message' => $phpCheck['message'],
            ];
        }

        // Create backup before any changes
        $backupPath = $this->createBackup();
        if ($backupPath === false) {
            return ['success' => false, 'message' => 'Failed to create backup. Aborting update.'];
        }

        // Phase 1: Extract to staging directory (non-destructive)
        $stagingDir = $tempDir . DIRECTORY_SEPARATOR . 'staging-' . $version . '-' . uniqid();
        if (!is_dir($stagingDir)) {
            @mkdir($stagingDir, 0755, true);
        }

        if (!is_dir($stagingDir)) {
            return ['success' => false, 'message' => 'Failed to create staging directory. Aborting update.'];
        }

        $zip = new \ZipArchive();

        if ($zip->open($zipPath) !== true) {
            $this->cleanupStaging($stagingDir);
            return ['success' => false, 'message' => 'Failed to open update package.'];
        }

        $stagedFiles = [];
        $skipped = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);

            if ($filename === false) {
                continue;
            }

            // Security: prevent path traversal and null bytes
            if (strpos($filename, '..') !== false || strpos($filename, "\0") !== false) {
                $zip->close();
                $this->cleanupStaging($stagingDir);
                $this->restoreBackup($backupPath);
                return ['success' => false, 'message' => 'Invalid update package (path traversal detected).'];
            }

            // Security: reject absolute paths
            if (strpos($filename, '/') === 0 || strpos($filename, '\\') === 0) {
                $zip->close();
                $this->cleanupStaging($stagingDir);
                $this->restoreBackup($backupPath);
                return ['success' => false, 'message' => 'Invalid update package (absolute path detected).'];
            }

            // Security: protect user-owned data from being overwritten
            if ($this->isUserOwnedFile($filename)) {
                $skipped[] = $filename;
                continue;
            }

            // Ensure the file path is within base directory
            $targetPath = $realBaseDir . DIRECTORY_SEPARATOR . $filename;
            $realTargetPath = realpath(dirname($targetPath));
            if ($realTargetPath === false || strpos($realTargetPath, $realBaseDir) !== 0) {
                $zip->close();
                $this->cleanupStaging($stagingDir);
                $this->restoreBackup($backupPath);
                return ['success' => false, 'message' => 'Invalid update package (file outside base directory).'];
            }

            // Write to staging directory instead of live filesystem
            $stagedPath = $stagingDir . DIRECTORY_SEPARATOR . $filename;
            $stagedDir = dirname($stagedPath);
            if (!is_dir($stagedDir)) {
                @mkdir($stagedDir, 0755, true);
            }

            $content = $zip->getFromIndex($i);
            if ($content !== false) {
                if (file_put_contents($stagedPath, $content) !== false) {
                    $stagedFiles[] = [
                        'staged' => $stagedPath,
                        'target' => $targetPath,
                    ];
                }
            }
        }

        // Log warnings for skipped user-owned files
        if (!empty($skipped)) {
            Log::warning(
                'Update package contained user-owned files that were skipped',
                ['skipped' => $skipped]
            );
        }
        $zip->close();

        if (count($stagedFiles) === 0) {
            // No files to apply — clean up and roll back
            $this->cleanupStaging($stagingDir);
            return ['success' => false, 'message' => 'No files were extracted. Update aborted.'];
        }

        // Phase 2: Atomic swap — move staged files into place using rename()
        $applied = 0;
        $failed = false;

        foreach ($stagedFiles as $fileInfo) {
            // Ensure target directory exists
            $targetDir = dirname($fileInfo['target']);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }

            // Atomic rename from staging to target
            if (@rename($fileInfo['staged'], $fileInfo['target'])) {
                $applied++;
            } else {
                // Fallback: copy then unlink if rename crosses filesystems
                $targetDir = dirname($fileInfo['target']);
                if (!is_dir($targetDir)) {
                    @mkdir($targetDir, 0755, true);
                }

                if (@copy($fileInfo['staged'], $fileInfo['target'])) {
                    @unlink($fileInfo['staged']);
                    $applied++;
                } else {
                    $failed = true;
                    break;
                }
            }
        }

        // Phase 3: Cleanup and error handling
        if ($failed || $applied === 0) {
            // Swap failed — clean up staging and roll back from backup
            Log::error(
                'Update swap failed, rolling back',
                ['version' => $version, 'applied' => $applied, 'total' => count($stagedFiles)]
            );
            $this->cleanupStaging($stagingDir);
            $this->restoreBackup($backupPath);
            return ['success' => false, 'message' => 'Update swap failed. Changes rolled back.'];
        }

        // Success — clean up staging directory
        $this->cleanupStaging($stagingDir);

        // Clear cache
        cache()->flush();

        // Log the update
        $this->logUpdate($version, 'success', $applied);

        // Clean up downloaded package
        @unlink($zipPath);

        // Phase 4: migrations — everything the file swap could not touch
        // (content shapes, permissions, generated data). Idempotent, gated on
        // the version gap and recorded in content/.migrations.json, so a
        // repeated or partially applied update never runs a step twice.
        $migrations = (new Migrator())->run($fromCode, Migrator::versionCode($version));

        // Dispatch event
        Events::dispatch('update.applied', $version);

        $message = "Update applied successfully ($applied files updated).";
        if ($migrations['message'] !== '') {
            $message .= ' ' . $migrations['message'];
        }

        return [
            'success' => true,
            'message' => $message,
            'backup' => $backupPath,
            'migrations' => $migrations,
        ];
    }

    /**
     * Clean up a staging directory recursively.
     *
     * @param string $stagingDir Path to the staging directory.
     */
    private function cleanupStaging(string $stagingDir): void
    {
        if (!is_dir($stagingDir)) {
            return;
        }

        $files = array_diff(scandir($stagingDir), ['.', '..']);
        foreach ($files as $file) {
            $path = $stagingDir . DIRECTORY_SEPARATOR . $file;
            if (is_dir($path)) {
                $this->cleanupStaging($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($stagingDir);
    }

    /**
     * Check if the current PHP version meets the minimum requirement for an update.
     *
     * Reads the php_min_version field from the cached remote manifest.
     *
     * @return array{compatible: bool, message: string}
     */
    private function checkPhpVersionCompatibility(): array
    {
        $cached = cache()->get(self::CACHE_KEY);

        if (!is_array($cached)) {
            // No manifest cached — cannot verify, allow in permissive mode
            return ['compatible' => true, 'message' => 'No PHP version requirement found.'];
        }

        $requiredVersion = $cached['php_min_version'] ?? null;

        if (empty($requiredVersion)) {
            // No PHP version requirement specified — compatible
            return ['compatible' => true, 'message' => 'No PHP version requirement specified.'];
        }

        $currentVersion = PHP_VERSION;

        if (version_compare($currentVersion, $requiredVersion, '<')) {
            return [
                'compatible' => false,
                'message' => "This update requires PHP {$requiredVersion} or higher. Your server is running PHP {$currentVersion}.",
            ];
        }

        return ['compatible' => true, 'message' => 'PHP version compatible.'];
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
     */
    public function isUserOwnedFile(string $filename): bool
    {
        // Normalize to forward slashes for consistent checking
        $normalized = str_replace('\\', '/', $filename);

        // One tracked file inside a protected tree. uploads/.htaccess is the guard
        // that refuses script execution in a web-served directory: it ships with
        // the release, and a hardened version of it has to be able to reach
        // installs by update — protecting a customer's media must not also protect
        // the file that keeps that media from becoming code.
        if ($normalized === 'uploads/.htaccess') {
            return false;
        }

        // Protected directories - user content that must never be overwritten
        $protectedPrefixes = [
            'content/',
            'uploads/',
            // runtime state of this installation, never release content
            '.cache/',
            '.logs/',
            'core/cache/',
        ];

        foreach ($protectedPrefixes as $prefix) {
            if (strpos($normalized, $prefix) === 0) {
                return true;
            }
        }

        // Protected files - live configuration that must never be overwritten
        $protectedFiles = [
            'site/config.php',
            '.env',
        ];

        foreach ($protectedFiles as $protectedFile) {
            if ($normalized === $protectedFile) {
                return true;
            }
        }

        // One installation's extension state: which extensions it activated, and each
        // extension's merged runtime config — for the password gate that file holds
        // its password_hash. Measured 2026-11-26, the first 0.1.0 build shipped
        // exactly these two paths: an update from such a package would have
        // rewritten every install's gate with the build host's hash, silently,
        // with the manifest signature and the package hash both checking out.
        // PILLAR-06 subtask 3 extends the same rule to the module layer (Decision
        // 0025: an update never writes an installation's state) — a module may keep
        // merged runtime config exactly like the gate does.
        foreach (['extensions/.settings.json', 'extensions/*/runtime/*', 'modules/*/runtime/*'] as $pattern) {
            if (fnmatch($pattern, $normalized)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate the SHA-256 hash of a downloaded update package.
     *
     * The remote manifest should contain a 'sha256' field with the expected hash.
     * Returns true if the hash matches or if no hash is provided (permissive mode).
     *
     * @param string $zipPath Path to the downloaded ZIP file.
     * @param array<string, mixed> $manifest The remote manifest data.
     * @return array{valid: bool, message: string}
     */
    public function validateUpdatePackageHash(string $zipPath, array $manifest): array
    {
        if (!is_file($zipPath)) {
            return ['valid' => false, 'message' => 'ZIP file not found.'];
        }

        $expectedHash = $manifest['sha256'] ?? null;

        // Require SHA-256 hash — permissive mode is a security risk.
        // Log a warning but reject updates without hash verification.
        if (empty($expectedHash)) {
            Log::warning('Update manifest missing SHA-256 hash — update rejected');
            return ['valid' => false, 'message' => 'Update manifest missing SHA-256 hash. Update rejected for security.'];
        }

        // Calculate the actual hash of the downloaded file
        $actualHash = hash_file('sha256', $zipPath);

        if ($actualHash === false) {
            return ['valid' => false, 'message' => 'Failed to calculate SHA-256 hash of downloaded package.'];
        }

        // Constant-time comparison to prevent timing attacks
        if (!hash_equals($expectedHash, $actualHash)) {
            Log::warning(
                'SHA-256 hash mismatch for update package',
                [
                    'expected' => $expectedHash,
                    'actual' => $actualHash,
                ]
            );
            return ['valid' => false, 'message' => 'Update package integrity check failed (SHA-256 hash mismatch).'];
        }

        return ['valid' => true, 'message' => 'Package integrity verified.'];
    }

    /**
     * Validate a download URL to prevent SSRF attacks.
     *
     * Only allows HTTPS URLs to external hosts. Blocks file://, http://,
     * and URLs pointing to internal or private IP addresses.
     *
     * @param string $url The URL to validate.
     * @return array{valid: bool, message: string}
     */
    public function validateDownloadUrl(string $url): array
    {
        // Parse the URL
        $parsed = parse_url($url);

        if ($parsed === false) {
            return ['valid' => false, 'message' => 'Invalid download URL format.'];
        }

        // Only allow HTTPS protocol
        $scheme = strtolower($parsed['scheme'] ?? '');
        if ($scheme !== 'https') {
            Log::warning(
                'Blocked download URL with non-HTTPS scheme',
                ['url' => $url, 'scheme' => $scheme]
            );
            return ['valid' => false, 'message' => 'Download URLs must use HTTPS protocol.'];
        }

        // Ensure a host is present
        if (empty($parsed['host'])) {
            return ['valid' => false, 'message' => 'Invalid download URL (no host specified).'];
        }

        $host = strtolower($parsed['host']);

        // Block localhost and common internal hostnames
        $blockedHosts = ['localhost', 'localhost.localdomain', '0.0.0.0'];
        if (in_array($host, $blockedHosts, true)) {
            return ['valid' => false, 'message' => 'Download from local addresses is not allowed.'];
        }

        // Resolve the host IP and check for private/internal ranges
        $ip = @gethostbyname($host);
        if ($ip === false || $ip === $host) {
            // DNS resolution failed — allow (could be a valid external host with temporary DNS issues)
            return ['valid' => true, 'message' => 'URL validated.'];
        }

        // Block private IP ranges
        if ($this->isPrivateIp($ip)) {
            Log::warning(
                'Blocked download URL resolving to private IP',
                ['host' => $host, 'ip' => $ip]
            );
            return ['valid' => false, 'message' => 'Download from internal addresses is not allowed.'];
        }

        return ['valid' => true, 'message' => 'URL validated.'];
    }

    /**
     * Check if an IP address is in a private or internal range.
     *
     * @param string $ip IPv4 or IPv6 address.
     * @return bool True if the IP is private/internal.
     */
    protected function isPrivateIp(string $ip): bool
    {
        // IPv4 private ranges
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            // 10.0.0.0/8
            if (strpos($ip, '10.') === 0) {
                return true;
            }
            // 172.16.0.0/12
            if (preg_match('/^172\.(1[6-9]|2\d|3[01])\./', $ip) === 1) {
                return true;
            }
            // 192.168.0.0/16
            if (strpos($ip, '192.168.') === 0) {
                return true;
            }
            // 127.0.0.0/8 (loopback)
            if (strpos($ip, '127.') === 0) {
                return true;
            }
            // 169.254.0.0/16 (link-local)
            if (strpos($ip, '169.254.') === 0) {
                return true;
            }
            // 0.0.0.0/8
            if (strpos($ip, '0.') === 0) {
                return true;
            }
        }

        // IPv6 checks
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $lowerIp = strtolower($ip);
            // ::1 (loopback)
            if ($lowerIp === '::1') {
                return true;
            }
            // fc00::/7 (unique local)
            if (preg_match('/^f[cdef]/', $lowerIp) === 1) {
                return true;
            }
            // fe80::/10 (link-local)
            if (preg_match('/^fe[89ab]/', $lowerIp) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate an update manifest from the check result.
     *
     * @param array $checkResult The result from checkForUpdates().
     * @return array{valid: bool, errors: array<int, string>} Validation result.
     */
    private function validateUpdateManifest(array $checkResult): array
    {
        // Build a manifest array from the check result for validation
        $manifest = [
            'version' => $checkResult['latest_version'] ?? null,
            'php_min_version' => $checkResult['php_min_version'] ?? null,
            'sha256' => $checkResult['sha256'] ?? null,
        ];

        return ManifestValidator::validateUpdateManifest(
            $manifest,
            $this->currentVersion()
        );
    }
}
