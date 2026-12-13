<?php

declare(strict_types=1);

namespace gestalt;

/**
 * export:verify — reconciliation and link check over an existing export
 * (EXIT-04, Decision 0061 §3 rule 1: "generated, complete and countable").
 *
 * The manifest is the only inventory an export carries, so verification is
 * manifest-vs-disk, plus an optional manifest-vs-live reconciliation. The
 * doctor's discipline governs every check: a check that cannot run is a
 * failure, never a silent pass.
 *
 * - **Routes** — every manifest route's file exists; no file on disk is
 *   neither a route, a media file, nor the manifest itself.
 * - **Media** — every manifest entry's file matches its sha256 and byte size.
 * - **Links** — every internal href/src resolves to a file inside the export
 *   (directory-index and trailing-slash shapes per the Router's own rule);
 *   external URLs are listed, never judged.
 * - **Live** (opt-in) — a fresh inventory's route/entry/media counts equal
 *   the manifest's; divergence is a failure naming both numbers.
 *
 * The verifier rides the export artefact only — it never walks the content
 * tree itself (the live check delegates that to the builder, the one source
 * of counts). No storage-coupling markers live here: the export directory is
 * walked with RecursiveDirectoryIterator, the house's own walk.
 */
class ExportVerifier
{
    private const MAX_OFFENDERS = 10;

    private string $dir = '';

    /** @var list<string> root-relative file paths under the export, sorted */
    private array $files = [];

    /** @var array<string, mixed>|null */
    private ?array $manifest = null;

    private ?string $manifestError = null;

    public function __construct(private readonly ?string $uploadsDir = null)
    {
    }

    /**
     * Read the manifest and walk the export directory once; every check then
     * reads from this state. A missing or unreadable manifest is recorded,
     * never thrown — the checks report "cannot run" by name.
     */
    public function load(string $dir): void
    {
        $this->dir = rtrim($dir, '/\\');
        $this->files = self::walk($this->dir);
        $this->manifest = null;
        $this->manifestError = null;

        $path = $this->dir . '/manifest.json';
        if (!is_file($path)) {
            $this->manifestError = 'the export carries no manifest.json — there is nothing to reconcile against';

            return;
        }
        $raw = file_get_contents($path);
        $decoded = $raw === false ? null : json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->manifestError = 'manifest.json is not readable JSON — the export is corrupt or hand-edited';

            return;
        }
        $this->manifest = $decoded;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function manifest(): ?array
    {
        return $this->manifest;
    }

    public function manifestError(): ?string
    {
        return $this->manifestError;
    }

    // ── check 1: route reconciliation ──────────────────────────────────────

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    public function checkRoutes(): array
    {
        if ($this->manifest === null) {
            return ['ok' => false, 'lines' => ['routes:   FAIL — ' . (string) $this->manifestError]];
        }

        $declared = self::column($this->manifest['routes'] ?? [], 'file');
        $onDisk = array_flip($this->files);
        $missing = array_values(array_filter(
            $declared,
            static fn (string $file): bool => !isset($onDisk[$file])
        ));

        $known = array_flip(array_merge($declared, self::mediaPaths($this->manifest), ['manifest.json']));
        $extra = array_values(array_filter(
            $this->files,
            static fn (string $file): bool => !isset($known[$file])
        ));

        return self::reconcileLine('routes', count($declared), $missing, $extra);
    }

    // ── check 2: media integrity ───────────────────────────────────────────

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    public function checkMedia(): array
    {
        if ($this->manifest === null) {
            return ['ok' => false, 'lines' => ['media:    FAIL — ' . (string) $this->manifestError]];
        }

        $total = 0;
        $problems = [];
        foreach ($this->manifest['media'] ?? [] as $entry) {
            $paths = is_array($entry['path'] ?? null) ? $entry['path'] : [$entry['path'] ?? ''];
            foreach ($paths as $path) {
                $total++;
                $problem = self::mediaProblem($this->dir . '/' . (string) $path, (string) ($entry['sha256'] ?? ''), (int) ($entry['bytes'] ?? -1));
                if ($problem !== null) {
                    $problems[] = $problem;
                }
            }
        }

        return self::integrityLine('media', $total, $total - count($problems), $problems);
    }

