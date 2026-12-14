<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\SourceBundle;
use PHPUnit\Framework\TestCase;

/**
 * EXIT-06 — the source bundle (Decision 0061, the row's acceptance).
 *
 * The bundle is the customer's master copy: content, the site templates and
 * design, the manifest, and the media the manifest inventories — minus secrets.
 * These tests pin the policy: an allowlist by construction, a denylist asserted
 * with poisoned fixtures (the ReleaseArtifactTest lesson — a defect whose only
 * symptom is a credential two directories deep is not reviewable, it is
 * testable), a report that names the exclusions, and a writer deterministic
 * modulo the manifest's clock.
 *
 * The site/ and css/ fixtures live under a temp root; the content fixtures are
 * planted in the scratch CONTENT_DIR (the Decision 0014 pattern) and removed in
 * tearDown. The manifest is hand-built, so the media inventory is known exactly.
 */
final class SourceBundleTest extends TestCase
{
    private const MEDIA = 'CASE-EXIT06';

    private string $tmp = '';

    private string $root = '';

    private string $uploads = '';

    private string $pageSlug = '';

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/gestalt-exit06-' . substr(uniqid(), -8);
        $this->root = $this->tmp . '/install';
        mkdir($this->root . '/site/templates', 0777, true);
        mkdir($this->root . '/css', 0777, true);
        $this->uploads = $this->tmp . '/uploads';
        mkdir($this->uploads . '/studio', 0777, true);

        // site/ and css/ fixtures — config.php is the planted secret.
        file_put_contents($this->root . '/site/config.php', "<?php return ['users' => ['hash' => 'SECRET']];");
        file_put_contents($this->root . '/site/config.example.php', "<?php return []; // skeleton");
        file_put_contents($this->root . '/site/.env', 'PASSWORD=SECRET');
        file_put_contents($this->root . '/site/templates/page.php', '<html>template</html>');
        file_put_contents($this->root . '/css/base.css', 'body{}');

        // The media fixture.
        file_put_contents($this->uploads . '/studio/case.png', self::MEDIA);

