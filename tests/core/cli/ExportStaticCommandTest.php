<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\Application;
use gestalt\Cache;
use gestalt\CLI\ExportStaticCommand;
use gestalt\ExportVerifier;
use PasswordGate\Gate;
use PasswordGate\GateGuard;
use ReflectionProperty;

require_once __DIR__ . '/ExtensionCommandTestBase.php';

/**
 * EXIT-03 — the export:static door (Decision 0061, the row's acceptance).
 *
 * The fixture is the row's own: a home of shipped content plus a two-locale
 * page, a collection with a published English + German entry pair and a
 * draft, an uploads tree with a referenced file, its byte-identical twin
 * and an orphan, and the minimal listing/entry templates the fixture
 * collection names. The claims pinned here: every manifest route renders to
 * its file and a failing route aborts with the route named (1), the export
 * is relative and base-independent (2), the refusals come by name before
 * the first write (3), media rides the inventory only (4), the report
 * carries a line per route plus totals and the exit codes hold (5).
 *
 * The EXIT-08 scope finding adds the freeze's self-containment: the home
 * alias '/' renders to a root index.html (the router's convention, not a
 * content route — the manifest does not carry it) and the design's static
 * asset roots ride along, so the target renders styled.
 *
 * Isolation follows the Decision 0014 pattern: the content fixture rides
 * the suite's CONTENT_DIR scratch, the uploads root is injectable (never
 * the live uploads/), the templates are written with cleanup, the gate
 * fixture rides the temp ExtensionManager (never the versioned
 * extensions/ tree).
 */
final class ExportStaticCommandTest extends ExtensionCommandTestBase
{
    use \gestalt\tests\SiteConfigHygiene;

    private string $suffix = '';

    private string $uploads = '';

    private string $collection = '';

    private string $pageSlug = '';

    private string $brokenPageSlug = '';

    /** @var array<string, mixed> */
    private array $configBackup = [];

    protected function setUp(): void
    {
        // QUALITY-69 hygiene first: the bytes this class may disturb are
        // captured before the trust self-heal below writes anything.
        $this->protectSiteConfig();
        // DES-06: the render children read the scratch config per process;
        // an earlier test's config save can drop the trust list — re-assert
        // the fresh-install shape before any export runs (same rule as
        // tests/bootstrap.php, inline here for the same autoload reason).
        $cfg = is_file(SITE_CONFIG_FILE) ? (array) require SITE_CONFIG_FILE : null;
        if ($cfg !== null && ($cfg['extensions']['verified'] ?? null) === null) {
            $example = (array) require SITE_DIR . '/config.example.php';
            if (($example['extensions']['verified'] ?? []) !== []) {
                $cfg['extensions']['verified'] = $example['extensions']['verified'];
                @file_put_contents(SITE_CONFIG_FILE, "<?php\n\nreturn " . var_export($cfg, true) . ";\n");
            }
        }

        parent::setUp();

        $this->suffix = substr(uniqid(), -8);
        $this->collection = 'exportfix' . $this->suffix;
        $this->pageSlug = 'exportfixpage' . $this->suffix;
        $this->brokenPageSlug = 'exportfixbroken' . $this->suffix;

        $this->configBackup = $this->readConfig();
        // The fixture declares the locale policy itself — the test never
        // rides on whatever the installation's config happens to say.
        $this->writeConfig(['locale' => ['default_locale' => 'en', 'available_locales' => ['en', 'de']]]);

        $this->writeContentFixture();
        $this->writeUploadsFixture();
        $this->writeTemplates();

        Cache::instance()->forget('content_directories');
    }

    protected function tearDown(): void
    {
        if (class_exists('PasswordGate\\Gate')) {
            \PasswordGate\Gate::reset();
        }
        putenv('GESTALT_EXPORT_BASE_URL');

        $this->removeFixture();
        Cache::instance()->forget('content_directories');
        $this->writeConfig($this->configBackup);
        // QUALITY-69: byte-level restore is the last word — the semantic
        // writeConfig above may drop the fixture marker or the trust shape.
        $this->restoreSiteConfig();

        parent::tearDown();
    }

