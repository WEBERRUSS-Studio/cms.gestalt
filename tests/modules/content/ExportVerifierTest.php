<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Application;
use gestalt\Cache;
use gestalt\ExportManifestBuilder;
use gestalt\ExportVerifier;
use PHPUnit\Framework\TestCase;

/**
 * EXIT-04 — the export verifier (Decision 0061 §3 rule 1: countability made
 * executable).
 *
 * The fixture is the row's own: a clean export (every route present, media
 * matching, every internal link resolving) and the planted defects — a
 * deleted route file, a corrupted media byte, a broken internal link, a count
 * drift — each turning the named check red. A check that cannot run (no
 * manifest) is a failure, never a silent pass: the doctor's discipline.
 *
 * The clean fixture is a v1-shaped export: HTML that references only the
 * manifest's own inventory (routes + media). The link check narrows with the
 * EXIT-08 scope finding resolved — it judges the references the v1 model
 * carries (routes, media, the home alias, design assets) and lists the routes
 * the model does not carry (collection listings per Decision 0061, the panel,
 * a template route) as boundaries, never failures.
 */
final class ExportVerifierTest extends TestCase
{
    private const MEDIA = 'CASE-CONTENT-EXIT04';

    private string $tmp = '';

    private string $uploads = '';

    /** @var array<string, mixed> */
    private array $configBackup = [];

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/gestalt-exit04-' . substr(uniqid(), -8);
        mkdir($this->tmp, 0777, true);

        $this->configBackup = $this->readConfig();
        $this->writeConfig(['locale' => ['default_locale' => 'en', 'available_locales' => ['en']]]);

        $this->uploads = $this->tmp . '/uploads-src';
        mkdir($this->uploads . '/studio', 0777, true);
        file_put_contents($this->uploads . '/studio/case.png', self::MEDIA);

