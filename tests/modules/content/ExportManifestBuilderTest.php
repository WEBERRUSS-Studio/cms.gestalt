<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Application;
use gestalt\Cache;
use gestalt\CollectionDiscovery;
use gestalt\ExportManifestBuilder;
use gestalt\Page;
use gestalt\PageDiscovery;
use PHPUnit\Framework\TestCase;

/**
 * EXIT-02 — the manifest builder (Decision 0061, the row's acceptance).
 *
 * The fixture is the row's two-collection, two-locale tree: collection A
 * (a published entry with an English and a German variant, a draft, a
 * second published entry), collection B (one published entry), a two-locale
 * page, and an uploads tree with a referenced file, its byte-identical twin
 * under a second path (the dedup rule) and an orphan.
 *
 * The claims pinned here are the acceptance criteria: the shape (1), counts
 * equal to the provider's live answers (2), secret-free by construction with
 * a poisoned fixture config (3), sha256 dedupe with both paths listed (4),
 * deterministic output (5) — plus the usage/alt rows and the loss list.
 */
final class ExportManifestBuilderTest extends TestCase
{
    private string $suffix = '';
    private string $uploads = '';
    private string $collectionA = '';
    private string $collectionB = '';
    private string $pageSlug = '';

    /** @var array<string, mixed> */
    private array $configBackup = [];

    protected function setUp(): void
    {
        $this->suffix = substr(uniqid(), -8);
        $this->collectionA = 'buildera' . $this->suffix;
        $this->collectionB = 'builderb' . $this->suffix;
        $this->pageSlug = 'builderpage' . $this->suffix;

        $this->configBackup = $this->readConfig();
        // The fixture declares the locale policy itself — the test never
        // rides on whatever the installation's config happens to say.
        $this->writeConfig(['locale' => ['default_locale' => 'en', 'available_locales' => ['en', 'de']]]);

        $this->writeContentFixture();
        $this->writeUploadsFixture();

        Cache::instance()->forget('content_directories');
    }

    protected function tearDown(): void
    {
        $this->removeFixture();
        Cache::instance()->forget('content_directories');
        $this->writeConfig($this->configBackup);
    }

    // ── the fixture ───────────────────────────────────────────────────────

    private function writeContentFixture(): void
    {
        $dir = CONTENT_DIR;

        // Collection A — blueprint with two typed fields.
        $a = $dir . '/collections/' . $this->collectionA;
        mkdir($a, 0777, true);
        file_put_contents($a . '/_config.yml', "name: Builder A\nblueprint:\n  fields:\n    title:\n      type: text\n    body:\n      type: markdown\n");
        file_put_contents($a . '/2026-01-01.alpha.md', "---\ntitle: Alpha\nstatus: published\n---\nAlpha body. ![The studio case](uploads/studio/case.png)\n");
        file_put_contents($a . '/2026-01-01.alpha.de.md', "---\ntitle: Alpha DE\nstatus: published\n---\nAlpha DE. ![Der Studio-Fall](uploads/studio/case.png)\n");
        file_put_contents($a . '/2026-01-01.beta.md', "---\ntitle: Beta\nstatus: draft\n---\nBeta body, never exported.\n");
        file_put_contents($a . '/2026-01-02.gamma.md', "---\ntitle: Gamma\nstatus: published\n---\nGamma body.\n");

        // Collection B — one published entry, minimal blueprint.
        $b = $dir . '/collections/' . $this->collectionB;
        mkdir($b, 0777, true);
        file_put_contents($b . '/_config.yml', "name: Builder B\nblueprint:\n  fields:\n    title:\n      type: text\n");
        file_put_contents($b . '/2026-02-01.solo.md', "---\ntitle: Solo\nstatus: published\n---\nSolo body.\n");
        // EXIT-10: an undated entry — slug-only filename, no date prefix. The
        // route inventory used to drop it (availableLocales answered [] for an
        // undated base file) while the router served it.
        file_put_contents($b . '/standalone.md', "---\ntitle: Standalone\nstatus: published\n---\nStandalone body.\n");

        // The two-locale page.
        $page = $dir . '/98.' . $this->pageSlug;
        mkdir($page, 0777, true);
        file_put_contents($page . '/index.md', "---\ntitle: Builder page\n---\nPage body.\n");
        file_put_contents($page . '/index.de.md', "---\ntitle: Builder Seite\n---\nSeiten-Body.\n");
    }

