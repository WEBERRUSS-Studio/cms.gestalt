<?php

declare(strict_types=1);

/**
 * gestalt - file-IO and lock helpers
 *
 * GODFILE-09 split: the atomic-IO + lock domain out of the helpers grab bag —
 * atomicFilePutContents (temp-write-rename), withContentWriteLock (the content
 * sidecar lock, C55), site_config_file (the one config address) and
 * withSiteConfigLock (the config read-modify-write lock). They reference each
 * other, so they move together. Function hosts like helpers.php itself: no
 * classes, no imports; helpers.php require_once's this file, callers never
 * notice. Signatures unchanged.
 */

if (!function_exists('writeContentsToHandle')) {
    /**
     * Write the whole payload to an open handle — and accept ONLY the
     * complete write (QUALITY-72).
     *
     * Under disk pressure `fwrite()` commonly SUCCEEDS SHORT: it returns a
     * count below `strlen($data)`, not false. Treating that as success
     * renames a truncated buffer over the real content file while the
     * caller reads the count as written — the measured heart of the
     * atomic-write promise broken. A short write, a failed write and a
     * failed flush are all failure here; the caller closes the handle and
     * removes the temp file.
     *
     * @param resource $handle A handle opened for writing.
     * @param string $data The payload.
     * @return int|false Bytes written on a complete write, false otherwise.
     */
    function writeContentsToHandle($handle, string $data): int|false
    {
        $bytes = @fwrite($handle, $data);
        if ($bytes === false || $bytes !== strlen($data)) {
            return false;
        }
        if (@fflush($handle) === false) {
            return false;
        }
        return $bytes;
    }
}

if (!function_exists('atomicFilePutContents')) {
    /**
     * Atomically write data to a file using a temp file and rename.
     *
     * Writes to a temporary file in the same directory, then atomically
     * renames it to the target filename to prevent partial writes. A short
     * write at the handle seam aborts before the rename
     * (writeContentsToHandle, QUALITY-72) — the target keeps its bytes.
     * There is deliberately no lock flag: a lock taken on the temporary file
     * this function is about to rename excludes nobody - no other process ever
     * opens that path, and rename() is not blocked by a lock on the destination.
     * A caller that must serialise a read-modify-write wraps it in
     * withContentWriteLock(); the rename here guarantees only that no partial
     * file is ever visible.
     *
     * The rename's `copy()` fallback is NOT atomic — it exists for the
     * cross-filesystem case (a temp that cannot rename onto the target). The
     * temp is created in the target's own directory, so no shipped hosting
     * has taken that path in measurement; it stays as the refusal-last
     * resort, and a caller must not assume atomicity when it does.
     *
     * @param string $filename The target file path.
     * @param string $data The data to write.
     * @return int|false Number of bytes written, or false on failure.
     */
    // The unguarded mkdir warning would leak into the degraded-cache render
    // (the store-missing path QUALITY-75 made survivable) — the failure
    // returns false below; the caller decides.
    function atomicFilePutContents(string $filename, string $data): int|false
    {
        $dir = dirname($filename);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true)) {
                return false;
            }
        }

        // Create temp file in the same directory for atomic rename.
        // @ Suppresses PHP 8.1+ warning about tempnam() outside system tmp.
        $tmpFile = @tempnam($dir, '.atomic_');
        if ($tmpFile === false) {
            return false;
        }

        $handle = @fopen($tmpFile, 'w');
        if ($handle === false) {
            @unlink($tmpFile);
            return false;
        }

        $bytes = writeContentsToHandle($handle, $data);
        if ($bytes === false) {
            fclose($handle);
            @unlink($tmpFile);
            return false;
        }
        if (@fclose($handle) === false) {
            // An fclose error must not reach the rename path either —
            // buffered bytes can still be lost after a good fwrite.
            @unlink($tmpFile);
            return false;
        }

        // Atomic rename to target
        if (!@rename($tmpFile, $filename)) {
            // Fallback: try copying if rename fails (cross-filesystem)
            if (!@copy($tmpFile, $filename)) {
                        @unlink($tmpFile);
                        return false;
            }
            @unlink($tmpFile);
        }

        // tempnam() creates files with 0600 — set group-readable permissions
        // so that both the web process and the CLI user can read the file.
        @chmod($filename, 0664);

        return $bytes;
    }
}

