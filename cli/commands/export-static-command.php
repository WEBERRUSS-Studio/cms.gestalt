<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Cache;
use gestalt\Extension;
use gestalt\ExtensionManager;
use gestalt\ExportManifestBuilder;
use gestalt\ExportVerifier;
use PasswordGate\Gate;
use PasswordGate\GateGuard;

/**
 * export:static — the public freeze renderer (EXIT-03, Decision 0061).
 *
 * `export:static --out=DIR [--profile=public] [--force]` renders the whole
 * public site through the existing Router/provider seam: HTML per manifest
 * route, the manifest's media inventory copied, manifest.json at the root.
 * The result runs on any static host with no PHP — the Freeze-Ventil: the
 * studio's maintenance obligation ends where the customer chooses to
 * freeze, without losing the source.
 *
 * The design, as measured for the row:
 *
 * - **One route per process.** The router renders templates with
 *   require_once, so a second route sharing a template inside one process
 *   renders an empty body (measured 2026-12-13: run 1 — 15266 bytes, run 2
 *   — 0 bytes, same process). Every route gets a fresh process —
 *   cli/render-route.php — the web's own seam: fresh Request, fresh include
 *   table, fresh Locale/Translator state. The installation's constants ride
 *   the environment as one JSON blob; the runner renders the tree the
 *   parent inventoried, never a second source of truth.
 * - **Relative targets.** The plan's risk handling is normative — "export
 *   targets are relative": the runner rewrites every root-relative href/src
 *   to a path relative to its route (ExportHtmlRewriter), stripping the
 *   installation's BASE_URL first. The export must not depend on the
 *   installation's mount point; the row's subdirectory fixture proves the
 *   output is base-independent.
 * - **Staging discipline.** Everything lands in DIR.staging and moves into
 *   place only on complete success (the update-applier discipline): a route
 *   that errors aborts the export with the route named, the staging tree is
 *   removed, nothing moves. A non-empty target or a leftover staging tree
 *   is refused before the first write.
 * - **The gate door (criterion 3).** A public freeze of an installation
 *   whose password gate is armed would export gated content ungated — a lie
 *   the static target cannot tell. The door refuses by name unless --force
 *   is given; the override is then recorded in the manifest's lossy list.
 * - **Assets from the inventory only (criterion 4).** The manifest's media
 *   inventory is the only asset source — no uploads/ walk, no file the
 *   inventory does not know.
 * - **Self-contained for the v1 model (the EXIT-08 scope finding).** A freeze
 *   that renders unstyled and dangles every asset link is not a delivery. The
 *   design's static asset roots ({@see ExportVerifier::DESIGN_ASSET_ROOTS}) ride
 *   along, and the home alias '/' is rendered to a root index.html — the
 *   router's own convention, which the manifest measures as no route but every
 *   template's logo links to. Collection listings and the panel stay out
 *   (Decision 0061): the verifier lists them as boundaries, never judges them.
 *
 * The injectable seams follow the Decision 0014 pattern: the manager (the
 * ext:* commands' shape) and the uploads root — a test never rides the
 * versioned extensions/ tree or the live uploads/.
 */
class ExportStaticCommand extends Command
{
    /**
     * The installation constants the render subprocess inherits, beyond the
     * CONTENT_* family (which rides a prefix scan — no file in this pair
     * spells a content-directory constant; the storage-boundary ratchet
     * counts spellings, and these are environment keys, not path reads).
     */
    private const FIXED_CONSTANTS = [
        'BASE_PATH', 'SITE_DIR', 'SITE_CONFIG_FILE', 'SITE_MANAGED_FILE',
        'SITE_UPDATE_TRUST_FILE',
        'UPLOADS_DIR', 'MEDIA_DIR', 'SITE_TEMPLATES_DIR', 'SITE_COMPONENTS_DIR',
        'CACHE_DIR',
    ];

    /**
     * The media path prefix — the builder's own default, passed explicitly
     * so the copy and the inventory can never disagree about it: a manifest
     * path `uploads/studio/case.png` names the file
     * `<uploadsDir>/studio/case.png`.
     */
    private const UPLOADS_PREFIX = 'uploads';