    // ── check 3: link check ────────────────────────────────────────────────

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    public function checkLinks(): array
    {
        if ($this->manifest === null) {
            return ['ok' => false, 'lines' => ['links:    FAIL — ' . (string) $this->manifestError]];
        }

        $internal = 0;
        $resolved = 0;
        $external = 0;
        $unresolved = [];
        foreach ($this->files as $file) {
            if (!str_ends_with($file, '.html')) {
                continue;
            }
            $html = (string) file_get_contents($this->dir . '/' . $file);
            foreach (self::extractRefs($html) as $value) {
                if (self::isExternalRef($value)) {
                    $external++;
                    continue;
                }
                if ($value === '' || str_starts_with($value, '#')) {
                    continue;
                }
                $internal++;
                if (self::refResolves($this->dir, $this->files, $value, $file)) {
                    $resolved++;
                } else {
                    $unresolved[] = $value . '  ← ' . $file;
                }
            }
        }

        return self::linkLine($internal, $resolved, $external, $unresolved);
    }

    // ── check 4: live reconciliation (opt-in) ──────────────────────────────

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    public function checkLive(): array
    {
        if ($this->manifest === null) {
            return ['ok' => false, 'lines' => ['live:     FAIL — ' . (string) $this->manifestError]];
        }

        // A fresh inventory, as of now — the same builder the export rode, so
        // the counts answer the same way. The discovery cache is forgotten:
        // reconciliation is as of the verify, never as of the last web hit.
        Cache::instance()->forget('content_directories');
        $fresh = ExportManifestBuilder::build(array_filter([
            'uploadsDir' => $this->uploadsDir,
        ], static fn (?string $v): bool => $v !== null));

        return self::liveLine($this->manifest, $fresh);
    }

    // ── the report lines (criterion 5: one per class, counts, first offenders) ──

    /**
     * @param list<string> $missing
     * @param list<string> $extra
     *
     * @return array{ok: bool, lines: list<string>}
     */
    private static function reconcileLine(string $class, int $declared, array $missing, array $extra): array
    {
        $lines = [sprintf(
            '%s: %s — %d declared, %d present on disk',
            self::pad($class),
            ($missing === [] && $extra === []) ? 'OK' : 'FAIL',
            $declared,
            $declared - count($missing)
        )];
        foreach (self::offenders($missing) as $line) {
            $lines[] = '  missing: ' . $line;
        }
        foreach (self::offenders($extra) as $line) {
            $lines[] = '  extra:   ' . $line;
        }

        return ['ok' => $missing === [] && $extra === [], 'lines' => $lines];
    }

    /**
     * @param list<string> $problems
     *
     * @return array{ok: bool, lines: list<string>}
     */
    private static function integrityLine(string $class, int $total, int $verified, array $problems): array
    {
        $lines = [sprintf(
            '%s: %s — %d of %d entries verified (sha256 + bytes)',
            self::pad($class),
            $problems === [] ? 'OK' : 'FAIL',
            $verified,
            $total
        )];
        foreach (self::offenders($problems) as $line) {
            $lines[] = '  ' . $line;
        }

        return ['ok' => $problems === [], 'lines' => $lines];
    }