    // ── the fixture ───────────────────────────────────────────────────────

    private function writeContentFixture(): void
    {
        $dir = CONTENT_DIR;

        // The two-locale page.
        $page = $dir . '/99.' . $this->pageSlug;
        mkdir($page, 0777, true);
        file_put_contents($page . '/index.md', "---\ntitle: Export Fix Page\n---\nPage body.\n");
        file_put_contents($page . '/index.de.md', "---\ntitle: Export Fix Seite\n---\nSeiten-Body.\n");

        // The collection — the entry template named in the config; the
        // listing template is not an export route (EXIT-02's inventory
        // excludes listings), so none is declared.
        $c = $dir . '/collections/' . $this->collection;
        mkdir($c, 0777, true);
        file_put_contents($c . '/_config.yml', "name: Export Fix\nblueprint:\n  fields:\n    title:\n      type: text\nentryTemplate: exportfix-entry\n");
        file_put_contents($c . '/2026-01-01.alpha.md', "---\ntitle: Alpha\nstatus: published\n---\nAlpha body. ![The studio case](uploads/studio/case.png)\n");
        file_put_contents($c . '/2026-01-01.alpha.de.md', "---\ntitle: Alpha DE\nstatus: published\n---\nAlpha DE body.\n");
        file_put_contents($c . '/2026-01-02.beta.md', "---\ntitle: Beta\nstatus: draft\n---\nBeta body, never exported.\n");
    }

    private function writeUploadsFixture(): void
    {
        $this->uploads = sys_get_temp_dir() . '/gestalt-exit03-' . $this->suffix;
        mkdir($this->uploads . '/studio', 0777, true);
        mkdir($this->uploads . '/orphan', 0777, true);
        // The referenced file and its byte-identical twin — the dedup rule.
        file_put_contents($this->uploads . '/studio/case.png', 'CASE-CONTENT-AAA');
        file_put_contents($this->uploads . '/studio/case-copy.png', 'CASE-CONTENT-AAA');
        // The orphan — reported, not hidden.
        file_put_contents($this->uploads . '/orphan/orphan.bin', 'ORPHAN-CONTENT-BBB');
    }

    private function writeTemplates(): void
    {
        file_put_contents(
            SITE_TEMPLATES_DIR . '/exportfix-entry.php',
            "<?= e(\$entry->title()) ?>\n"
        );
    }