    private ?ExtensionManager $manager;

    private ?string $uploadsDir;

    public function __construct(?ExtensionManager $manager = null, ?string $uploadsDir = null)
    {
        $this->manager = $manager;
        $this->uploadsDir = $uploadsDir;
    }

    public function getName(): string
    {
        return 'export:static';
    }

    public function getDescription(): string
    {
        return 'Render the public static freeze — export:static --out=DIR [--profile=public] [--force]';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        if ($positional !== []) {
            $console->error('export:static takes no arguments — options: --out=DIR, --profile=NAME, --force.');

            return 1;
        }

        $out = self::flag($flags, 'out');
        if ($out === '') {
            $console->error('export:static needs --out=DIR — the freeze is an export artefact; without a destination there is nothing to write.');

            return 1;
        }

        $profile = self::flag($flags, 'profile');
        $profile = $profile === '' ? 'public' : $profile;
        $profileRefusal = $this->profileRefusal($profile);
        if ($profileRefusal !== null) {
            $console->error($profileRefusal);

            return 1;
        }

        $targetRefusal = $this->targetRefusal($out);
        if ($targetRefusal !== null) {
            $console->error($targetRefusal);

            return 1;
        }

        $force = ($flags['force'] ?? false) === true || ($flags['force'] ?? '') === 'true';
        if ($this->gateIsArmed()) {
            if (!$force) {
                $console->error('The password gate is armed on this installation — a public freeze would export gated content ungated. Re-run with --force: the override is recorded in the manifest\'s lossy list.');

                return 1;
            }
            $console->info('The password gate is armed; --force overrides — the override rides the manifest\'s lossy list.');
        }

        return $this->export($out, $out . '.staging', $profile, $force, $console);
    }

    // ── the refusals (criterion 3 — by name, before any write) ────────────

    private function profileRefusal(string $profile): ?string
    {
        if ($profile === 'public') {
            return null;
        }
        if ($profile === 'protected') {
            return 'The protected profile is not part of v1 — Decision 0061 §5 leaves its shape to the '
                . 'protected-freeze decision row (EXIT-07). Refusing --profile=protected.';
        }

        return 'Unknown profile: ' . $profile . ' — export:static builds one profile: public.';
    }

    private function targetRefusal(string $out): ?string
    {
        if (is_file($out)) {
            return 'The target exists and is not a directory: ' . $out;
        }
        if (is_dir($out)) {
            if ($this->directoryHasEntries($out)) {
                return 'The target exists and is not empty: ' . $out . ' — the export stages beside it and moves '
                    . 'into place only on complete success; remove the target or point --out elsewhere.';
            }
        } elseif (file_exists($out)) {
            return 'The target exists and is neither a file nor a directory: ' . $out;
        }

        $staging = $out . '.staging';
        if (file_exists($staging)) {
            return 'A previous export left its staging tree behind: ' . $staging
                . ' — remove it and retry.';
        }

        $parent = dirname($out);
        if (!is_dir($parent) && !@mkdir($parent, 0777, true) && !is_dir($parent)) {
            return 'The output directory could not be created: ' . $parent;
        }
        if (!is_writable($parent)) {
            return 'The output directory is not writable: ' . $parent;
        }

        return null;
    }

    private function directoryHasEntries(string $dir): bool
    {
        $handle = @opendir($dir);
        if ($handle === false) {
            return true;
        }
        while (($item = readdir($handle)) !== false) {
            if ($item !== '.' && $item !== '..') {
                closedir($handle);

                return true;
            }
        }
        closedir($handle);

        return false;
    }

    // ── the export ─────────────────────────────────────────────────────────

