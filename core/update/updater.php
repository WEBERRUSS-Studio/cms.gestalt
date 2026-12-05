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
     * Cache key for the release-platform channel check.
     */
    private const CACHE_KEY = 'update_channel_check';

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
     * Ask the release platform which release this installation's channel offers.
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
        $cached = cache()->get(self::CACHE_KEY);

        if (self::cacheIsFresh($cached)) {
            $result = $this->formatCheck((array) $cached);
            Events::dispatch('update.checked', $result);

            return $result;
        }

        $check = $this->channelResult();

        if ($check['ok']) {
            $check['checked_at'] = date('c');
            cache()->set(self::CACHE_KEY, $check, self::CACHE_TTL);
        } elseif (is_array($cached)) {
            // The platform is unreachable. Answer from the last known state and
            // say so — "you are current" would be a lie the panel tells itself.
            $check = $this->withStaleness((array) $cached);
        }

        $result = $this->formatCheck($check);
        Events::dispatch('update.checked', $result);

        return $result;
    }

    /**
     * Run the channel check. A failure is reported, never softened into
     * "no update available".
     *
     * @return array<string, mixed>
     */
    private function channelResult(): array
    {
        try {
            return UpdateChannel::fromConfig()->check();
        } catch (\Throwable $e) {
            Log::warning('Update channel check failed', ['reason' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'the update channel could not be reached.'];
        }
    }

    /**
     * @param mixed $cached
     */
    private static function cacheIsFresh($cached): bool
    {
        return is_array($cached)
            && isset($cached['checked_at'])
            && time() - strtotime((string) $cached['checked_at']) < self::CACHE_TTL;
    }

    /**
     * @param array<string, mixed> $check
     * @return array<string, mixed>
     */
    private function withStaleness(array $check): array
    {
        $check['stale'] = true;

        return $check;
    }

    /**
     * Turn a channel check into the payload the API endpoints and the panel read.
     *
     * @param array<string, mixed> $check
     * @return array<string, mixed>
     */
    private function formatCheck(array $check): array
    {
        $ok = (bool) ($check['ok'] ?? false);
        $available = (bool) ($check['update_available'] ?? false);
        $latest = isset($check['latest_version']) ? (string) $check['latest_version'] : null;
        $channel = (string) ($check['channel'] ?? UpdateChannel::DEFAULT_CHANNEL);

        if (!$ok) {
            $message = 'Unable to check for updates: ' . ($check['error'] ?? 'the update platform did not answer.');
        } elseif ($available) {
            $message = sprintf('Update available: version %s on the %s channel.', (string) $latest, $channel);
        } else {
            $message = sprintf('You are running the latest version on the %s channel.', $channel);
        }

        return [
            'success' => $ok,
            'current_version' => (string) ($check['current_version'] ?? $this->currentVersion()),
            'latest_version' => $latest,
            'update_available' => $available,
            'channel' => $channel,
            'release_id' => $check['release_id'] ?? null,
            'artifact_id' => $check['artifact_id'] ?? null,
            'filename' => $check['filename'] ?? null,
            'sha256' => $check['sha256'] ?? null,
            'signing_key_id' => $check['key_id'] ?? null,
            'requirements' => is_array($check['requirements'] ?? null) ? $check['requirements'] : [],
            'release_notes' => $this->releaseNotes($check['release_notes'] ?? null),
            'published_at' => $check['published_at'] ?? null,
            'last_checked' => $check['checked_at'] ?? null,
            'stale' => (bool) ($check['stale'] ?? false),
            'message' => $message,
        ];
    }

    /**
     * Release notes arrive as Markdown from the platform; the panel renders a
     * list, so the note lines are handed through as they were written.
     *
     * @return array<int, string>
     */
    private function releaseNotes(?string $notes): array
    {
        if ($notes === null || trim($notes) === '') {
            return [];
        }

        $lines = preg_split('/\R/', trim($notes)) ?: [];

        return array_values(array_filter(
            array_map('trim', $lines),
            static fn (string $line): bool => $line !== ''
        ));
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
            'channel' => $result['channel'] ?? \gestalt\UpdateChannel::DEFAULT_CHANNEL,
            'checked_at' => date('c'),
        ];
        cache()->set($notificationCacheKey, $cacheData, $ttl);

        return [
            'success' => true,
            'current_version' => $this->currentVersion(),
            'latest_version' => $result['latest_version'] ?? null,
            'update_available' => $result['update_available'] ?? false,
            'channel' => $result['channel'] ?? UpdateChannel::DEFAULT_CHANNEL,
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
                'channel' => $result['channel'],
                'release_id' => $result['release_id'],
                'filename' => $result['filename'],
                'release_notes' => $result['release_notes'],
            ];
        }
        return null;
    }

    /**
     * The platform client, used for the download side of an update. The check
     * reaches the platform through UpdateChannel, which builds the same client.
     */
    private function platform(): PlatformClient
    {
        return PlatformClient::fromConfig();
    }

    /**
     * The directory that holds a downloaded package between download and apply.
     */
    private function updatesDir(): string
    {
        $dir = defined('BASE_PATH')
            ? BASE_PATH . DIRECTORY_SEPARATOR . '.updates'
            : sys_get_temp_dir();

        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * Where the package for a version is staged between download and apply.
     *
     * The version becomes part of a filename, so it is validated before it is
     * used: a request parameter must never steer a path.
     */
    private function updatePackagePath(string $version): string
    {
        if (!ManifestValidator::isValidSemVer($version)) {
            throw new \InvalidArgumentException('An update version must be a valid SemVer string.');
        }

        return $this->updatesDir() . DIRECTORY_SEPARATOR . 'update-' . $version . '.zip';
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

        // The check result carries the digest and the release id; both are
        // needed before anything is fetched.
        $checkResult = $this->checkForUpdates();

        if (!($checkResult['update_available'] ?? false)) {
            return ['success' => false, 'message' => 'No update available to download.'];
        }

        if (($checkResult['latest_version'] ?? null) !== $version) {
            return ['success' => false, 'message' => 'Requested version is not available on this channel.'];
        }

        // Downgrade and format guard before a byte is fetched.
        $manifestValidation = $this->validateUpdateManifest($checkResult);
        if (!$manifestValidation['valid']) {
            return [
                'success' => false,
                'message' => 'Update refused: ' . implode(', ', $manifestValidation['errors']),
            ];
        }

        $releaseId = $checkResult['release_id'] ?? null;

        if (!is_string($releaseId) || $releaseId === '') {
            return ['success' => false, 'message' => 'The update channel named no release to download.'];
        }

        $artifactId = is_string($checkResult['artifact_id'] ?? null) ? $checkResult['artifact_id'] : null;
        $client = $this->platform();

        // The signed URL lives only in this call: TTL is at most 300 s and the
        // platform forbids persisting it (a stale capability must not outlive
        // the release it points at).
        $download = $client->requestDownload($releaseId, $artifactId);

        if (!$download['ok']) {
            return ['success' => false, 'message' => $download['error'] ?? 'The update platform refused the download.'];
        }

        // Both answers must describe the same artifact. The check announced this
        // digest; the download may not quietly hand over another one.
        if (!is_string($checkResult['sha256'])
            || !hash_equals($checkResult['sha256'], (string) $download['sha256'])) {
            return ['success' => false, 'message' => 'The download does not match the release the update channel announced.'];
        }

        $zipPath = $this->updatePackagePath($version);
        $transfer = $client->downloadToFile((string) $download['signed_url'], $zipPath);

        if (!$transfer['ok']) {
            return ['success' => false, 'message' => $transfer['error'] ?? 'Failed to download update package.'];
        }

        $verified = ArtifactVerifier::verify(
            $zipPath,
            $download['sha256'],
            ['key_id' => $download['key_id'], 'signature' => $download['signature']],
            ArtifactVerifier::trustedKeys()
        );

        if (!$verified['valid']) {
            @unlink($zipPath);
            @unlink($zipPath . '.sha256');

            return ['success' => false, 'message' => $verified['message']];
        }

        // Sidecar for apply(): the ZIP must still be the verified bytes then.
        @file_put_contents($zipPath . '.sha256', (string) $verified['sha256'], LOCK_EX);

        return [
            'success' => true,
            'message' => 'Update package downloaded; SHA-256 and signature verified.',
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

        $tempDir = $this->updatesDir();

        if (!ManifestValidator::isValidSemVer($version)) {
            return ['success' => false, 'message' => 'An update version must be a valid SemVer string.'];
        }

        $zipPath = $this->updatePackagePath($version);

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
