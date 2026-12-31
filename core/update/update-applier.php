<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - update applier
 *
 * The apply side of the update layer (QUALITY-08 — the row's apply half):
 * the mechanics of getting a package onto disk — the download verification,
 * the staging extraction, the security refusals, the atomic swap, the
 * rollback-from-backup on failure, and the migration run that follows.
 *
 * The seam is chosen by WHY IT CHANGES: this side changes for
 * update-mechanism reasons (what a package carries, how it is staged and
 * swapped). Everything that changes for another reason stays where it is:
 * the guard (selfUpdateBlockedReason — the installation's answer to "may
 * this self-update at all"), the check side (UpdateChecker, split 6), the
 * backup seam (UpdateBackup, split 7), the log (logUpdate/getUpdateLog),
 * and rollback — which joins the backup with the update LOG (split 7's
 * recorded reason). Updater's entry points keep their names as per-call
 * delegation (split 5's pattern); the net that proves the move is
 * UpdaterApplySideBehaviourTest — it must stay green UNCHANGED.
 *
 * The three collaborators arrive per call (split 5's shape): the manager
 * (guard, check side, current version), the backup store, and the log as a
 * closure — logUpdate is private to Updater by design (split 7 kept it
 * there), so the seam hands it over rather than widening it.
 */
class UpdateApplier
{
    private Updater $updater;

    private UpdateBackup $backup;

    /** @var \Closure(string, string, int): void */
    private \Closure $logUpdate;

    /** The verify-then-stage seam (QUALITY-63). */
    private UpdateStaging $staging;

    public function __construct(Updater $updater, UpdateBackup $backup, \Closure $logUpdate)
    {
        $this->updater = $updater;
        $this->backup = $backup;
        $this->logUpdate = $logUpdate;
        $this->staging = new UpdateStaging();
    }

    /**
     * Download an update package.
     *
     * @param string $version Version to download.
     * @return array{success: bool, message: string, path?: string}
     */
    public function downloadUpdate(string $version): array
    {
        if (($blocked = $this->updater->selfUpdateBlockedReason()) !== null) {
            return ['success' => false, 'message' => $blocked];
        }

        // The check result carries the digest and the release id; both are
        // needed before anything is fetched.
        $checkResult = $this->updater->checkForUpdates();

        if (!$checkResult['update_available']) {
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
        $client = $this->gitHubReleasesClient();

        // Resolve the release and its signed metadata again. The check and the
        // download must describe the same artifact before any ZIP byte is trusted.
        $download = $client->requestDownload($releaseId, $artifactId);

        if (!$download['ok']) {
            return ['success' => false, 'message' => $download['error'] ?? 'GitHub Releases refused the download.'];
        }

        // Both answers must describe the same artifact. The check announced this
        // digest; the download may not quietly hand over another one.
        if (!is_string($checkResult['sha256'])
            || !hash_equals($checkResult['sha256'], (string) $download['sha256'])) {
            return ['success' => false, 'message' => 'The download does not match the release the update channel announced.'];
        }
        if (!is_string($checkResult['signing_key_id'] ?? null)
            || !hash_equals($checkResult['signing_key_id'], (string) $download['key_id'])) {
            return ['success' => false, 'message' => 'The download signing key does not match the release the update channel announced.'];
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
    /**
     * The apply flow's orchestrator (QUALITY-63): named seams only — the
     * staging half is UpdateStaging, the swap/rollback decision lives here.
     * The flow is written out in apply-flow.md next to this file.
     */
    public function applyUpdate(string $version): array
    {
        if (($blocked = $this->updater->selfUpdateBlockedReason()) !== null) {
            return ['success' => false, 'message' => $blocked];
        }

        // Version code before the swap: after the files are replaced the old
        // number is gone, but the migration chain needs to know where we came
        // from. (The PHP constants in this request still hold the old values.)
        $fromCode = Migrator::versionCode(GESTALT_VERSION);

        $pre = $this->preflight($version);
        if (($pre['error'] ?? null) !== null) {
            return $pre['error'];
        }
        $zipPath = $pre['zipPath'];
        $realBaseDir = $pre['realBaseDir'];
        $backupPath = $pre['backupPath'];
        $stagingDir = $pre['stagingDir'];

        $staged = $this->staging->stagePackage($zipPath, $stagingDir, $realBaseDir,
            fn (string $filename): bool => $this->isUserOwnedFile($filename));
        if (($staged['error'] ?? null) !== null) {
            // QUALITY-66 — the audit hook named at declaration time finally
            // fires: an attempt that reached staging and failed is an update
            // that failed (the input refusals above stay silent — they are
            // answers, not failed attempts).
            Events::dispatch(
                HookNames::UPDATE_FAILED,
                ['version' => $version, 'message' => (string) ($staged['error']['message'] ?? 'Update failed.')]
            );
            // Security refusals roll the backup back; extraction failures
            // before any write only cleaned staging (the flag carries it).
            if ($staged['rollback']) {
                $this->backup->restoreBackup($backupPath);
            }
            return $staged['error'];
        }

        $swap = $this->swapStagedFiles($staged['stagedFiles']);
        if ($swap['failed']) {
            return $this->rollbackSwap($stagingDir, $backupPath, $version, $swap['applied'], count($staged['stagedFiles']));
        }

        $this->staging->cleanupStaging($stagingDir);
        return $this->finishApplied($zipPath, $version, $swap['applied'], $fromCode, $backupPath);
    }

    /**
     * The pre-flight, in the original order and with the original answers:
     * package verification, the base directory the swap may write inside,
     * the PHP version gate, the backup (BEFORE any change), and the staging
     * directory Phase 1 extracts into. Either the error to answer or every
     * path the next seams need.
     *
     * @return array<string,mixed>
     */
    private function preflight(string $version): array
    {
        // The SemVer gate comes before the path derivation — the derivation
        // throws on a malformed version, and the answer must stay a refusal
        // (pinned: "an invalid version is refused before anything else").
        if (!ManifestValidator::isValidSemVer($version)) {
            return ['error' => ['success' => false, 'message' => 'An update version must be a valid SemVer string.']];
        }

        $zipPath = $this->updatePackagePath($version);
        if (($error = $this->staging->verifyPackage($version, $zipPath)) !== null) {
            return ['error' => $error];
        }

        $realBaseDir = $this->validatedBaseDir();
        if ($realBaseDir === false) {
            return ['error' => ['success' => false, 'message' => 'Invalid base directory.']];
        }

        $phpCheck = $this->checkPhpVersionCompatibility();
        if (!$phpCheck['compatible']) {
            return ['error' => ['success' => false, 'message' => $phpCheck['message']]];
        }

        // Create backup before any changes
        $backupPath = $this->backup->createBackup();
        if ($backupPath === false) {
            return ['error' => ['success' => false, 'message' => 'Failed to create backup. Aborting update.']];
        }

        // Phase 1: Extract to staging directory (non-destructive)
        $stagingDir = $this->staging->createStagingDir($this->updatesDir(), $version);
        if ($stagingDir === null) {
            return ['error' => ['success' => false, 'message' => 'Failed to create staging directory. Aborting update.']];
        }

        return ['zipPath' => $zipPath, 'realBaseDir' => $realBaseDir, 'backupPath' => $backupPath, 'stagingDir' => $stagingDir];
    }

    /**
     * The installation side of the pre-flight: the base directory the staged
     * files may land inside, resolved once. False means "no swap may even be
     * planned" — the caller answers 'Invalid base directory.'.
     */
    private function validatedBaseDir(): string|false
    {
        // Validate base directory
        $baseDir = defined('BASE_PATH') ? BASE_PATH : __DIR__ . DIRECTORY_SEPARATOR . '..';
        $realBaseDir = realpath($baseDir);
        if ($realBaseDir === false || !is_dir($realBaseDir)) {
            return false;
        }

        return $realBaseDir;
    }

    /**
     * Phase 2 of the apply flow: move every staged file onto its target,
     * rename() first and a copy/unlink fallback when the two directories
     * cross filesystems. Returns how many landed and whether the walk
     * stopped early.
     *
     * ($applied === 0 is unreachable here: $failed false means the loop
     * completed, and every completed iteration incremented — the count
     * guard in the staging seam proved the list non-empty. ARCH-13 batch 3.)
     *
     * @param list<array{staged: string, target: string}> $stagedFiles
     * @return array{applied: int, failed: bool}
     */
    private function swapStagedFiles(array $stagedFiles): array
    {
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

        return ['applied' => $applied, 'failed' => $failed];
    }

    /**
     * The failure arm of Phase 3: name the roll in the error log, clear the
     * staging directory, restore the backup, answer the fixed message.
     */
    private function rollbackSwap(string $stagingDir, string $backupPath, string $version, int $applied, int $total): array
    {
        Log::error(
            'Update swap failed, rolling back',
            ['version' => $version, 'applied' => $applied, 'total' => $total]
        );
        Events::dispatch(
            HookNames::UPDATE_FAILED,
            ['version' => $version, 'message' => 'Update swap failed. Changes rolled back.']
        );
        $this->staging->cleanupStaging($stagingDir);
        $this->backup->restoreBackup($backupPath);
        return ['success' => false, 'message' => 'Update swap failed. Changes rolled back.'];
    }

    /**
     * The success tail of the apply flow: cache flush, the update log, the
     * consumed package, then Phase 4 — migrations, everything the file swap
     * could not touch (content shapes, permissions, generated data).
     * Idempotent, gated on the version gap and recorded in
     * content/.migrations.json, so a repeated or partially applied update
     * never runs a step twice.
     *
     * @return array<string,mixed>
     */
    private function finishApplied(string $zipPath, string $version, int $applied, int $fromCode, string $backupPath): array
    {
        // Clear cache
        cache()->flush();

        // Log the update
        ($this->logUpdate)($version, 'success', $applied);

        // Clean up downloaded package
        @unlink($zipPath);

        $migrations = (new Migrator())->run($fromCode, Migrator::versionCode($version));

        // Dispatch event
        Events::dispatch(HookNames::UPDATE_APPLIED, $version);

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
     * The GitHub client used for the download side of an update. The check
     * reaches GitHub through UpdateChannel, which builds the same client.
     */
    private function gitHubReleasesClient(): GitHubReleasesClient
    {
        return GitHubReleasesClient::fromConfig();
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
     * Check if the current PHP version meets the minimum requirement for an update.
     *
     * Reads the php_min_version field from the cached remote manifest.
     *
     * @return array{compatible: bool, message: string}
     */
    private function checkPhpVersionCompatibility(): array
    {
        // The manifest is written by UpdateChecker's channel check — its key
        // is the contract (ARCH-01 finding 3: this read `self::CACHE_KEY`,
        // which Updater never defined).
        $cached = cache()->get(UpdateChecker::CACHE_KEY);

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
     * Clean up a staging directory recursively.
     *
     * @param string $stagingDir Path to the staging directory.
     */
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
            $this->updater->currentVersion()
        );
    }
}