if (!function_exists('encodeBlockFieldValue')) {
    /**
     * One field value as the content format stores it.
     *
     * Nested data (an array holding arrays or objects) becomes JSON, which is
     * what `Entry::toArray()` decodes back on read; a flat list of scalars stays
     * the comma-separated list the panel and the plain form fields produce. The
     * rule used to live in `Entry::encodeFieldValue()` while `Content` imploded
     * every array — see QUALITY-25 and `BlockFieldWriterTest`.
     *
     * @param mixed $value The field value.
     * @return string The value as FrontmatterWriter emits it.
     */
    function encodeBlockFieldValue(mixed $value): string
    {
        if (!is_array($value)) {
            return (string) $value;
        }

        foreach ($value as $item) {
            if (is_array($item) || is_object($item)) {
                return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }

        return implode(', ', array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $value));
    }
}

if (!function_exists('renderBlockFields')) {
    /**
     * Write a field array as a frontmatter file — the unified grammar.
     *
     * The write half of the grammar `ContentReader::read()` reads (Decision
     * 0050, FORMAT-02): fields into the `---` fence, the `content` value
     * out into the body. encodeBlockFieldValue() keeps the wire encoding
     * (QUALITY-25), FrontmatterWriter the YAML emission; both classes call
     * this seam, neither may keep an inline rule.
     *
     * @param array<string,mixed> $fields Field name => value.
     * @return string The file shape: fence, then body. Without a final newline.
     */
    function renderBlockFields(array $fields): string
    {
        $encoded = [];
        foreach ($fields as $key => $value) {
            $encoded[$key] = encodeBlockFieldValue($value);
        }

        return \gestalt\utils\FrontmatterWriter::write($encoded);
    }
}