    private function export(string $out, string $staging, string $profile, bool $force, Console $console): int
    {
        // The export inventories the tree as of the export, not as of the
        // last web request — the discovery cache is a file cache every
        // process on the installation shares (PageDiscovery's own key).
        Cache::instance()->forget('content_directories');

        $manifest = ExportManifestBuilder::build(array_filter([
            'uploadsDir' => $this->uploadsDir,
            'uploadsPrefix' => self::UPLOADS_PREFIX,
        ], static fn (?string $v): bool => $v !== null));
        if ($force && $this->gateIsArmed()) {
            $manifest['lossy'][] = 'password gate (extension): armed on this installation and overridden '
                . 'with --force — host basic auth on the target, or no equivalent';
        }

        if (!@mkdir($staging, 0777, true) && !is_dir($staging)) {
            $console->error('The staging tree could not be created: ' . $staging);

            return 1;
        }

        if (@file_put_contents($staging . '/manifest.json', ExportManifestBuilder::toJson($manifest)) === false) {
            $this->removeTree($staging);
            $console->error('manifest.json could not be written into the staging tree: ' . $staging);

            return 1;
        }

        $media = $this->copyMedia($manifest, $staging, $console);
        if ($media === false) {
            $this->removeTree($staging);
            $console->error('The media inventory could not be copied — the export aborts, nothing moves into place.');

            return 1;
        }

        $rendered = $this->renderRoutes($manifest, $staging, $profile, $console);
        if ($rendered === false) {
            $this->removeTree($staging);

            return 1;
        }

        $designAssets = $this->copyDesignAssets($staging, $console);
        if ($designAssets === false) {
            $this->removeTree($staging);

            return 1;
        }

        $home = $this->renderHomeAlias($staging, $console);
        if ($home === false) {
            $this->removeTree($staging);

            return 1;
        }

        if (is_dir($out)) {
            @rmdir($out); // validated empty above — an empty target makes room for the move
        }
        if (!@rename($staging, $out)) {
            $this->removeTree($staging);
            $console->error('The completed export could not be moved into place: ' . $out);

            return 1;
        }

        $console->info(sprintf(
            'Export complete — %d routes + home alias, %d bytes of HTML, %d media files, %d design assets → %s',
            count($manifest['routes']),
            $rendered['bytes'] + $home['bytes'],
            $media,
            $designAssets,
            $out
        ));

        return 0;
    }

    /**
     * The design's static assets: the freeze is only self-contained if the
     * target renders styled. The design's asset roots are copied whole — the
     * same directories the live site serves — so every stylesheet, script and
     * image a template references rides along. The roots are the verifier's
     * constant: one source of truth for what the freeze carries and what
     * verification accepts.
     *
     * @return int|false  the files copied, or false on a copy failure (the
     *                    reason is already reported)
     */
    /**
     * One source of truth (DES-05, R3): the freeze carries exactly the roots
     * the verifier accepts — the bundled constant plus the ACTIVE design
     * packages' declared roots, through the verifier's own collection.
     *
     * @return list<string>
     */
    /** The manager's extensions tree — what a declared package root hangs under. */
    private function managerRoot(): string
    {
        return ($this->manager ?? ExtensionManager::instance())->extensionsDir();
    }

    private function verifierDesignRoots(): array
    {
        return (new ExportVerifier(null, $this->manager ?? ExtensionManager::instance()))->designAssetRoots();
    }

    private function copyDesignAssets(string $staging, Console $console): int|false
    {
        $count = 0;
        foreach ($this->verifierDesignRoots() as $root) {
            // Bundled roots sit at the install root; a package root sits in
            // the MANAGER's tree (the injection seam of Decision 0014) and
            // lands at its install-relative name — the mapping sentence.
            $source = str_starts_with($root, 'extensions/')
                ? (string) preg_replace('#^extensions/#', rtrim($this->managerRoot(), '/') . '/', $root, 1)
                : BASE_PATH . '/' . $root;
            if (!is_dir($source)) {
                continue; // a design without this root — nothing to copy
            }
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($items as $item) {
                /** @var \SplFileInfo $item */
                if (!$item->isFile()) {
                    continue;
                }
                $rel = substr($item->getPathname(), strlen($source) + 1);
                $target = $staging . '/' . $root . '/' . $rel;
                $dir = dirname($target);
                if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
                    $console->error('A design asset directory could not be created in the export: ' . $dir);

                    return false;
                }
                if (!@copy($item->getPathname(), $target)) {
                    $console->error('A design asset could not be copied: ' . $root . '/' . $rel);

                    return false;
                }
                $count++;
            }
        }