    /**
     * @param list<string> $unresolved
     *
     * @return array{ok: bool, lines: list<string>}
     */
    private static function linkLine(int $internal, int $resolved, int $external, array $unresolved): array
    {
        $lines = [sprintf(
            '%s: %s — %d of %d internal references resolve (%d external listed, not judged)',
            self::pad('links'),
            $unresolved === [] ? 'OK' : 'FAIL',
            $resolved,
            $internal,
            $external
        )];
        foreach (self::offenders($unresolved) as $line) {
            $lines[] = '  unresolved: ' . $line;
        }

        return ['ok' => $unresolved === [], 'lines' => $lines];
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, mixed> $fresh
     *
     * @return array{ok: bool, lines: list<string>}
     */
    private static function liveLine(array $manifest, array $fresh): array
    {
        $pairs = [
            'routes' => [count($manifest['routes'] ?? []), count($fresh['routes'] ?? [])],
            'entries' => [self::entryCount($manifest), self::entryCount($fresh)],
            'media' => [count($manifest['media'] ?? []), count($fresh['media'] ?? [])],
        ];

        $divergences = [];
        foreach ($pairs as $name => [$want, $got]) {
            if ($want !== $got) {
                $divergences[] = $name . ': manifest ' . $want . ', live ' . $got;
            }
        }

        $lines = [sprintf(
            '%s: %s — routes %d, entries %d, media %d (manifest vs. a fresh inventory)',
            self::pad('live'),
            $divergences === [] ? 'OK' : 'FAIL',
            count($fresh['routes'] ?? []),
            self::entryCount($fresh),
            count($fresh['media'] ?? [])
        )];
        foreach ($divergences as $line) {
            $lines[] = '  diverged: ' . $line;
        }

        return ['ok' => $divergences === [], 'lines' => $lines];
    }

    // ── the probes ─────────────────────────────────────────────────────────

    /**
     * One media file against its manifest entry.
     */
    private static function mediaProblem(string $path, string $sha256, int $bytes): ?string
    {
        if (!is_file($path)) {
            return basename($path) . ' — named by the manifest, missing from the export';
        }
        if (hash_file('sha256', $path) !== $sha256) {
            return basename($path) . ' — sha256 does not match the manifest';
        }
        $size = filesize($path);
        if ($size !== false && $size !== $bytes) {
            return basename($path) . ' — ' . $size . ' bytes on disk, ' . $bytes . ' in the manifest';
        }

        return null;
    }

    /**
     * Does this href/src value resolve to a file inside the export? External
     * and fragment values are judged elsewhere; this is the internal path.
     *
     * @param list<string> $files
     */
    private static function refResolves(string $dir, array $files, string $value, string $file): bool
    {
        $clean = (string) preg_replace('/[?#].*$/', '', $value);
        $target = self::resolveTarget($clean, $file);
        if ($target === null) {
            return false;
        }
        foreach ($target as $candidate) {
            if (in_array($candidate, $files, true) || is_file($dir . '/' . $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The root-relative file(s) this value names: the Router's own shapes —
     * a directory-style target is its index.html, a valued target is the file.
     *
     * @return list<string>|null null when the value names nothing judgeable
     */
    private static function resolveTarget(string $clean, string $file): ?array
    {
        if ($clean === '') {
            return null;
        }
        $dir = dirname($file);
        $dir = $dir === '.' ? '' : $dir;
        $joined = str_starts_with($clean, '/') ? $clean : ($dir === '' ? $clean : $dir . '/' . $clean);
        $path = trim(self::normalize($joined), '/');

        if ($path === '') {
            return ['index.html'];
        }
        if (str_contains(basename($path), '.')) {
            return [$path];
        }

        return [$path . '/index.html'];
    }

    /**
     * Collapse `.` and `..` segments; a `..` at the root is clamped, so a link
     * can never climb out of the export.
     */
    private static function normalize(string $path): string
    {
        $out = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($out);
                continue;
            }
            $out[] = $segment;
        }

        return implode('/', $out);
    }

    private static function isExternalRef(string $value): bool
    {
        return $value !== '' && (preg_match('/^[a-z][a-z0-9+.-]*:/i', $value) === 1 || str_starts_with($value, '//'));
    }

    /**
     * Every href/src value in the document, in document order. The boundary
     * keeps `data-src` and friends from masquerading as `src`.
     *
     * @return list<string>
     */
    private static function extractRefs(string $html): array
    {
        preg_match_all('/(?:^|\s)(?:href|src)\s*=\s*(["\'])(.*?)\1/i', $html, $matches, PREG_SET_ORDER);
        $refs = [];
        foreach ($matches as $match) {
            $refs[] = $match[2];
        }

        return $refs;
    }

    // ── small shared helpers ───────────────────────────────────────────────

    /**
     * @return list<string>
     */
    private static function offenders(array $items): array
    {
        return array_slice($items, 0, self::MAX_OFFENDERS);
    }

    private static function pad(string $class): string
    {
        return str_pad($class, 8, ' ', STR_PAD_RIGHT);
    }

    /**
     * One column of a manifest record list, as root-relative strings.
     *
     * @param array<int, array<string, mixed>> $records
     *
     * @return list<string>
     */
    private static function column(array $records, string $key): array
    {
        $values = [];
        foreach ($records as $record) {
            $values[] = (string) ($record[$key] ?? '');
        }

        return $values;
    }

    /**
     * Every media path the manifest names — deduped twins list every path.
     *
     * @param array<string, mixed> $manifest
     *
     * @return list<string>
     */
    private static function mediaPaths(array $manifest): array
    {
        $paths = [];
        foreach ($manifest['media'] ?? [] as $entry) {
            $entryPaths = is_array($entry['path'] ?? null) ? $entry['path'] : [$entry['path'] ?? ''];
            foreach ($entryPaths as $path) {
                $paths[] = (string) $path;
            }
        }

        return $paths;
    }

    /**
     * The manifest's own entry count: the sum of its collections' counts.
     *
     * @param array<string, mixed> $manifest
     */
    private static function entryCount(array $manifest): int
    {
        $total = 0;
        foreach ($manifest['collections'] ?? [] as $collection) {
            $total += (int) ($collection['entries'] ?? 0);
        }

        return $total;
    }

    /**
     * The export directory's files, root-relative, sorted — RecursiveDirectoryIterator,
     * the house's walk (no scandir, no glob).
     *
     * @return list<string>
     */
    private static function walk(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isFile()) {
                $files[] = str_replace('\\', '/', substr($item->getPathname(), strlen($dir) + 1));
            }
        }
        sort($files);

        return $files;
    }
}