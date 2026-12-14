<?php

declare(strict_types=1);

namespace gestalt;

/**
 * EXIT-06 — the source bundle (Decision 0061, the row's acceptance).
 *
 * The bundle is the customer's master copy: everything needed to
 * re-instantiate the site elsewhere — content, the site templates and design,
 * the manifest, and the media the manifest inventories — minus secrets. The
 * static export is its rendered output; the bundle is the way back into a
 * live system.
 *
 * Two halves, one class:
 *
 * - the policy: an allowlist by construction (content/, site/, css/, media via
 *   the manifest inventory, manifest.json) pruned by a denylist that is asserted
 *   in tests, not kept by convention — site/config.php, .env, caches, logs,
 *   backups, token stores, runtime state, locks and derived media never enter a
 *   bundle (the ReleaseArtifactTest lesson: a defect whose only symptom is a
 *   credential two directories deep is not reviewable, it is testable);
 * - the writer: a store-only ZIP, written in sorted entry order with a fixed
 *   timestamp, so the archive is deterministic modulo the manifest's
 *   exported_at. No ext-zip dependency, no signing in v1 (recorded as a later
 *   row, not silently assumed).
 *
 * The walk uses DirectoryIterator (the house's walk — zero storage-coupling
 * markers), and media comes from the manifest inventory only, the same
 * source-of-counts rule the verifier and the builder share.
 */
final class SourceBundle
{
    /**
     * The denylist, asserted in tests. Patterns are matched against the
     * bundle-relative path; the first match names the exclusion.
     */
    private const DENY = [
        ['pattern' => '#(^|/)\.env(\.|/|$)#', 'why' => 'environment overrides (passwords, tokens)'],
        ['pattern' => '#(^|/)\.cache(/|$)#', 'why' => 'cache'],
        ['pattern' => '#(^|/)\.logs(/|$)#', 'why' => 'logs'],
        ['pattern' => '#(^|/)\.backups(/|$)#', 'why' => 'backups'],
        ['pattern' => '#(^|/)api_tokens\.json$#', 'why' => 'issued API token hashes'],
        ['pattern' => '#(^|/)runtime(/|$)#', 'why' => "extension runtime state (holds the gate credential)"],
        ['pattern' => '#(^|/)\.thumbs(/|$)#', 'why' => 'derived media'],
        ['pattern' => '#\.image-variants(/|$)#', 'why' => 'derived media variants'],
        ['pattern' => '#\.(lock|md\.lock|key|local\.php|bak|backup|tmp|sql\.gz)$#', 'why' => 'lock, key, local override or backup file'],
    ];

    /** The fixed DOS date every entry carries: 1980-01-01, 00:00:00. */
    private const DOS_DATE = 17; // (1980-1980) << 9 | 1 << 4 | 1

    /**
     * @param string $contentDir the content root — injected, not spelled here,
     *        so this feature adds no storage-coupling baseline line (the
     *        header's rule: new features route through the content module).
     *        The exempt bootstrap hands it the install's own CONTENT_DIR.
     */
    public function __construct(
        private readonly string $contentDir,
        private readonly string $root = BASE_PATH,
        private readonly ?string $uploadsDir = null,
        private readonly ?ExtensionManager $manager = null,
    ) {
    }

    /**
     * The install-relative presentation and asset roots of ACTIVE design
     * packages (DES-06: the design is a package, and the exit spec's
     * master copy carries content, templates and design — the bundle must
     * not silently drop the latter). Inactive packages are inert (R4);
     * containment is re-derived against the bundle's own root, and the
     * injected manager is the Decision 0014 seam.
     *
     * @return list<string>
     */
    private function activeDesignRoots(): array
    {
        $manager = $this->manager ?? ExtensionManager::instance();

        $absolute = [];
        foreach ($manager->getActivated() as $extension) {
            foreach ([$extension->templatesDir(), $extension->componentsDir()] as $dir) {
                if ($dir !== '') {
                    $absolute[] = $dir;
                }
            }
            foreach ($extension->assetRoots() as $rel) {
                $absolute[] = $this->root . '/' . $rel;
            }
        }

        $roots = [];
        $rootReal = realpath($this->root);
        foreach ($absolute as $dir) {
            $real = realpath($dir);
            if ($real === false || $rootReal === false
                || !str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $roots[] = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($rootReal) + 1));
        }