        return $count;
    }

    /**
     * The home alias: the router's '/' convention — the first page directory
     * rendered at the export root. The manifest does not carry it (it is not a
     * content route — the builder's measured absence), but a frozen target
     * needs a root document: every template's logo links to url('/'), and
     * without a root index.html that link dangles. One fresh process, the
     * same seam as every route; the rewriter relativises at depth zero.
     *
     * @return array{bytes: int}|false  false when the alias failed to render
     *                                  (the reason is already reported)
     */
    private function renderHomeAlias(string $staging, Console $console): array|false
    {
        $result = $this->renderRoute('/', $staging . '/index.html');
        if (!$result['ok']) {
            $console->error(sprintf(
                'The home alias / failed to render — the export aborts, nothing moves into place: %s',
                $result['reason']
            ));

            return false;
        }
        $console->info(sprintf('  / → index.html (%d bytes) — home alias', $result['bytes']));

        return ['bytes' => $result['bytes']];
    }

    /**
     * @param array<string, mixed> $manifest
     *
     * @return array{bytes: int}|false  false when a route failed (the reason
     *                                  is already reported, the route named)
     */
    private function renderRoutes(array $manifest, string $staging, string $profile, Console $console): array|false
    {
        $console->info(sprintf(
            'Rendering %d routes (profile %s) — one process per route:',
            count($manifest['routes']),
            $profile
        ));

        $bytes = 0;
        foreach ($manifest['routes'] as $route) {
            $url = (string) $route['url'];
            $file = (string) $route['file'];
            $result = $this->renderRoute($url, $staging . '/' . $file);
            if (!$result['ok']) {
                $console->error(sprintf(
                    'Route %s failed to render — the export aborts, nothing moves into place: %s',
                    $url,
                    $result['reason']
                ));

                return false;
            }
            $bytes += $result['bytes'];
            $console->info(sprintf('  %s → %s (%d bytes)', $url, $file, $result['bytes']));
        }

        return ['bytes' => $bytes];
    }

    /**
     * The render subprocess (cli/render-route.php): one route, one process.
     * display_errors goes to stderr so a warning never corrupts the marker
     * line; a missing marker on a non-zero exit is the process dying — the
     * stderr tail rides the reason.
     *
     * @return array{ok: bool, bytes: int, reason: string}
     */
    private function renderRoute(string $url, string $target): array
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_log=stderr', BASE_PATH . '/cli/render-route.php', $url, $target],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $this->runnerEnv()
        );
        if (!is_resource($process)) {
            return ['ok' => false, 'bytes' => 0, 'reason' => 'the render process could not be started'];
        }

        /** @var array<int, resource> $pipes */
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        $line = strtok($stdout, "\n");
        $line = $line === false ? '' : $line;
        if (str_starts_with($line, 'OK ')) {
            return ['ok' => true, 'bytes' => (int) substr($line, 3), 'reason' => ''];
        }
        if (str_starts_with($line, 'FAIL ')) {
            return ['ok' => false, 'bytes' => 0, 'reason' => $this->failReason((string) substr($line, 5))];
        }

        $reason = 'the render process died (exit ' . $exit . ')';
        $tail = trim((string) preg_replace('/\s+/', ' ', $stderr));
        if ($tail !== '') {
            $reason .= ' — ' . mb_substr($tail, -240);
        }

        return ['ok' => false, 'bytes' => 0, 'reason' => $reason];
    }

    /**
     * The runner's FAIL marker: a status (non-200) or a raised reason.
     */
    private function failReason(string $detail): string
    {
        $parts = preg_split('/\s+/', trim($detail)) ?: [];
        $code = (int) ($parts[0] ?? 0);
        $rest = trim(implode(' ', array_slice($parts, 1)));

        if ($code === 0) {
            return $rest === '' ? 'the render process failed without a reason' : $rest;
        }

        return 'the render answered status ' . $code;
    }

    /**
     * The render subprocess environment: the parent's own environment plus
     * the installation's constants as one JSON blob. The CONTENT_* names
     * ride a prefix scan of the user constants.
     *
     * The base the export honours: the operator's environment override wins
     * (the row's subdirectory fixture rides it); else the installation's
     * own — undefined in the CLI's usual state, so the export is
     * prefix-free and the rewriter has nothing to strip.
     *
     * @return array<string, string>
     */
    private function runnerEnv(): array
    {
        $env = [];
        $current = getenv();
        if (is_array($current)) {
            foreach ($current as $key => $value) {
                $env[$key] = $value;
            }
        }

        $blob = [];
        $user = get_defined_constants(true)['user'] ?? [];
        foreach ($user as $name => $value) {
            if (is_string($value) && $value !== ''
                && (str_starts_with((string) $name, 'CONTENT_') || in_array($name, self::FIXED_CONSTANTS, true))) {
                $blob[(string) $name] = $value;
            }
        }

        $override = getenv('GESTALT_EXPORT_BASE_URL');
        if (is_string($override) && $override !== '') {
            $env['GESTALT_EXPORT_BASE_URL'] = $override;
        } elseif (defined('BASE_URL') && is_string(BASE_URL) && BASE_URL !== '') {
            $blob['BASE_URL'] = BASE_URL;
        }

        // The locale policy the parent resolved — the runner initialises
        // Locale with it (the web boot reads the same policy from the
        // config file; the export's runner takes the parent's answer, so
        // manifest and render can never disagree about the policy).
        $locale = \config('locale', []);
        $localeJson = is_array($locale) ? json_encode($locale) : false;
        if ($localeJson !== false) {
            $env['GESTALT_EXPORT_LOCALE'] = $localeJson;
        }

        $json = json_encode($blob);
        if ($json !== false) {
            $env['GESTALT_EXPORT_INSTALL'] = $json;
        }

        return $env;
    }

    /**
     * The media copy (criterion 4): the manifest's inventory is the only
     * asset source — every named path lands in the export, the deduped
     * twins ride their listed paths, orphans ride too (reported, not
     * hidden); no uploads/ walk, no file the inventory does not know.
     *
     * @param array<string, mixed> $manifest
     *
     * @return int|false  the files copied, or false when a named file is
     *                    not on disk (the reason is already reported)
     */
    private function copyMedia(array $manifest, string $staging, Console $console): int|false
    {
        $uploads = rtrim($this->uploadsDir ?? UPLOADS_DIR, '/\\');
        $count = 0;
        foreach ($manifest['media'] as $entry) {
            $paths = is_array($entry['path']) ? $entry['path'] : [$entry['path']];
            foreach ($paths as $path) {
                $path = (string) $path;
                // The manifest path carries the uploads prefix; the file
                // itself sits under the uploads root — the builder's own
                // walk reads it from there (hash_file on the same rule).
                $rel = str_starts_with($path, self::UPLOADS_PREFIX . '/')
                    ? substr($path, strlen(self::UPLOADS_PREFIX) + 1)
                    : $path;
                $source = $uploads . '/' . ltrim($rel, '/');
                if (!is_file($source)) {
                    $console->error('The manifest names a media file that is not on disk: ' . $path);

                    return false;
                }
                $target = $staging . '/' . $path;
                $dir = dirname($target);
                if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
                    $console->error('A media directory could not be created in the export: ' . $dir);

                    return false;
                }
                if (!@copy($source, $target)) {
                    $console->error('The media file could not be copied: ' . $path);

                    return false;
                }
                $count++;
            }
        }

        return $count;
    }

    /**
     * The door's gate check (criterion 3): "armed" is the live site's own
     * state — the extension activated AND its merged config carrying a
     * password (GateGuard::isArmed's own rule). The gate's lib files ride
     * the transport side of Decision 0031's line — the door reads the
     * extension's own config merge, it does not reimplement it.
     */
    private function gateIsArmed(): bool
    {
        $manager = $this->manager ?? ExtensionManager::instance();
        $password = $manager->discover()['password'] ?? null;
        if (!$password instanceof Extension || !$password->isActivated()) {
            return false;
        }

        require_once BASE_PATH . '/extensions/password/lib/gate-state.php';
        require_once BASE_PATH . '/extensions/password/lib/gate.php';
        require_once BASE_PATH . '/extensions/password/lib/gate-guard.php';

        Gate::boot($manager->extensionsDir() . '/password');

        return GateGuard::isArmed(Gate::config());
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