if (!function_exists('withContentWriteLock')) {
    /**
     * Run $mutator while holding the one write lock of a content file.
     *
     * Same reasoning as withSiteConfigLock(): the lock is a sidecar, never the
     * content file itself, because the writers replace that file by rename() -
     * an flock() held on it moves out of the picture exactly when the lock
     * matters. The sidecar keeps the '*.md.lock' name a project's .gitignore
     * already carries.
     *
     * The whole read-modify-write belongs in here. A lock around only the write
     * serialises torn files, not concurrent edits - that narrower lock is what
     * let a second save revert the first writer's field (C55).
     *
     * @param string $targetFile The content file being written.
     * @param callable $mutator Runs under the lock; its return value is returned.
     * @return mixed Whatever the mutator returns (false = write failed).
     */
    function withContentWriteLock(string $targetFile, callable $mutator): mixed
    {
        $handle = @fopen($targetFile . '.lock', 'c');
        if ($handle === false) {
            // Unwriteable sidecar: proceed without serialisation rather than
            // refuse the save - named in the log, not silent.
            error_log('[gestalt] content write lock unavailable: ' . $targetFile . '.lock');
            return $mutator();
        }

        flock($handle, LOCK_EX);
        try {
            return $mutator();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}

if (!function_exists('withCollectionWriteLock')) {
    /**
     * Serialize every identity-changing write in one collection.
     *
     * Unlike withContentWriteLock(), this lock fails closed: an unavailable
     * sidecar must not turn a uniqueness check into a race. The sidecar lives
     * beside the entries because entry files are replaced by rename().
     *
     * @param string $directory The collection directory.
     * @param callable $mutator The complete check-and-write operation.
     * @return mixed The mutator result, or false when the lock is unavailable.
     */
    function withCollectionWriteLock(string $directory, callable $mutator): mixed
    {
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            error_log('[gestalt] collection write lock directory unavailable: ' . $directory);
            return false;
        }

        $handle = @fopen($directory . '/_entries.lock', 'c');
        if ($handle === false) {
            error_log('[gestalt] collection write lock unavailable: ' . $directory . '/_entries.lock');
            return false;
        }
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            error_log('[gestalt] collection write lock could not be acquired: ' . $directory . '/_entries.lock');
            return false;
        }

        try {
            return $mutator();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}

if (!function_exists('site_config_file')) {
    /**
     * The one address of the local site configuration.
     *
     * SITE_CONFIG_FILE is defined by every entry point that defines SITE_DIR,
     * and the test suite defines it as a scratch copy: a test must never write
    * the file that carries the real login credentials. Every
     * reader and writer of the config goes through here — a hand-built
     * SITE_DIR/BASE_PATH . '/config.php' silently bypasses that scratch copy.
     *
     * Auth::configFile() repeats the same resolution so core/security never
     * depends on this file being loaded.
     */
    function site_config_file(): string
    {
        if (defined('SITE_CONFIG_FILE')) {
            return SITE_CONFIG_FILE;
        }
        if (defined('SITE_DIR')) {
            return SITE_DIR . '/config.php';
        }
        return __DIR__ . '/../site/config.php';
    }
}

if (!function_exists('site_managed_file')) {
    /**
     * The one address of the managed-mode flag (Decision 0060).
     *
     * SITE_MANAGED_FILE is defined by every entry point that defines SITE_DIR,
     * and the test suite points it at a scratch path: the suite never reads or
    * writes the real installation state (the test-isolation pattern
     * applied to the flag). ManagedMode is the only reader in core/; the CLI
     * is the only writer (managed:on|off, MGD-04). A hand-built
     * SITE_DIR . '/managed.php' silently bypasses the scratch copy.
     */
    function site_managed_file(): string
    {
        if (defined('SITE_MANAGED_FILE')) {
            return SITE_MANAGED_FILE;
        }
        if (defined('SITE_DIR')) {
            return SITE_DIR . '/managed.php';
        }
        return __DIR__ . '/../site/managed.php';
    }
}

if (!function_exists('site_update_trust_file')) {
    /**
     * The one address of the operator trust anchor (Decision 0064).
     *
     * Same isolation pattern as site_managed_file(): SITE_UPDATE_TRUST_FILE
     * lets the test suite point it at a scratch path, so the suite never reads
     * or writes the real installation's anchor. ArtifactVerifier is the only
     * reader in core/; the `update-trust:*` CLI commands are the only writers.
     * The file returns a key_id => base64 ed25519 public key map; it is backed
     * up by bin/backup.sh (OPR-02, 0064 §6).
     */
    function site_update_trust_file(): string
    {
        if (defined('SITE_UPDATE_TRUST_FILE')) {
            return SITE_UPDATE_TRUST_FILE;
        }
        if (defined('SITE_DIR')) {
            return SITE_DIR . '/update-trust.php';
        }
        return __DIR__ . '/../site/update-trust.php';
    }
}

if (!function_exists('withSiteConfigLock')) {
    /**
     * Run a read-modify-write of site/config.php under an exclusive lock.
     *
     * atomicFilePutContents() makes a single write safe, but the endpoints edit
     * the file as a document: include it, change one user, write the whole thing
     * back. Two overlapping requests therefore start from the same config, and
     * the later rename silently discards the other change — an account created
     * through the panel disappeared without any error being raised anywhere.
     *
     * The mutator receives the config by reference and returns whatever the
     * caller wants back; returning false means "nothing changed" and leaves the
     * file untouched.
     *
     * @param callable(array&):mixed $mutator    edits the config in place
     * @param string|null            $configFile override for tests; defaults to site_config_file()
     * @return mixed the mutator's return value, or false when nothing was written
     */
    function withSiteConfigLock(callable $mutator, ?string $configFile = null): mixed
    {
        if ($configFile === null) {
            $configFile = site_config_file();
        }

        if (!is_file($configFile)) {
            return false;
        }

        // A lock file next to the config, not the config itself: the writers
        // replace the latter by rename, which would move an flock() held on it
        // out of the picture exactly when the lock matters.
        $lockHandle = @fopen($configFile . '.lock', 'c');
        if ($lockHandle !== false) {
            flock($lockHandle, LOCK_EX);
        }

        try {
            // Another process may have renamed the file while this one waited,
            // so the cached stat has to go before the read.
            clearstatcache(true, $configFile);
            $config = include $configFile;
            if (!is_array($config)) {
                $config = [];
            }

            $result = $mutator($config);
            if ($result === false) {
                return false;
            }

            $php = "<?php\n\nreturn " . var_export($config, true) . ";\n";
            if (atomicFilePutContents($configFile, $php) === false) {
                return false;
            }

            return $result;
        } finally {
            if ($lockHandle !== false) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        }
    }
}