    private function writeUploadsFixture(): void
    {
        $this->uploads = sys_get_temp_dir() . '/gestalt-exit-' . $this->suffix;
        mkdir($this->uploads . '/studio', 0777, true);
        mkdir($this->uploads . '/orphan', 0777, true);
        // The referenced file and its byte-identical twin — the dedup rule.
        file_put_contents($this->uploads . '/studio/case.png', "CASE-CONTENT-AAA");
        file_put_contents($this->uploads . '/studio/case-copy.png', "CASE-CONTENT-AAA");
        // The orphan — reported, not hidden.
        file_put_contents($this->uploads . '/orphan/orphan.bin', "ORPHAN-CONTENT-BBB");
    }

    private function removeFixture(): void
    {
        foreach ([CONTENT_DIR . '/collections/' . $this->collectionA, CONTENT_DIR . '/collections/' . $this->collectionB, CONTENT_DIR . '/98.' . $this->pageSlug] as $dir) {
            $this->removeDirectory($dir);
        }
        $this->removeDirectory($this->uploads);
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
        $property = new \ReflectionProperty(Application::class, 'config');

        return (array) $property->getValue(Application::instance());
    }

    /** @param array<string, mixed> $config */
    private function writeConfig(array $config): void
    {
        $property = new \ReflectionProperty(Application::class, 'config');
        $property->setValue(Application::instance(), $config);
    }

    /** @return array<string, mixed> */
    private function build(): array
    {
        return ExportManifestBuilder::build(['uploadsDir' => $this->uploads]);
    }

    // ── acceptance 1: the shape ───────────────────────────────────────────

    public function testTheManifestCarriesTheNormedShape(): void
    {
        $manifest = $this->build();

        $this->assertSame('cms-gestalt-exit', $manifest['format']);
        $this->assertSame('1.0.0', $manifest['format_version']);
        $this->assertSame('public', $manifest['profile']);
        $this->assertSame(GESTALT_VERSION, $manifest['gestalt_version']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $manifest['exported_at']);
        $this->assertSame(
            ['format', 'format_version', 'gestalt_version', 'exported_at', 'profile', 'locale', 'routes', 'collections', 'media', 'url_map', 'lossy'],
            array_keys($manifest),
            'the key set is the record\'s, in the record\'s order'
        );
        $this->assertSame([], $manifest['url_map'], 'measured: no alias mechanism exists — v1 emits the empty list');
        $this->assertCount(7, $manifest['lossy']);
        foreach (['search', 'forms', 'users', 'API tokens', 'webhooks', 'password gate', 'panel editing'] as $feature) {
            $this->assertStringContainsString($feature, implode("\n", $manifest['lossy']));
        }
    }

    public function testTheLocaleBlockCarriesTheFixturePolicy(): void
    {
        $manifest = $this->build();

        $this->assertSame('en', $manifest['locale']['default']);
        $this->assertContains('de', $manifest['locale']['available'], 'the fixture carries German routes');
        $this->assertContains('en', $manifest['locale']['available']);
        $this->assertSame(count($manifest['locale']['available']), count(array_unique($manifest['locale']['available'])));
    }

    // ── acceptance 2: counts equal the provider's live answers ────────────

