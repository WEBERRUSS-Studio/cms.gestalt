<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - update staging
 *
 * The verify-then-stage seam of the apply side (QUALITY-63, assessment F31):
 * the apply-side package checks, the staging directory, and the ZIP
 * extraction with its security refusals — everything that answers "may this
 * package go to disk, and where do the bytes wait before the swap". Bodies
 * moved verbatim out of UpdateApplier::applyUpdate; the swap, the rollback
 * decision and the backup itself stay where they are (UpdateApplier,
 * UpdateBackup). The net that proves the move is UpdaterApplySideBehaviourTest,
 * unchanged: message texts, gate order and the rollback-vs-clean-only
 * difference between the arms are all pinned there. The flow reads in
 * apply-flow.md.
 */
class UpdateStaging
{
    /**
     * The apply-side package verification, up to extraction: the SemVer
     * shape, the downloaded file's presence, the TOCTOU sidecar check and
     * the ZIP-extension gate. Returns the refusal to answer, or null when
     * the package may be staged.
     *
     * @return array<string,mixed>|null
     */
    public function verifyPackage(string $version, string $zipPath): ?array
    {
        if (!ManifestValidator::isValidSemVer($version)) {
            return ['success' => false, 'message' => 'An update version must be a valid SemVer string.'];
        }

        if (!is_file($zipPath)) {
            return ['success' => false, 'message' => 'Update package not found. Download it first.'];
        }

        // TOCTOU protection: verify the ZIP hash hasn't changed since download.
        // Read the sidecar hash file and compare against current file hash.
        // The sidecar is REQUIRED (SEC-13): the download step writes it on
        // purpose ("Sidecar for apply()" in UpdateApplier::downloadUpdate), so
        // a missing sidecar means the bytes were never certified by the
        // download path. Integrity that cannot be proven did not happen —
        // refuse like a mismatch does.
        $hashSidecar = $zipPath . '.sha256';
        $expectedHash = is_file($hashSidecar) ? trim((string) file_get_contents($hashSidecar)) : '';
        $currentHash = hash_file('sha256', $zipPath);
        if ($expectedHash === '' || $currentHash === false || !hash_equals($expectedHash, $currentHash)) {
            return ['success' => false, 'message' => 'Update package integrity check failed. The file may have been tampered with.'];
        }

        // Check PHP ZIP extension
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'ZIP extension is required to apply updates.'];
        }

        return null;
    }

    /**
     * The staging directory every extracted file waits in — named per version
     * and per run, under the updates directory. Null when it cannot be made.
     *
     * The entropy half comes from a CSPRNG (SEC-13): a clock-shaped name
     * (the old uniqid()) is guessable by a local writer who can reach the
     * updates directory, and the old `@mkdir` + is_dir reuse then handed the
     * staging to whatever path had been pre-created. mkdir() itself refuses
     * an existing path — checked, not silenced, that refusal is structural.
     */
    public function createStagingDir(string $tempDir, string $version): ?string
    {
        $stagingDir = $tempDir . DIRECTORY_SEPARATOR
            . 'staging-' . $version . '-' . bin2hex(random_bytes(8));

        if (!@mkdir($stagingDir, 0700, true)) {
            return null;
        }

        return $stagingDir;
    }

    /**
     * Phase 1 of the apply flow: extract the package to the staging directory
     * (non-destructive — nothing moves onto the live tree here, writes go
     * to the staging directory instead of the filesystem). Every
     * security refusal carries its own answer and its rollback flag: a ZIP
     * that trips a security gate arrives AFTER the backup was made and gets
     * the backup restored (the original's shape), while an open failure or an
     * empty extraction only clears the staging directory.
     *
     * @param \Closure(string): bool $isUserOwned the installation's own
     *                                            predicate (UpdateApplier::isUserOwnedFile)
     * @return array{error?: array<string,mixed>, rollback?: bool, stagedFiles?: list<array{staged: string, target: string}>}
     */
    public function stagePackage(string $zipPath, string $stagingDir, string $realBaseDir, \Closure $isUserOwned): array
    {
        $zip = new \ZipArchive();

        if ($zip->open($zipPath) !== true) {
            $this->cleanupStaging($stagingDir);
            return ['error' => ['success' => false, 'message' => 'Failed to open update package.'], 'rollback' => false];
        }

        $stagedFiles = [];
        $skipped = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);

            if ($filename === false) {
                continue;
            }

            $reason = $this->entryViolation($filename);
            if ($reason === null && $isUserOwned($filename)) {
                $skipped[] = $filename;
                continue;
            }
            if ($reason === null && $this->outsideBaseDir($filename, $realBaseDir)) {
                $reason = 'file outside base directory';
            }
            if ($reason !== null) {
                return $this->refusePackage($zip, $stagingDir, $reason);
            }

            $staged = $this->writeStaged($zip, $i, $filename, $stagingDir, $realBaseDir . DIRECTORY_SEPARATOR . $filename);
            if ($staged !== null) {
                $stagedFiles[] = $staged;
            }
        }

        if (!empty($skipped)) {
            Log::warning('Update package contained user-owned files that were skipped', ['skipped' => $skipped]);
        }
        $zip->close();

        if (count($stagedFiles) === 0) {
            $this->cleanupStaging($stagingDir);
            return ['error' => ['success' => false, 'message' => 'No files were extracted. Update aborted.'], 'rollback' => false];
        }

        return ['stagedFiles' => $stagedFiles];
    }

    /**
     * A security refusal: close the archive, clear the staging directory,
     * and answer the fixed message — with the backup restore flagged, the
     * original's consequence for an attacked package.
     */
    private function refusePackage(\ZipArchive $zip, string $stagingDir, string $reason): array
    {
        $zip->close();
        $this->cleanupStaging($stagingDir);

        return [
            'error' => ['success' => false, 'message' => 'Invalid update package (' . $reason . ').'],
            'rollback' => true,
        ];
    }

    /**
     * The first two security refusals per archive entry, in the original's
     * order: path traversal / null bytes, then absolute paths. The
     * user-owned skip and the containment check sit at the caller — the
     * skip must precede containment, exactly as before the split.
     */
    private function entryViolation(string $filename): ?string
    {
        // Security: prevent path traversal and null bytes
        if (strpos($filename, '..') !== false || strpos($filename, "\0") !== false) {
            return 'path traversal detected';
        }

        // Security: reject absolute paths
        if (strpos($filename, '/') === 0 || strpos($filename, '\\') === 0) {
            return 'absolute path detected';
        }

        return null;
    }

    /**
     * Ensure the file path is within base directory.
     */
    private function outsideBaseDir(string $filename, string $realBaseDir): bool
    {
        $targetPath = $realBaseDir . DIRECTORY_SEPARATOR . $filename;
        $realTargetPath = realpath(dirname($targetPath));

        return $realTargetPath === false || strpos($realTargetPath, $realBaseDir) !== 0;
    }

    /**
     * Copy one archive member into the staging tree, keeping the archive's
     * directory shape. Null when the member is unreadable or unwritable —
     * the original skipped those silently.
     *
     * @return array{staged: string, target: string}|null
     */
    private function writeStaged(\ZipArchive $zip, int $index, string $filename, string $stagingDir, string $targetPath): ?array
    {
        $stagedPath = $stagingDir . DIRECTORY_SEPARATOR . $filename;
        $stagedDir = dirname($stagedPath);
        if (!is_dir($stagedDir)) {
            @mkdir($stagedDir, 0755, true);
        }

        $content = $zip->getFromIndex($index);
        if ($content === false) {
            return null;
        }

        if (file_put_contents($stagedPath, $content) === false) {
            return null;
        }

        return [
            'staged' => $stagedPath,
            'target' => $targetPath,
        ];
    }

    /**
     * Remove a staging directory tree. Recursive — the archive's directory
     * shape was kept while staging, so the cleanup walks it.
     */
    public function cleanupStaging(string $stagingDir): void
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
}