    private function removeFixture(): void
    {
        $dirs = [
            CONTENT_DIR . '/99.' . $this->pageSlug,
            CONTENT_DIR . '/98.' . $this->brokenPageSlug,
            CONTENT_DIR . '/collections/' . $this->collection,
        ];
        foreach ($dirs as $dir) {
            $this->removeDirectory($dir);
        }
        $this->removeDirectory($this->uploads);
        foreach (['exportfix-entry.php', 'exportfix-broken.php'] as $template) {
            $file = SITE_TEMPLATES_DIR . '/' . $template;
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    private function removeDirectory(string $dir): void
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

    /** @return array<string, mixed> */
    private function readConfig(): array
    {
        $property = new ReflectionProperty(Application::class, 'config');

        return (array) $property->getValue(Application::instance());
    }

    /** @param array<string, mixed> $config */
    private function writeConfig(array $config): void
    {
        $property = new ReflectionProperty(Application::class, 'config');
        $property->setValue(Application::instance(), $config);
    }

    /**
     * The armed-gate fixture: the password extension activated and its
     * config carrying a password — the live site's own armed state.
     */
    private function armGate(): void
    {
        $dir = $this->writeExtension('password');
        file_put_contents(
            $dir . '/config.json',
            (string) json_encode(['enabled' => true, 'password_hash' => '$2y$10$fixtureHashValueForTheDoorTest'])
        );
        file_put_contents(
            $this->extensionsDir . '/.settings.json',
            (string) json_encode(['password' => ['activated' => true]])
        );

        require_once BASE_PATH . '/extensions/password/lib/gate-state.php';
        require_once BASE_PATH . '/extensions/password/lib/gate.php';
        require_once BASE_PATH . '/extensions/password/lib/gate-guard.php';
        \PasswordGate\Gate::reset();
    }

    // ── the door ──────────────────────────────────────────────────────────

    /**
     * @return array{int, string, string}
     */
    private function runExport(?string $uploadsDir, string ...$args): array
    {
        return $this->runCli(new ExportStaticCommand($this->manager(), $uploadsDir), 'export:static', ...$args);
    }

    /**
     * @return array<string, mixed>
     */
    private function readManifest(string $outDir): array
    {
        $manifest = json_decode((string) file_get_contents($outDir . '/manifest.json'), true);
        $this->assertIsArray($manifest);

        return $manifest;
    }

    /**
     * The files under $root, paths relative to it, sorted.
     *
     * @return list<string>
     */
    private function relativeFiles(string $root): array
    {
        if (!is_dir($root)) {
            return [];
        }
        $files = [];
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($items as $item) {
            if ($item->isFile()) {
                $files[] = ltrim(str_replace($root, '', $item->getPathname()), '/');
            }
        }
        sort($files);

        return $files;
    }

    // ── acceptance 1, 4, 5: the export itself ─────────────────────────────

    public function testTheExportRendersEveryRouteCopiesMediaAndReports(): void
    {
        $outDir = $this->tmp . '/export';

        [$exit, $out, $err] = $this->runExport($this->uploads, '--out=' . $outDir);
        $this->assertSame(0, $exit, $err . $out);

        $manifest = $this->readManifest($outDir);
        $this->assertGreaterThan(0, count($manifest['routes']), 'the fixture plus the shipped tree carry routes');

        // Criterion 1: every manifest route renders to its target file.
        foreach ($manifest['routes'] as $route) {
            $file = $outDir . '/' . $route['file'];
            $this->assertFileExists($file, 'route ' . $route['url'] . ' rendered to ' . $route['file']);
            $this->assertNotSame(
                '',
                trim((string) file_get_contents($file)),
                'route ' . $route['url'] . ' carries a body — the require_once trap would leave it empty'
            );
        }

        // The fixture's own markers.
        $pageFile = $outDir . '/' . $this->pageSlug . '/index.html';
        $this->assertFileExists($pageFile);
        $this->assertStringContainsString('Export Fix Page', (string) file_get_contents($pageFile));
        $entryFile = null;
        foreach ($manifest['routes'] as $route) {
            if ($route['url'] === '/' . $this->collection . '/alpha/') {
                $entryFile = $outDir . '/' . $route['file'];
            }
        }
        $this->assertNotNull($entryFile, 'the published entry carries a route');
        $this->assertStringContainsString('Alpha', (string) file_get_contents((string) $entryFile));

        // Criterion 4: the inventory is the only asset source — the three
        // named files land, and nothing else rides along.
        $this->assertSame(
            ['orphan/orphan.bin', 'studio/case-copy.png', 'studio/case.png'],
            $this->relativeFiles($outDir . '/uploads'),
            'the media copy rides the manifest — no second walk'
        );

        // Criterion 5: a report line per route plus the totals.
        $this->assertStringContainsString('/' . $this->pageSlug . '/ →', $out);
        $this->assertStringContainsString('Export complete — ', $out);
        $this->assertFileDoesNotExist($outDir . '.staging', 'the staging tree moved into place');
    }

    // ── the EXIT-08 scope finding: self-contained for the v1 model ─────────

    public function testTheFreezeCarriesTheHomeAliasAndTheThemeAssets(): void
    {
        $outDir = $this->tmp . '/export';

        [$exit, $out, $err] = $this->runExport($this->uploads, '--out=' . $outDir);
        $this->assertSame(0, $exit, $err . $out);

        // The home alias: the router's '/' convention rendered to the root
        // document. Every template's logo links to url('/') — without the
        // alias that link dangles in the freeze.
        $this->assertFileExists($outDir . '/index.html', 'the home alias renders to the root document');
        $this->assertNotSame(
            '',
            trim((string) file_get_contents($outDir . '/index.html')),
            'the home alias carries a body'
        );
        $this->assertStringContainsString('/ → index.html', $out);
        $this->assertStringContainsString('home alias', $out);

        // The manifest's key set is closed at 1.0.0: the alias and the design
        // assets are export artefacts, not content inventory — no route
        // claims the root.
        $manifest = $this->readManifest($outDir);
        foreach ($manifest['routes'] as $route) {
            $this->assertNotSame('/', $route['url'], 'the home alias is not a content route');
        }

        // The design asset roots: copied whole from the installation root, so
        // the target renders styled — byte-identical to what the live site
        // serves. The roots are the verifier's constant: one source of truth.
        $carried = 0;
        foreach (ExportVerifier::DESIGN_ASSET_ROOTS as $root) {
            $source = BASE_PATH . '/' . $root;
            if (!is_dir($source)) {
                continue;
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
                $this->assertFileExists($outDir . '/' . $root . '/' . $rel, 'the design asset rides: ' . $root . '/' . $rel);
                $this->assertSame(
                    (string) file_get_contents($item->getPathname()),
                    (string) file_get_contents($outDir . '/' . $root . '/' . $rel),
                    $root . '/' . $rel . ' is byte-identical to the source'
                );
                $carried++;
            }
        }
        $this->assertGreaterThan(0, $carried, 'the fixture installation carries design assets');
        $this->assertStringContainsString((string) $carried . ' design assets', $out, 'the report counts them');
    }

    // ── DES-05 — declared package asset roots ride the freeze ─────────────

    public function testActiveDesignPackageAssetsRideTheFreezeWithoutColliding(): void
    {
        // Two packages declare the SAME relative root `css` — the slug is
        // the namespace (the mapping sentence), so both ride the freeze.
        $alpha = $this->writeExtension('desalpha' . $this->suffix, ['assets' => ['css', 'js']]);
        mkdir($alpha . '/css', 0777, true);
        mkdir($alpha . '/js', 0777, true);
        file_put_contents($alpha . '/css/alpha.css', 'A{}');
        file_put_contents($alpha . '/js/alpha.js', 'A();');
        $beta = $this->writeExtension('desbeta' . $this->suffix, ['assets' => ['css']]);
        mkdir($beta . '/css', 0777, true);
        file_put_contents($beta . '/css/beta.css', 'B{}');
        file_put_contents($this->extensionsDir . '/.settings.json', json_encode([
            'desalpha' . $this->suffix => ['activated' => true],
            'desbeta' . $this->suffix => ['activated' => true],
        ]));

        $outDir = $this->tmp . '/export-pkgassets';
        [$exit, $out, $err] = $this->runExport($this->uploads, '--out=' . $outDir);
        $this->assertSame(0, $exit, $err . $out);

        // Same root-relative path as the live URL — no rewrite, no collision.
        $this->assertFileExists($outDir . '/extensions/desalpha' . $this->suffix . '/css/alpha.css');
        $this->assertFileExists($outDir . '/extensions/desalpha' . $this->suffix . '/js/alpha.js');
        $this->assertSame('B{}', (string) file_get_contents($outDir . '/extensions/desbeta' . $this->suffix . '/css/beta.css'));
        $this->matchesCountAtLeastThree((string) $out, 'the report counts the package assets too');
    }

    /** The export report's design-asset count must cover the three planted ones. */
    private function matchesCountAtLeastThree(string $out, string $message): void
    {
        $this->assertMatchesRegularExpression('/\b(\d+) design assets/', $out, $message);
        preg_match('/\b(\d+) design assets/', $out, $m);
        $this->assertGreaterThanOrEqual(3, (int) $m[1], $message);
    }

    public function testAnInactiveDesignPackageStaysOutOfTheFreeze(): void
    {
        // R4's runtime truth, mirrored in the freeze: active in, inactive out.
        $alpha = $this->writeExtension('desalpha' . $this->suffix, ['assets' => ['css']]);
        mkdir($alpha . '/css', 0777, true);
        file_put_contents($alpha . '/css/alpha.css', 'A{}');
        $beta = $this->writeExtension('desbeta' . $this->suffix, ['assets' => ['css']]);
        mkdir($beta . '/css', 0777, true);
        file_put_contents($beta . '/css/beta.css', 'B{}');
        file_put_contents($this->extensionsDir . '/.settings.json', json_encode([
            'desalpha' . $this->suffix => ['activated' => true],
            'desbeta' . $this->suffix => ['activated' => false],
        ]));

        $outDir = $this->tmp . '/export-pkginactive';
        [$exit, $out, $err] = $this->runExport($this->uploads, '--out=' . $outDir);
        $this->assertSame(0, $exit, $err . $out);

        $this->assertFileExists($outDir . '/extensions/desalpha' . $this->suffix . '/css/alpha.css');
        $this->assertFileDoesNotExist(
            $outDir . '/extensions/desbeta' . $this->suffix . '/css/beta.css',
            'an inactive package is inert in the freeze too (R4)'
        );
    }

    // ── acceptance 2: relative targets, base-independent ──────────────────

    public function testTheExportIsSubpathIndependent(): void
    {
        // The row's subdirectory run: a base declared, the export must not
        // depend on it — no value in the HTML carries the base, and the
        // HTML is byte-identical to the run without one.
        putenv('GESTALT_EXPORT_BASE_URL=/sub');
        $subDir = $this->tmp . '/export-sub';
        [$exit, $out, $err] = $this->runExport($this->uploads, '--out=' . $subDir);
        $this->assertSame(0, $exit, $err . $out);

        foreach ($this->relativeFiles($subDir) as $relative) {
            if (!str_ends_with($relative, '.html')) {
                continue;
            }
            $body = (string) file_get_contents($subDir . '/' . $relative);
            $this->assertStringNotContainsString('href="/sub', $body, $relative . ' leaks the base');
            $this->assertStringNotContainsString('src="/sub', $body, $relative . ' leaks the base');
        }

        // The relative shape: the page (depth 1) climbs once for the
        // stylesheets — the same value every route carries, at its own
        // depth.
        $pageHtml = (string) file_get_contents($subDir . '/' . $this->pageSlug . '/index.html');
        $this->assertStringContainsString('href="../extensions/default-design/css/base.css"', $pageHtml);

        // The plain run: the override comes out first — a run that rode the
        // base would prove nothing.
        putenv('GESTALT_EXPORT_BASE_URL');
        $plainDir = $this->tmp . '/export-plain';
        [$exit2, $out2, $err2] = $this->runExport($this->uploads, '--out=' . $plainDir);
        $this->assertSame(0, $exit2, $err2 . $out2);

        // Byte-identity between the two runs (the manifest excepted — its
        // clock differs by the second).
        foreach ($this->relativeFiles($subDir) as $relative) {
            if (str_ends_with($relative, '.html') || str_starts_with($relative, 'uploads/')) {
                $this->assertFileExists($plainDir . '/' . $relative);
                $this->assertSame(
                    (string) file_get_contents($subDir . '/' . $relative),
                    (string) file_get_contents($plainDir . '/' . $relative),
                    $relative . ' is base-independent, byte for byte'
                );
            }
        }
    }

    // ── acceptance 3: the refusals, by name, before any write ─────────────

    public function testTheDoorRefusesTheProtectedProfileWithTheDecisionPointer(): void
    {
        [$exit, $out, $err] = $this->runExport(null, '--out=' . $this->tmp . '/export', '--profile=protected');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('EXIT-07', $err);
        $this->assertStringContainsString('protected', $err);
        $this->assertFileDoesNotExist($this->tmp . '/export', 'a refusal writes nothing');
    }

    public function testTheDoorRefusesAnUnknownProfile(): void
    {
        [$exit, , $err] = $this->runExport(null, '--out=' . $this->tmp . '/export', '--profile=bogus');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('bogus', $err);
        $this->assertStringContainsString('public', $err, 'the refusal names the buildable profile');
        $this->assertFileDoesNotExist($this->tmp . '/export');
    }

    public function testTheDoorRefusesAMissingOutAndPositionalArguments(): void
    {
        [$exit, , $err] = $this->runExport(null);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--out=DIR', $err);

        [$exit2, , $err2] = $this->runExport(null, 'stray');
        $this->assertSame(1, $exit2);
        $this->assertStringContainsString('no arguments', $err2);
    }

    public function testTheDoorRefusesANonEmptyTarget(): void
    {
        mkdir($this->tmp . '/export', 0777, true);
        file_put_contents($this->tmp . '/export/keep.txt', 'x');

        [$exit, , $err] = $this->runExport(null, '--out=' . $this->tmp . '/export');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not empty', $err);
        $this->assertFileExists($this->tmp . '/export/keep.txt', 'the target is untouched');
        $this->assertFileDoesNotExist($this->tmp . '/export.staging');
    }

    public function testTheDoorRefusesWhenTheGateIsArmed(): void
    {
        $this->armGate();

        [$exit, , $err] = $this->runExport(null, '--out=' . $this->tmp . '/export');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('password gate', strtolower($err));
        $this->assertStringContainsString('--force', $err);
        $this->assertFileDoesNotExist($this->tmp . '/export', 'the refusal precedes the first write');
        $this->assertFileDoesNotExist($this->tmp . '/export.staging');
    }

    public function testForceRecordsTheOverrideInTheLossyList(): void
    {
        $this->armGate();
        $outDir = $this->tmp . '/export';

        [$exit, $out, $err] = $this->runExport($this->uploads, '--out=' . $outDir, '--force');
        $this->assertSame(0, $exit, $err . $out);
        $this->assertStringContainsString('--force overrides', $out);

        $manifest = $this->readManifest($outDir);
        $this->assertCount(8, $manifest['lossy'], 'the record\'s seven plus the override record');
        $this->assertStringContainsString('password gate', $manifest['lossy'][7]);
        $this->assertStringContainsString('--force', $manifest['lossy'][7]);
    }

    // ── acceptance 1: a failing route aborts, naming the route ────────────

    public function testAFailingRouteAbortsTheExportNamingTheRoute(): void
    {
        // A page whose template raises — the runner reports the failure,
        // the door aborts with the route named and nothing moves.
        $page = CONTENT_DIR . '/98.' . $this->brokenPageSlug;
        mkdir($page, 0777, true);
        file_put_contents($page . '/index.md', "---\ntitle: Broken\ntemplate: exportfix-broken\n---\nBody.\n");
        file_put_contents(SITE_TEMPLATES_DIR . '/exportfix-broken.php', "<?php declare(strict_types=1);\nstrlen(123);\n");

        $outDir = $this->tmp . '/export';
        [$exit, $out, $err] = $this->runExport($this->uploads, '--out=' . $outDir);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString($this->brokenPageSlug, $err, 'the route is named');
        $this->assertStringContainsString('failed to render', $err);
        $this->assertFileDoesNotExist($outDir, 'nothing moves into place');
        $this->assertFileDoesNotExist($outDir . '.staging', 'the staging tree is cleaned');
    }
}