    public function testRouteCountsEqualTheProvidersLiveAnswers(): void
    {
        $manifest = $this->build();

        // The recount rides the same discovery the builder reads — the
        // manifest's route count IS the provider's live answer.
        $expected = 0;
        foreach (PageDiscovery::contentDirectories() as $directory) {
            if (PageDiscovery::hasContentFile($directory)) {
                $expected += count((new Page($directory, PageDiscovery::extractSlug(basename($directory))))->getAvailableLocales());
            }
        }
        foreach (CollectionDiscovery::all() as $collection) {
            if ($collection->isGlobals()) {
                continue;
            }
            foreach ($collection->entries() as $entry) {
                if ($entry->isPublished()) {
                    $expected += count($entry->getAvailableLocales());
                }
            }
        }
        $this->assertCount($expected, $manifest['routes']);

        // The fixture's own routes, by name.
        $urls = array_column($manifest['routes'], 'url');
        $this->assertContains('/' . $this->collectionA . '/alpha/', $urls);
        $this->assertContains('/de/' . $this->collectionA . '/alpha/', $urls, 'the German variant routes');
        $this->assertContains('/' . $this->collectionA . '/gamma/', $urls);
        $this->assertNotContains('/' . $this->collectionA . '/beta/', $urls, 'v1 exports published content only');
        $this->assertContains('/' . $this->collectionB . '/solo/', $urls);
        $this->assertContains(
            '/' . $this->collectionB . '/standalone/',
            $urls,
            'the undated entry carries its route — the inventory is the router\'s read path (EXIT-10)'
        );
        $this->assertContains('/' . $this->pageSlug . '/', $urls);
        $this->assertContains('/de/' . $this->pageSlug . '/', $urls);
    }

    public function testEveryRouteRowCarriesTheNormedFields(): void
    {
        $manifest = $this->build();

        foreach ($manifest['routes'] as $route) {
            $this->assertSame(['url', 'file', 'source', 'kind', 'locale', 'status'], array_keys($route));
            $this->assertContains($route['kind'], ['page', 'entry']);
            $this->assertStringStartsWith('/', $route['url']);
            $this->assertStringEndsWith('/', $route['url']);
            $trimmed = ltrim($route['url'], '/');
            $this->assertSame($trimmed === '' ? 'index.html' : $trimmed . 'index.html', $route['file']);
            // The source rides the installation's own shape: content files
            // carry the `content/` prefix, module co-located files ride
            // repo-root-relative ("modules/...").
            $onDisk = str_starts_with($route['source'], 'content/')
                ? CONTENT_DIR . '/' . substr($route['source'], strlen('content/'))
                : BASE_PATH . '/' . $route['source'];
            $this->assertFileExists($onDisk, "the route's source exists: {$route['source']}");
        }
    }

    public function testCollectionCountsAndFieldMapsEqualTheProvidersLiveAnswers(): void
    {
        $manifest = $this->build();
        $byName = [];
        foreach ($manifest['collections'] as $collection) {
            $byName[$collection['name']] = $collection;
        }

        $published = CollectionDiscovery::all();
        $this->assertCount(count($published), $manifest['collections']);
        foreach ($published as $collection) {
            $this->assertArrayHasKey($collection->slug(), $byName);
            $this->assertSame(
                $collection->entries()->published()->count(),
                $byName[$collection->slug()]['entries'],
                'the entries count is the provider\'s published answer'
            );
        }

        $this->assertSame(['title' => 'text', 'body' => 'markdown'], $byName[$this->collectionA]['fields']);
        $this->assertSame(['title' => 'text'], $byName[$this->collectionB]['fields']);
        $this->assertSame(2, $byName[$this->collectionA]['entries'], 'alpha + gamma; beta is a draft');
        $this->assertSame(2, $byName[$this->collectionB]['entries'], 'solo + standalone (EXIT-10: the undated entry counts, as it always did)');
    }

    public function testMediaCountEqualsTheUploadsTree(): void
    {
        $manifest = $this->build();

        // Three files, two unique contents — the dedup rule.
        $this->assertCount(2, $manifest['media'], 'the twin dedupes into one entry');
    }

    // ── acceptance 3: secret-free by construction ─────────────────────────

    public function testTheManifestNeverCarriesConfigValues(): void
    {
        $this->writeConfig([
            'locale' => ['default_locale' => 'en', 'available_locales' => ['en', 'de']],
            'security' => ['api_token' => 'POISON-TOKEN-9f3a'],
            'site' => ['admin_password_hash' => 'POISON-HASH-7b2c', 'secret' => 'POISON-SECRET-5d1e'],
        ]);

        $json = ExportManifestBuilder::toJson($this->build());

        $this->assertStringNotContainsString('POISON-TOKEN-9f3a', $json);
        $this->assertStringNotContainsString('POISON-HASH-7b2c', $json);
        $this->assertStringNotContainsString('POISON-SECRET-5d1e', $json);
        $this->assertStringNotContainsString('api_token', $json);
        $this->assertStringNotContainsString('admin_password_hash', $json);
    }