        Cache::instance()->forget('content_directories');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tmp);
        Cache::instance()->forget('content_directories');
        $this->writeConfig($this->configBackup);
    }

    // ── the clean fixture ──────────────────────────────────────────────────

    public function testTheCleanExportPassesEveryArtefactCheck(): void
    {
        $dir = $this->cleanExport();

        $verifier = new ExportVerifier();
        $verifier->load($dir);

        $this->assertNull($verifier->manifestError());
        $this->assertTrue($verifier->checkRoutes()['ok'], 'routes reconcile');
        $this->assertTrue($verifier->checkMedia()['ok'], 'media matches its hashes');
        $this->assertTrue($verifier->checkLinks()['ok'], 'every internal link resolves');
    }

    // ── check 1: route reconciliation ──────────────────────────────────────

    public function testAMissingRouteFileIsNamed(): void
    {
        $dir = $this->cleanExport();
        unlink($dir . '/about/index.html');

        $result = $this->verifier($dir)->checkRoutes();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('missing: about/index.html', implode("\n", $result['lines']));
    }

    public function testAnExtraFileIsNamed(): void
    {
        $dir = $this->cleanExport();
        file_put_contents($dir . '/stray.txt', 'not part of the export');

        $result = $this->verifier($dir)->checkRoutes();

        $this->assertFalse($result['ok']);
        $joined = implode("\n", $result['lines']);
        $this->assertStringContainsString('extra', $joined);
        $this->assertStringContainsString('stray.txt', $joined);
    }

    // ── check 2: media integrity ───────────────────────────────────────────

    public function testACorruptedMediaByteIsNamed(): void
    {
        $dir = $this->cleanExport();
        // A length-preserving corruption: the byte count still matches, so
        // only the sha256 check can catch it — the size check stands down.
        file_put_contents($dir . '/uploads/studio/case.png', str_replace('CASE', 'XASE', self::MEDIA));

        $result = $this->verifier($dir)->checkMedia();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('sha256 does not match', implode("\n", $result['lines']));
    }

    public function testAMissingMediaFileIsNamed(): void
    {
        $dir = $this->cleanExport();
        unlink($dir . '/uploads/studio/case.png');

        $result = $this->verifier($dir)->checkMedia();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('missing from the export', implode("\n", $result['lines']));
    }

    public function testAByteCountMismatchIsNamed(): void
    {
        $dir = $this->cleanExport();
        // The manifest claims a wrong byte count — the sha256 still matches,
        // so the size check stands on its own.
        $manifestPath = $dir . '/manifest.json';
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $manifest['media'][0]['bytes'] = 999999;
        file_put_contents($manifestPath, (string) json_encode($manifest));

        $result = $this->verifier($dir)->checkMedia();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('bytes on disk', implode("\n", $result['lines']));
    }

    // ── check 3: link check ────────────────────────────────────────────────

    public function testABrokenInScopeLinkIsNamed(): void
    {
        $dir = $this->cleanExport();
        // The entry route's file goes missing; the about page links to it.
        // The reference names a carried shape (a manifest route) that is not
        // there — the one failure the link check exists for.
        unlink($dir . '/posts/hello/index.html');

        $result = $this->verifier($dir)->checkLinks();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('../posts/hello/', implode("\n", $result['lines']));
    }

    public function testAMissingThemeAssetIsNamed(): void
    {
        $dir = $this->cleanExport();
        // A stylesheet the freeze references but did not carry — the EXIT-08
        // scope finding's defect class, in scope now that design assets ride.
        file_put_contents(
            $dir . '/about/index.html',
            "<html><body><link href=\"../css/base.css\" rel=\"stylesheet\"></body></html>"
        );

        $result = $this->verifier($dir)->checkLinks();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('../css/base.css', implode("\n", $result['lines']));
    }

    public function testThemeAssetAndHomeLinksResolve(): void
    {
        $dir = $this->cleanExport();
        // The freeze carries the design asset and the home alias; the page
        // references both — at its own depth (../ climbs one for the asset,
        // ../ names the root document).
        mkdir($dir . '/css', 0777, true);
        file_put_contents($dir . '/css/base.css', 'body{}');
        file_put_contents($dir . '/index.html', "<html><body>home</body></html>");
        file_put_contents(
            $dir . '/about/index.html',
            "<html><body><link href=\"../css/base.css\" rel=\"stylesheet\"><a href=\"../\">home</a></body></html>"
        );

        $result = $this->verifier($dir)->checkLinks();

        $this->assertTrue($result['ok'], implode("\n", $result['lines']));
    }

    public function testRoutesTheModelDoesNotCarryAreBoundariesNotFailures(): void
    {
        $dir = $this->cleanExport();
        // A collection listing (Decision 0061 keeps it out), the panel, and a
        // template route the content never names: boundaries, listed like
        // external URLs — never judged. The check stays green.
        file_put_contents(
            $dir . '/about/index.html',
            "<html><body>"
            . "<a href=\"../news/\">news</a>"
            . "<a href=\"../panel/\">panel</a>"
            . "<a href=\"../product/\">product</a>"
            . "</body></html>"
        );

        $result = $this->verifier($dir)->checkLinks();

        $this->assertTrue($result['ok'], 'boundaries never fail the link check');
        $joined = implode("\n", $result['lines']);
        $this->assertStringContainsString('boundary', $joined);
        $this->assertStringContainsString('3 boundary', $joined, 'the three out-of-model references are counted');
    }

    public function testExternalUrlsAreListedNotJudged(): void
    {
        $dir = $this->cleanExport();
        // The clean fixture already carries one external URL; adding more must
        // not turn the check red — externals are listed, never judged.
        file_put_contents(
            $dir . '/about/index.html',
            "<html><body><a href=\"https://example.com/a\">a</a><a href=\"mailto:x@example.test\">m</a></body></html>"
        );

        $result = $this->verifier($dir)->checkLinks();

        $this->assertTrue($result['ok'], 'external URLs never fail the link check');
        $this->assertStringContainsString('external listed, not judged', implode("\n", $result['lines']));
    }

    public function testFragmentLinksAreSkipped(): void
    {
        $dir = $this->cleanExport();
        file_put_contents($dir . '/about/index.html', "<html><body><a href=\"#top\">top</a></body></html>");

        $result = $this->verifier($dir)->checkLinks();

        $this->assertTrue($result['ok'], 'a fragment names no file — it is skipped, not judged');
    }

    // ── the manifest-is-the-contract floor ─────────────────────────────────

    public function testAMissingManifestIsAFailureNotASilentPass(): void
    {
        $dir = $this->tmp . '/no-manifest';
        mkdir($dir, 0777, true);

        $verifier = new ExportVerifier();
        $verifier->load($dir);

        $this->assertNotNull($verifier->manifestError());
        $this->assertFalse($verifier->checkRoutes()['ok']);
        $this->assertFalse($verifier->checkMedia()['ok']);
        $this->assertFalse($verifier->checkLinks()['ok']);
    }

    // ── check 4: live reconciliation ───────────────────────────────────────

    public function testLiveReconciliationAgreesWithAFreshInventory(): void
    {
        $dir = $this->liveExport(ExportManifestBuilder::build(['uploadsDir' => $this->uploads]));

        $result = $this->verifier($dir)->checkLive();

        $this->assertTrue($result['ok'], implode("\n", $result['lines']));
        $this->assertStringContainsString('live', $result['lines'][0]);
    }

    public function testLiveReconciliationNamesTheDivergenceWithBothNumbers(): void
    {
        $manifest = ExportManifestBuilder::build(['uploadsDir' => $this->uploads]);
        $this->assertNotEmpty($manifest['routes'], 'the installation carries routes to drift');
        array_pop($manifest['routes']); // a stale manifest: one route short of the live tree
        $dir = $this->liveExport($manifest);

        $result = $this->verifier($dir)->checkLive();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('diverged: routes: manifest', implode("\n", $result['lines']));
    }

    // ── the fixture builders ───────────────────────────────────────────────

    private function verifier(string $dir): ExportVerifier
    {
        $verifier = new ExportVerifier($this->uploads);
        $verifier->load($dir);

        return $verifier;
    }

    /**
     * The clean, v1-shaped export: two routes, one media file, HTML that
     * references only the manifest's own inventory.
     */
    private function cleanExport(): string
    {
        $dir = $this->tmp . '/clean-' . substr(uniqid(), -6);
        mkdir($dir . '/about', 0777, true);
        mkdir($dir . '/posts/hello', 0777, true);
        mkdir($dir . '/uploads/studio', 0777, true);

        file_put_contents($dir . '/about/index.html', $this->aboutHtml());
        file_put_contents($dir . '/posts/hello/index.html', $this->postHtml());
        file_put_contents($dir . '/uploads/studio/case.png', self::MEDIA);
        file_put_contents($dir . '/manifest.json', (string) json_encode($this->cleanManifest()));

        return $dir;
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function liveExport(array $manifest): string
    {
        $dir = $this->tmp . '/live-' . substr(uniqid(), -6);
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/manifest.json', (string) json_encode($manifest));

        return $dir;
    }

    /**
     * @return array<string, mixed>
     */
    private function cleanManifest(): array
    {
        return [
            'format' => 'cms-gestalt-exit',
            'format_version' => '1.0.0',
            'profile' => 'public',
            'locale' => ['default' => 'en', 'available' => ['en']],
            'routes' => [
                ['url' => '/about/', 'file' => 'about/index.html', 'source' => 'content/02.about/index.md', 'kind' => 'page', 'locale' => 'en', 'status' => 'published'],
                ['url' => '/posts/hello/', 'file' => 'posts/hello/index.html', 'source' => 'collections/posts/hello.md', 'kind' => 'entry', 'locale' => 'en', 'status' => 'published'],
            ],
            'collections' => [
                ['name' => 'posts', 'fields' => ['title' => 'text'], 'entries' => 1],
            ],
            'media' => [
                ['path' => 'uploads/studio/case.png', 'sha256' => hash('sha256', self::MEDIA), 'bytes' => strlen(self::MEDIA), 'alt' => 'case', 'used_by' => ['/posts/hello/']],
            ],
            'url_map' => [],
            'lossy' => ['fixture: the test export stands in for a real freeze'],
        ];
    }

    private function aboutHtml(): string
    {
        return "<html><body>\n"
            . "<a href=\"../about/\">about</a>\n"
            . "<a href=\"../posts/hello/\">hello</a>\n"
            . "<img src=\"../uploads/studio/case.png\" alt=\"case\">\n"
            . "<a href=\"https://example.com/ext\">external</a>\n"
            . "<a href=\"#top\">anchor</a>\n"
            . "</body></html>\n";
    }

    private function postHtml(): string
    {
        return "<html><body>\n"
            . "<a href=\"../../about/\">about</a>\n"
            . "<img src=\"../../uploads/studio/case.png\" alt=\"case\">\n"
            . "</body></html>\n";
    }

    // ── house helpers ──────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function readConfig(): array
    {
        $property = new \ReflectionProperty(Application::class, 'config');

        return (array) $property->getValue(Application::instance());
    }

    /** @param array<string, mixed> $config */
    private function writeConfig(array $config): void
    {
        $property = new \ReflectionProperty(Application::class, 'config');
        $property->setValue(Application::instance(), $config);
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