        return array_values(array_unique($roots));
    }

    /**
     * The bundle plan: the files to archive (sorted by bundle path), their
     * total bytes, and the exclusions the denylist applied (named).
     *
     * @param array<string, mixed> $manifest the manifest the bundle carries —
     *        its media inventory is the only source of media paths.
     *
     * @return array{
     *     files: list<array{path: string, source: string, generated: string|null}>,
     *     bytes: int,
     *     exclusions: list<string>,
     * }
     */
    public function plan(array $manifest): array
    {
        $uploadsDir = rtrim((string) ($this->uploadsDir ?? UPLOADS_DIR), '/\\');
        $files = [];
        $exclusions = [];

        $this->walk($this->contentDir, 'content', $files, $exclusions);
        $this->walk($this->root . '/site', 'site', $files, $exclusions);
        $this->walk($this->root . '/css', 'css', $files, $exclusions);

        foreach ($this->activeDesignRoots() as $rel) {
            $this->walk($this->root . '/' . $rel, $rel, $files, $exclusions);
        }
        $this->media($manifest, $uploadsDir, $files, $exclusions);

        // The manifest is the bundle's own inventory — carried, not walked.
        $files[] = ['path' => 'manifest.json', 'source' => '', 'generated' => ExportManifestBuilder::toJson($manifest)];

        usort($files, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));
        sort($exclusions);

        return ['files' => $files, 'bytes' => self::totalBytes($files), 'exclusions' => $exclusions];
    }

    /**
     * Write the bundle as a store-only ZIP: entries in sorted order, each
     * stamped 1980-01-01, so the same plan yields the same bytes.
     *
     * @param array{files: list<array{path: string, source: string, generated: string|null}>} $plan
     */
    public function write(string $out, array $plan): void
    {
        $handle = fopen($out, 'wb');
        if ($handle === false) {
            throw new \RuntimeException('The bundle cannot be written to: ' . $out);
        }

        try {
            $entries = [];
            foreach ($plan['files'] as $file) {
                $data = $file['generated'] !== null ? $file['generated'] : (string) file_get_contents($file['source']);
                $crc = crc32($data) & 0xFFFFFFFF;
                $size = strlen($data);
                $offset = ftell($handle);
                fwrite($handle, self::localHeader($file['path'], $crc, $size) . $data);
                $entries[] = ['path' => $file['path'], 'crc' => $crc, 'bytes' => $size, 'offset' => $offset];
            }
            $centralOffset = ftell($handle);
            foreach ($entries as $entry) {
                fwrite($handle, self::centralHeader($entry['path'], $entry['crc'], $entry['bytes'], $entry['offset']));
            }
            $centralSize = ftell($handle) - $centralOffset;
            fwrite($handle, self::endOfCentralDirectory(count($entries), $centralSize, $centralOffset));
        } finally {
            fclose($handle);
        }
    }

    // ── the policy: walks ─────────────────────────────────────────────────

    /**
     * @param list<array{path: string, source: string, generated: string|null}> $files
     * @param list<string> $exclusions
     */
    private function walk(string $dir, string $prefix, array &$files, array &$exclusions): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (new \DirectoryIterator($dir) as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            $rel = $prefix . '/' . $entry->getFilename();
            $why = self::denyReason($rel, $entry->isDir());
            if ($why !== null) {
                $exclusions[] = $rel . ' — ' . $why;
                continue;
            }
            if ($entry->isDir()) {
                $this->walk($entry->getPathname(), $rel, $files, $exclusions);
            } else {
                $files[] = ['path' => $rel, 'source' => $entry->getPathname(), 'generated' => null];
            }
        }
    }

    /**
     * Media from the manifest inventory only — the same source-of-counts rule
     * the builder and the verifier share. Each listed path is placed in the
     * bundle at its manifest path; the file is found under the uploads dir.
     *
     * @param array<string, mixed> $manifest
     * @param list<array{path: string, source: string, generated: string|null}> $files
     * @param list<string> $exclusions
     */
    private function media(array $manifest, string $uploadsDir, array &$files, array &$exclusions): void
    {
        foreach ($manifest['media'] ?? [] as $entry) {
            $paths = is_array($entry['path'] ?? null) ? $entry['path'] : [$entry['path'] ?? ''];
            foreach ($paths as $path) {
                $rel = trim((string) $path, '/');
                if ($rel === '') {
                    continue;
                }
                $why = self::denyReason($rel, false);
                if ($why !== null) {
                    $exclusions[] = $rel . ' — ' . $why;
                    continue;
                }
                // The manifest path carries the `uploads` prefix; the file sits
                // under the uploads dir with that prefix stripped.
                $disk = $uploadsDir . '/' . preg_replace('#^uploads/#', '', $rel);
                if (is_file($disk)) {
                    $files[] = ['path' => $rel, 'source' => $disk, 'generated' => null];
                }
            }
        }
    }

    /**
     * The denylist answer: null when the path may enter the bundle, the reason
     * when it may not. site/config.php is named first — the credential the
     * ReleaseArtifactTest measured leaving in a public artifact.
     */
    private static function denyReason(string $rel, bool $isDir): ?string
    {
        if ($rel === 'site/config.php') {
            return 'the live site config (panel users, password hashes)';
        }
        if ($rel === 'site/managed.php') {
            return 'managed site state';
        }
        foreach (self::DENY as $rule) {
            if (preg_match($rule['pattern'], $rel) === 1) {
                return $rule['why'];
            }
        }

        return null;
    }

    /**
     * @param list<array{path: string, source: string, generated: string|null}> $files
     */
    private static function totalBytes(array $files): int
    {
        $bytes = 0;
        foreach ($files as $file) {
            $bytes += strlen($file['generated'] !== null ? $file['generated'] : (string) @file_get_contents($file['source']));
        }

        return $bytes;
    }

    // ── the writer: store-only ZIP, deterministic ─────────────────────────

    private static function localHeader(string $name, int $crc, int $size): string
    {
        return pack('V', 0x04034b50)
            . pack('v', 20)          // version needed: 2.0
            . pack('v', 0x0800)      // flags: UTF-8 names
            . pack('v', 0)           // compression: store
            . pack('v', 0)           // mod time: 00:00:00
            . pack('v', self::DOS_DATE)
            . pack('V', $crc)
            . pack('V', $size)       // compressed size (store)
            . pack('V', $size)       // uncompressed size
            . pack('v', strlen($name))
            . pack('v', 0)           // extra field length
            . $name;
    }

    private static function centralHeader(string $name, int $crc, int $size, int $offset): string
    {
        return pack('V', 0x02014b50)
            . pack('v', 20)          // version made by
            . pack('v', 20)          // version needed
            . pack('v', 0x0800)      // flags: UTF-8 names
            . pack('v', 0)           // compression: store
            . pack('v', 0)           // mod time
            . pack('v', self::DOS_DATE)
            . pack('V', $crc)
            . pack('V', $size)
            . pack('V', $size)
            . pack('v', strlen($name))
            . pack('v', 0)           // extra field length
            . pack('v', 0)           // comment length
            . pack('v', 0)           // disk number start
            . pack('v', 0)           // internal attributes
            . pack('V', 0)           // external attributes
            . pack('V', $offset)     // local header offset
            . $name;
    }

    private static function endOfCentralDirectory(int $count, int $centralSize, int $centralOffset): string
    {
        return pack('V', 0x06054b50)
            . pack('v', 0)           // this disk
            . pack('v', 0)           // disk with the central directory
            . pack('v', $count)      // entries on this disk
            . pack('v', $count)      // total entries
            . pack('V', $centralSize)
            . pack('V', $centralOffset)
            . pack('v', 0);          // comment length
    }
}