    // ── acceptance 4: sha256 dedupe, both paths listed ────────────────────

    public function testIdenticalFilesDedupeToOneEntryWithBothPaths(): void
    {
        $manifest = $this->build();

        $deduped = array_values(array_filter(
            $manifest['media'],
            static fn(array $entry): bool => is_array($entry['path']),
        ));
        $this->assertCount(1, $deduped, 'the twin rides one entry');
        $this->assertSame(
            ['uploads/studio/case-copy.png', 'uploads/studio/case.png'],
            $deduped[0]['path'],
            'both paths are listed, sorted'
        );
        $this->assertSame(16, $deduped[0]['bytes'], 'the shared content size');
        $this->assertSame(hash('sha256', 'CASE-CONTENT-AAA'), $deduped[0]['sha256']);
        // The references are sorted by document path before the alt is
        // mined: "2026-01-01.alpha.de.md" sorts before "2026-01-01.alpha.md",
        // so the German document's alt is the deterministic answer — the
        // norm that keeps the alt machine-independent (CI caught the
        // unsorted first, which rode directory-scan order).
        $this->assertSame('Der Studio-Fall', $deduped[0]['alt'], 'the alt rides the first non-empty image reference in document-path order');
    }

    public function testOrphansAreReportedNotHidden(): void
    {
        $manifest = $this->build();

        $orphan = null;
        foreach ($manifest['media'] as $entry) {
            if ($entry['path'] === 'uploads/orphan/orphan.bin') {
                $orphan = $entry;
            }
        }
        $this->assertNotNull($orphan, 'the orphan rides the inventory');
        $this->assertSame([], $orphan['used_by']);
        $this->assertSame('', $orphan['alt']);
    }

    public function testUsedByListsTheRoutesReferencingTheFile(): void
    {
        $manifest = $this->build();

        $deduped = array_values(array_filter(
            $manifest['media'],
            static fn(array $entry): bool => is_array($entry['path']),
        ))[0];

        $this->assertSame(
            ['/' . $this->collectionA . '/alpha/', '/de/' . $this->collectionA . '/alpha/'],
            $deduped['used_by'],
            'both locale routes of the referencing entry'
        );
    }

    // ── acceptance 5: deterministic output ────────────────────────────────

    public function testTwoRunsWithTheSameClockAreByteIdentical(): void
    {
        $options = ['uploadsDir' => $this->uploads, 'generatedAt' => '2026-12-13T00:00:00Z'];

        $this->assertSame(
            ExportManifestBuilder::toJson(ExportManifestBuilder::build($options)),
            ExportManifestBuilder::toJson(ExportManifestBuilder::build($options)),
        );
    }

    public function testTwoRunsWithoutAnInjectedClockDifferOnlyInTheTimestamp(): void
    {
        $first = ExportManifestBuilder::build(['uploadsDir' => $this->uploads]);
        $second = ExportManifestBuilder::build(['uploadsDir' => $this->uploads]);

        $first['exported_at'] = '';
        $second['exported_at'] = '';
        $this->assertSame(
            ExportManifestBuilder::toJson($first),
            ExportManifestBuilder::toJson($second),
        );
    }

    public function testRoutesCollectionsAndMediaAreStablySorted(): void
    {
        $manifest = $this->build();

        $urls = array_column($manifest['routes'], 'url');
        $sortedUrls = $urls;
        sort($sortedUrls);
        $this->assertSame($sortedUrls, $urls, 'routes sort by url');

        $names = array_column($manifest['collections'], 'name');
        $sortedNames = $names;
        sort($sortedNames);
        $this->assertSame($sortedNames, $names, 'collections sort by name');

        $paths = array_map(
            static fn(array $entry): string => is_array($entry['path']) ? $entry['path'][0] : $entry['path'],
            $manifest['media'],
        );
        $sortedPaths = $paths;
        sort($sortedPaths);
        $this->assertSame($sortedPaths, $paths, 'media sort by primary path');
    }
}