        // Content fixtures planted in the scratch CONTENT_DIR — the page that
        // round-trips, and the poisoned secret shapes the denylist must catch.
        $this->pageSlug = 'exit06page' . substr(uniqid(), -6);
        mkdir(CONTENT_DIR . '/99.' . $this->pageSlug, 0777, true);
        file_put_contents(CONTENT_DIR . '/99.' . $this->pageSlug . '/index.md', "---\ntitle: Exit06\n---\nBody.\n");
        file_put_contents(CONTENT_DIR . '/api_tokens.json', '{"tokens":["SECRET"]}');
        foreach (['.cache', '.logs', '.backups'] as $state) {
            mkdir(CONTENT_DIR . '/' . $state, 0777, true);
            file_put_contents(CONTENT_DIR . '/' . $state . '/junk', 'x');
        }
        file_put_contents(CONTENT_DIR . '/entry.lock', 'x');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tmp);
        $this->removeDirectory(CONTENT_DIR . '/99.' . $this->pageSlug);
        @unlink(CONTENT_DIR . '/api_tokens.json');
        foreach (['.cache', '.logs', '.backups'] as $state) {
            $this->removeDirectory(CONTENT_DIR . '/' . $state);
        }
        @unlink(CONTENT_DIR . '/entry.lock');
    }

    // ── the allowlist, by construction ─────────────────────────────────────

    public function testTheAllowlistCarriesContentSiteCssMediaAndManifest(): void
    {
        $paths = self::paths($this->bundle()->plan($this->manifest()));

        $this->assertContains('content/99.' . $this->pageSlug . '/index.md', $paths, 'the content tree');
        $this->assertContains('site/templates/page.php', $paths, 'the site templates');
        $this->assertContains('site/config.example.php', $paths, 'the config skeleton rides, the secret does not');
        $this->assertContains('css/base.css', $paths, 'the design css');
        $this->assertContains('uploads/studio/case.png', $paths, 'media via the manifest inventory');
        $this->assertContains('manifest.json', $paths, 'the manifest the bundle carries');
    }

    public function testActiveDesignPackageRootsRideTheBundleAndInactiveOnesDoNot(): void
    {
        // DES-06: the design is a package now — the exit spec's master copy
        // carries "content, templates, design"; the bundle walks the ACTIVE
        // packages' declared roots and leaves inactive ones out (R4).
        $pkg = $this->root . '/extensions/designdesign';
        mkdir($pkg . '/templates', 0777, true);
        mkdir($pkg . '/components', 0777, true);
        mkdir($pkg . '/css', 0777, true);
        file_put_contents($pkg . '/extension.json', (string) json_encode([
            'name' => 'Design Design', 'slug' => 'designdesign', 'version' => '1.0.0',
            'gestalt_min_version' => '0.1.0',
            'templates' => 'templates', 'components' => 'components', 'assets' => ['css'],
        ]));
        file_put_contents($pkg . '/templates/page.php', '<html>pkg-template</html>');
        file_put_contents($pkg . '/components/head.php', '<head>pkg</head>');
        file_put_contents($pkg . '/css/skin.css', 'body{}');

        mkdir($this->root . '/extensions/plainpkg/css', 0777, true);
        file_put_contents($this->root . '/extensions/plainpkg/extension.json', (string) json_encode([
            'name' => 'Plain', 'slug' => 'plainpkg', 'version' => '1.0.0',
            'gestalt_min_version' => '0.1.0', 'assets' => ['css'],
        ]));
        file_put_contents($this->root . '/extensions/plainpkg/css/off.css', 'X{}');
        file_put_contents($this->root . '/extensions/.settings.json', (string) json_encode([
            'designdesign' => ['activated' => true],
            'plainpkg' => ['activated' => false],
        ]));

        $reflection = new \ReflectionClass(\gestalt\ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();
        foreach ([
            'extensionsDir' => $this->root . '/extensions',
            'settingsFile' => $this->root . '/extensions/.settings.json',
            'userStateFile' => $this->tmp . '/user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        $paths = self::paths((new SourceBundle(CONTENT_DIR, $this->root, $this->uploads, $manager))->plan($this->manifest()));

        $this->assertContains('extensions/designdesign/templates/page.php', $paths, 'the package template is the master copy now');
        $this->assertContains('extensions/designdesign/components/head.php', $paths, 'the package component rides');
        $this->assertContains('extensions/designdesign/css/skin.css', $paths, 'the declared asset root rides');
        $this->assertNotContains('extensions/plainpkg/css/off.css', $paths, 'an inactive package stays inert in the bundle too (R4)');
    }

    // ── the denylist, asserted with poisoned fixtures ──────────────────────

    public function testTheDenylistKeepsSecretsAndStateOut(): void
    {
        $paths = self::paths($this->bundle()->plan($this->manifest()));

        $forbidden = [
            'site/config.php',            // the live config: panel users, password hashes
            'site/.env',                  // environment overrides
            'content/api_tokens.json',    // issued API token hashes
            'content/.cache/junk',        // cache
            'content/.logs/junk',         // logs
            'content/.backups/junk',      // backups
            'content/entry.lock',         // a lock file
        ];
        foreach ($forbidden as $path) {
            $this->assertNotContains($path, $paths, $path . ' must never enter a bundle');
        }

        // extensions/ (and its runtime/ state) is not in the allowlist — absent by construction.
        foreach ($paths as $path) {
            $this->assertStringStartsNotWith('extensions/', $path, 'the bundle carries no extension state');
        }
    }

    public function testTheReportNamesEveryExclusion(): void
    {
        $plan = $this->bundle()->plan($this->manifest());
        $joined = implode("\n", $plan['exclusions']);

        $this->assertStringContainsString('site/config.php', $joined);
        $this->assertStringContainsString('site/.env', $joined);
        $this->assertStringContainsString('content/api_tokens.json', $joined);
        $this->assertStringContainsString('content/.cache', $joined);
        $this->assertStringContainsString('content/.logs', $joined);
        $this->assertStringContainsString('content/.backups', $joined);
        $this->assertStringContainsString('content/entry.lock', $joined);
    }

    public function testTheSkeletonIsNeverConfusedWithTheSecret(): void
    {
        // The denylist names config.php — config.example.php must still ride.
        $paths = self::paths($this->bundle()->plan($this->manifest()));

        $this->assertContains('site/config.example.php', $paths);
        $this->assertNotContains('site/config.php', $paths);
    }

    // ── the report and the writer ──────────────────────────────────────────

    public function testBytesAreComputedBeforeTheWrite(): void
    {
        $plan = $this->bundle()->plan($this->manifest());

        $expected = 0;
        foreach ($plan['files'] as $file) {
            $expected += strlen($file['generated'] !== null ? $file['generated'] : (string) file_get_contents($file['source']));
        }
        $this->assertSame($expected, $plan['bytes'], 'the report can state the expected size before writing');
    }

    public function testEntriesAreInSortedOrder(): void
    {
        $paths = self::paths($this->bundle()->plan($this->manifest()));
        $sorted = $paths;
        usort($sorted, static fn (string $a, string $b): int => strcmp($a, $b));

        $this->assertSame($sorted, $paths, 'the archive lists entries in sorted order');
    }

    public function testTheSamePlanYieldsTheSameBytes(): void
    {
        $bundle = $this->bundle();
        $manifest = $this->manifest();
        $bundle->write($this->tmp . '/a.zip', $bundle->plan($manifest));
        $bundle->write($this->tmp . '/b.zip', $bundle->plan($manifest));

        $this->assertSame(
            hash_file('sha256', $this->tmp . '/a.zip'),
            hash_file('sha256', $this->tmp . '/b.zip'),
            'the same plan yields byte-identical output — deterministic modulo the clock'
        );
    }

    // ── the re-instantiation drill (criterion 2): a test, not a claim ──────

    public function testTheBundleRoundTripsIntoAReinstantiableTree(): void
    {
        if (!self::hasCommand('unzip')) {
            $this->markTestSkipped('unzip not available — the round-trip cannot be unpacked here');
        }

        $bundle = $this->bundle();
        $manifest = $this->manifest();
        $bundle->write($this->tmp . '/bundle.zip', $bundle->plan($manifest));

        $install = $this->tmp . '/unpacked';
        mkdir($install, 0777, true);
        exec('unzip -q ' . escapeshellarg($this->tmp . '/bundle.zip') . ' -d ' . escapeshellarg($install) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, 'the bundle unpacks: ' . implode("\n", $out));

        // The structure a fresh install needs.
        $this->assertFileExists($install . '/manifest.json');
        $this->assertFileExists($install . '/site/templates/page.php');
        $this->assertFileExists($install . '/css/base.css');
        $this->assertFileExists($install . '/uploads/studio/case.png');

        // Content survives the bundle byte-identical — so a re-render is identical.
        $this->assertSame(
            (string) file_get_contents(CONTENT_DIR . '/99.' . $this->pageSlug . '/index.md'),
            (string) file_get_contents($install . '/content/99.' . $this->pageSlug . '/index.md'),
            'content round-trips byte-identical'
        );
        $this->assertSame(self::MEDIA, (string) file_get_contents($install . '/uploads/studio/case.png'), 'media round-trips');

        // The route list diff is empty: the unpacked manifest carries the same routes,
        // and every route's source file is present in the unpacked content.
        $unpacked = json_decode((string) file_get_contents($install . '/manifest.json'), true);
        $this->assertSame($manifest['routes'], $unpacked['routes'], 'route list diff empty');
        foreach ($manifest['routes'] as $route) {
            $this->assertFileExists($install . '/' . $route['source'], 'route source ' . $route['source'] . ' is in the bundle');
        }
    }

    // ── the fixture + helpers ──────────────────────────────────────────────

    private function bundle(): SourceBundle
    {
        return new SourceBundle(CONTENT_DIR, $this->root, $this->uploads);
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        return [
            'format' => 'cms-gestalt-exit',
            'format_version' => '1.0.0',
            'gestalt_version' => '0.0.0-test',
            'exported_at' => '2026-12-13T00:00:00Z',
            'profile' => 'public',
            'locale' => ['default' => 'en', 'available' => ['en']],
            'routes' => [
                ['url' => '/exit06page/', 'file' => 'exit06page/index.html', 'source' => 'content/99.' . $this->pageSlug . '/index.md', 'kind' => 'page', 'locale' => 'en', 'status' => 'published'],
            ],
            'collections' => [],
            'media' => [
                ['path' => 'uploads/studio/case.png', 'sha256' => hash('sha256', self::MEDIA), 'bytes' => strlen(self::MEDIA), 'alt' => 'case', 'used_by' => ['/exit06page/']],
            ],
            'url_map' => [],
            'lossy' => ['fixture: the test bundle stands in for a real master copy'],
        ];
    }

    /**
     * @param array{files: list<array{path: string}>} $plan
     *
     * @return list<string>
     */
    private static function paths(array $plan): array
    {
        return array_column($plan['files'], 'path');
    }

    private static function hasCommand(string $command): bool
    {
        exec('command -v ' . escapeshellarg($command) . ' >/dev/null 2>&1', $_, $exitCode);

        return $exitCode === 0;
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
}
