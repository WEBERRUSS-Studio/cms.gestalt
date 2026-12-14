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
 *   neither a route, a media file, the manifest itself, the home alias, nor
 *   a design asset.
 * - **Media** — every manifest entry's file matches its sha256 and byte size.
 * - **Links** — every internal href/src that names something the v1 export
 *   model carries (a route, a media file, the home alias, a design asset)
 *   resolves to a file inside the export (directory-index and trailing-slash
 *   shapes per the Router's own rule). References to routes the model does
 *   not carry — collection listings (Decision 0061), the panel, a template
 *   route the content never names — are boundaries: listed, never judged,
 *   like external URLs.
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

    /**
     * The design's static asset roots, installation-root relative. The static
     * freeze carries these so the target renders styled and self-contained
     * (the EXIT-08 scope finding: a freeze without them is unstyled and every
     * stylesheet reference dangles). The exporter copies them; this verifier
     * treats files under them — and references into them — as part of the
     * v1 export model. v1 names the bundled design's roots; a design extension that lays
     * its assets elsewhere is a new row, not a silent gap.
     *
     * @var list<string>
     */
    public const DESIGN_ASSET_ROOTS = ['css', 'site/js', 'assets'];

    private string $dir = '';

    /** @var list<string> root-relative file paths under the export, sorted */
    private array $files = [];

    /** @var array<string, mixed>|null */
    private ?array $manifest = null;

    private ?string $manifestError = null;

    public function __construct(
        private readonly ?string $uploadsDir = null,
        private readonly ?\gestalt\ExtensionManager $manager = null,
    )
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

        // The export's legitimate artefacts beyond the manifest's own
        // inventory: the home alias ('/' — the router's render convention,
        // not a content route) and the design's static assets (the freeze's
        // styling, carried so the target is self-contained).
        $known = array_flip(array_merge($declared, self::mediaPaths($this->manifest), ['manifest.json', 'index.html']));
        $extra = array_values(array_filter(
            $this->files,
            fn (string $file): bool => !isset($known[$file]) && !$this->isThemeAsset($file)
        ));

        return ExportReportLines::reconcileLine('routes', count($declared), $missing, $extra);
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

        return ExportReportLines::integrityLine('media', $total, $total - count($problems), $problems);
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
        $boundary = 0;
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
                } elseif ($this->isInScope($this->manifest, $value, $file)) {
                    // The export model carries this target and it is missing —
                    // an incomplete freeze, the one failure this check exists for.
                    $unresolved[] = $value . '  ← ' . $file;
                } else {
                    // A route the v1 model does not carry (a collection listing
                    // per Decision 0061, the panel, a template route): a known
                    // boundary, listed like an external URL — never judged.
                    $boundary++;
                }
            }
        }

        return ExportReportLines::linkLine($internal, $resolved, $external, $boundary, $unresolved);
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

        return ExportReportLines::liveLine($this->manifest, $fresh);
    }

    // ── the report lines ── formatting lives in ExportReportLines (FileCohesion 600 seam).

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
     * Does this reference name something the v1 export model carries? The
     * model carries the manifest's routes, its media, the home alias and the
     * design's static assets. A reference to any of those must resolve — a
     * missing one is an incomplete freeze. A reference to anything else names
     * a route the model does not carry (a collection listing per Decision
     * 0061, the panel, a template route the content never names): a boundary,
     * listed like an external URL, never judged.
     *
     * @param array<string, mixed> $manifest
     */
    private function isInScope(array $manifest, string $value, string $file): bool
    {
        $clean = (string) preg_replace('/[?#].*$/', '', $value);
        $target = self::resolveTarget($clean, $file);
        if ($target === null) {
            return false;
        }
        $routeFiles = array_flip(self::column($manifest['routes'] ?? [], 'file'));
        $mediaPaths = array_flip(self::mediaPaths($manifest));
        foreach ($target as $candidate) {
            if (isset($routeFiles[$candidate]) || isset($mediaPaths[$candidate])) {
                return true;
            }
            if ($candidate === 'index.html' || $this->isThemeAsset($candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Is this root-relative path under one of the design's static asset roots?
     */
    /**
     * The design asset roots the freeze model carries — the bundled v1
     * constant PLUS every ACTIVE design extension's declared roots (DES-05,
     * Decision 0067 R3: packages declare, the verifier collects; export and
     * verification read this one list, no second). An inactive package's
     * roots are absent — R4's runtime truth, mirrored in the freeze.
     *
     * @return list<string> installation-root-relative
     */
    public function designAssetRoots(): array
    {
        $roots = self::DESIGN_ASSET_ROOTS;

        $manager = $this->manager ?? \gestalt\ExtensionManager::instance();
        foreach ($manager->getActivated() as $extension) {
            foreach ($extension->assetRoots() as $root) {
                $roots[] = $root;
            }
        }

        return $roots;
    }

    private function isThemeAsset(string $file): bool
    {
        foreach ($this->designAssetRoots() as $root) {
            if (str_starts_with($file, $root . '/')) {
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