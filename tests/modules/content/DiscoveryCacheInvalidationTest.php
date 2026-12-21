<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Discovery;
use gestalt\Entry;
use gestalt\Locale;
use gestalt\ModuleRegistry;
use gestalt\Response;
use gestalt\TrashedEntry;
use gestalt\tests\TestCase;

/**
 * QUALITY-112 — content writes invalidate warm discovery bodies at the library layer.
 *
 * The sitemap key depends on the page size and page count; the feed key depends
 * on the collection and locale. The regression therefore reads through the real
 * Discovery router, warms both bodies, acts through Entry/Collection library
 * methods, and reads them again without an API-door cache flush.
 */
final class DiscoveryCacheInvalidationTest extends TestCase
{
    private string $run = '';
    private string $collectionName = '';
    private string $collectionDir = '';
    private ?array $localeConfigBefore = null;
    private ?string $localeCurrentBefore = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->run = substr(md5(uniqid('', true)), 0, 8);
        $this->collectionName = 'q112-' . $this->run;
        $this->collectionDir = CONTENT_COLLECTIONS_DIR . '/' . $this->collectionName;
        mkdir($this->collectionDir, 0777, true);
        file_put_contents($this->collectionDir . '/_config.yml', implode("\n", [
            'name: Q112 Before',
            'template: news',
            'revisions: false',
            'blueprint:',
            '  fields:',
            '    title:',
            '      type: text',
            '    status:',
            '      type: text',
            '    date:',
            '      type: date',
            '    excerpt:',
            '      type: textarea',
        ]) . "\n");
        $this->writeEntry('first.md', 'First', 'published');

        $config = new \ReflectionProperty(Locale::class, 'config');
        $current = new \ReflectionProperty(Locale::class, 'current');
        $this->localeConfigBefore = $config->getValue();
        $this->localeCurrentBefore = $current->getValue();
        Locale::init(['available_locales' => ['en', 'de'], 'default_locale' => 'en']);
        Locale::set('en');

        cache()->flush();
    }

    protected function tearDown(): void
    {
        Collection::clearCache($this->collectionName);
        $this->removeTree($this->collectionDir);
        $this->removeTree(CONTENT_TRASH_DIR . '/' . $this->collectionName);
        cache()->flush();
        foreach (glob(CACHE_DIR . '/tags_*.json') ?: [] as $tagFile) {
            @unlink($tagFile);
        }

        (new \ReflectionProperty(Locale::class, 'config'))->setValue(null, $this->localeConfigBefore);
        (new \ReflectionProperty(Locale::class, 'current'))->setValue(null, $this->localeCurrentBefore);
        parent::tearDown();
    }

    public function testEntrySaveInvalidatesWarmBodiesForEveryLocaleAndColdRead(): void
    {
        cache()->set('q112:unrelated', 'keep');
        $this->warmDiscovery();
        Locale::set('de');
        $this->body($this->feedPath());
        Locale::set('en');

        $entry = $this->entry();
        $this->assertTrue($entry->save(['title' => 'After', 'status' => 'published'], true));
        $this->assertStringContainsString('After', $this->body($this->feedPath()));
        $this->assertSame('keep', cache()->get('q112:unrelated'));

        $this->warmDiscovery();
        Locale::set('de');
        $this->body($this->feedPath());
        Locale::set('en');

        $this->assertTrue($entry->save(['status' => 'draft'], true));
        $this->assertSame('keep', cache()->get('q112:unrelated'));
        foreach (['en', 'de'] as $locale) {
            Locale::set($locale);
            $feed = $this->body($this->feedPath());
            $this->assertStringNotContainsString('After', $feed);
            $this->assertStringNotContainsString('/' . $this->collectionName . '/first', $feed);
            $this->assertStringNotContainsString(
                '/' . $this->collectionName . '/first',
                $this->body('/sitemap.xml')
            );
        }

        cache()->flush();
        Locale::set('en');
        $this->assertStringNotContainsString('After', $this->body($this->feedPath()));
        $this->assertStringNotContainsString(
            '/' . $this->collectionName . '/first',
            $this->body('/sitemap.xml')
        );
    }

    public function testLegacyUntaggedBodyIsRegeneratedAfterWriteBeforeFirstRead(): void
    {
        cache()->set('discovery:feed:' . $this->collectionName . ':en', 'legacy-stale-body');
        cache()->set('q112:unrelated', 'keep');

        $this->assertTrue($this->entry()->save(['title' => 'After', 'status' => 'published'], true));

        $feed = $this->body($this->feedPath());
        $this->assertStringContainsString('After', $feed);
        $this->assertStringNotContainsString('legacy-stale-body', $feed);
        $this->assertSame('keep', cache()->get('q112:unrelated'));
    }

    public function testEntryRenameInvalidatesWarmFeedAndSitemap(): void
    {
        $this->warmDiscovery();

        $this->assertTrue($this->entry()->saveAs('renamed.md', ['title' => 'Renamed']));

        $feed = $this->body($this->feedPath());
        $this->assertStringContainsString('Renamed', $feed);
        $this->assertStringContainsString('/' . $this->collectionName . '/renamed', $feed);
        $this->assertStringNotContainsString('/' . $this->collectionName . '/first', $feed);
        $sitemap = $this->body('/sitemap.xml');
        $this->assertStringContainsString('/' . $this->collectionName . '/renamed', $sitemap);
        $this->assertStringNotContainsString('/' . $this->collectionName . '/first', $sitemap);

        cache()->flush();
        $this->assertStringContainsString(
            '/' . $this->collectionName . '/renamed',
            $this->body('/sitemap.xml')
        );
    }

    public function testEntryRenameInvalidatesBodyWarmedBetweenSaveAndOldUnlink(): void
    {
        $entry = new class($this->collectionDir, 'first.md', $this->collection()) extends Entry {
            public ?\Closure $afterSave = null;

            public function save(
                array $data = [],
                bool $skipValidation = false,
                ?array $precondition = null
            ): bool|array {
                $result = parent::save($data, $skipValidation, $precondition);
                if ($result === true && $this->afterSave !== null) {
                    ($this->afterSave)();
                }
                return $result;
            }
        };
        $entry->afterSave = function (): void {
            $this->warmDiscovery();
            $this->assertStringContainsString(
                '/' . $this->collectionName . '/first',
                $this->body($this->feedPath())
            );
        };

        $this->assertTrue($entry->saveAs('renamed.md', ['title' => 'Renamed']));

        $feed = $this->body($this->feedPath());
        $this->assertStringContainsString('Renamed', $feed);
        $this->assertStringContainsString('/' . $this->collectionName . '/renamed', $feed);
        $this->assertStringNotContainsString('/' . $this->collectionName . '/first', $feed);
    }

    public function testLibraryEntryCreateInvalidatesWarmDiscoveryBodies(): void
    {
        $this->warmDiscovery();

        $created = $this->collection()->create([
            'title' => 'Created',
            'date' => '2026-12-02',
            'status' => 'published',
            'excerpt' => 'Created excerpt',
        ]);
        $this->assertInstanceOf(Entry::class, $created);

        $feed = $this->body($this->feedPath());
        $this->assertStringContainsString('Created', $feed);
        $this->assertStringContainsString('/' . $this->collectionName . '/created', $feed);
        $this->assertStringContainsString(
            '/' . $this->collectionName . '/created',
            $this->body('/sitemap.xml')
        );

        cache()->flush();
        $this->assertStringContainsString('Created', $this->body($this->feedPath()));
    }

    public function testLibraryEntryDeleteInvalidatesWarmDiscoveryBodies(): void
    {
        $this->warmDiscovery();

        $this->assertTrue($this->entry()->delete());

        $feed = $this->body($this->feedPath());
        $this->assertStringNotContainsString('/' . $this->collectionName . '/first', $feed);
        $this->assertStringNotContainsString(
            '/' . $this->collectionName . '/first',
            $this->body('/sitemap.xml')
        );

        cache()->flush();
        $this->assertStringNotContainsString(
            '/' . $this->collectionName . '/first',
            $this->body('/sitemap.xml')
        );
    }

    public function testLibraryTrashInvalidatesWarmDiscoveryBodies(): void
    {
        $this->warmDiscovery();

        $this->assertTrue($this->entry()->trash('tester'));

        $this->assertStringNotContainsString(
            '/' . $this->collectionName . '/first',
            $this->body($this->feedPath())
        );
        $this->assertStringNotContainsString(
            '/' . $this->collectionName . '/first',
            $this->body('/sitemap.xml')
        );
    }

    public function testLibraryRestoreInvalidatesWarmDiscoveryBodies(): void
    {
        $this->assertTrue($this->entry()->trash('tester'));
        cache()->flush();
        $this->warmDiscovery();

        $trashed = TrashedEntry::find($this->collectionName, 'first.md');
        $this->assertNotNull($trashed);
        $this->assertTrue($trashed->restore());

        $this->assertStringContainsString(
            '/' . $this->collectionName . '/first',
            $this->body($this->feedPath())
        );
        $this->assertStringContainsString(
            '/' . $this->collectionName . '/first',
            $this->body('/sitemap.xml')
        );
    }

    public function testEntryWriteInvalidatesEveryWarmPaginatedSitemapKey(): void
    {
        $this->writeEntry('second.md', 'Second', 'published');
        \gestalt\tests\Support\SiteConfigFixture::write(
            SITE_CONFIG_FILE,
            [],
            ['seo' => ['sitemapPageSize' => 1]]
        );
        cache()->flush();

        $index = $this->body('/sitemap.xml');
        $this->assertStringContainsString('<sitemapindex', $index);
        preg_match_all('#sitemap-(\\d+)\\.xml#', $index, $matches);
        $pages = array_values(array_unique(array_map('intval', $matches[1])));
        $this->assertNotEmpty($pages);
        $warm = '';
        foreach ($pages as $page) {
            $warm .= $this->body('/sitemap-' . $page . '.xml');
        }
        $this->assertStringContainsString('/' . $this->collectionName . '/first', $warm);

        $this->assertTrue($this->entry()->delete());

        foreach ($pages as $page) {
            $response = $this->discovery('/sitemap-' . $page . '.xml');
            if ($response !== null) {
                $this->assertStringNotContainsString(
                    '/' . $this->collectionName . '/first',
                    (string) $response->body()
                );
            }
        }
        $this->assertSitemapExcludesFirst();

        cache()->flush();
        $this->assertSitemapExcludesFirst();
    }

    public function testCollectionConfigSaveInvalidatesWarmFeedTitle(): void
    {
        $this->warmDiscovery();
        $collection = $this->collection();

        $this->assertTrue($collection->saveConfig($collection->mergeConfig([
            'name' => 'Q112 After',
            'template' => 'news',
            'entryTemplate' => '',
        ])));

        $feed = $this->body($this->feedPath());
        $this->assertStringContainsString('Q112 After', $feed);
        $this->assertStringNotContainsString('Q112 Before', $feed);
    }

    public function testCollectionDirectoryCreationInvalidatesWarmFeed(): void
    {
        unlink($this->collectionDir . '/_config.yml');
        cache()->flush();
        $fallbackTitle = ucfirst($this->collectionName);
        $this->assertStringContainsString($fallbackTitle, $this->body($this->feedPath()));

        $collection = $this->collection();
        $collection->setConfig(['name' => 'Q112 Created']);
        $this->assertTrue($collection->createDirectory());

        $this->assertStringContainsString('Q112 Created', $this->body($this->feedPath()));
    }

    public function testCollectionDeleteInvalidatesWarmSitemap(): void
    {
        $this->warmDiscovery();

        $this->assertTrue($this->collection()->delete());

        $this->assertNull($this->discovery($this->feedPath()));
        $this->assertStringNotContainsString(
            '/' . $this->collectionName . '/first',
            $this->body('/sitemap.xml')
        );

        cache()->flush();
        $this->assertStringNotContainsString(
            '/' . $this->collectionName . '/first',
            $this->body('/sitemap.xml')
        );
    }

    private function writeEntry(string $filename, string $title, string $status): void
    {
        file_put_contents($this->collectionDir . '/' . $filename, "---\n"
            . 'title: ' . $title . "\n"
            . 'status: ' . $status . "\n"
            . "date: 2026-12-01\n"
            . 'excerpt: ' . $title . " excerpt\n"
            . "---\n\nBody.\n");
    }

    private function collection(): Collection
    {
        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);
        return $collection;
    }

    private function entry(): Entry
    {
        $entry = $this->collection()->find('first');
        $this->assertInstanceOf(Entry::class, $entry);
        return $entry;
    }

    private function feedPath(): string
    {
        return '/' . $this->collectionName . '/feed.xml';
    }

    private function discovery(string $path): ?Response
    {
        return Discovery::route($path, ModuleRegistry::instance()->contentProvider());
    }

    private function body(string $path): string
    {
        $response = $this->discovery($path);
        $this->assertNotNull($response, $path . ' is a discovery path');
        return (string) $response->body();
    }

    private function warmDiscovery(): void
    {
        $feed = $this->body($this->feedPath());
        $sitemap = $this->body('/sitemap.xml');
        $this->assertSame($feed, $this->body($this->feedPath()), 'the feed warm is a cache hit');
        $this->assertSame($sitemap, $this->body('/sitemap.xml'), 'the sitemap warm is a cache hit');
    }

    private function assertSitemapExcludesFirst(): void
    {
        $index = $this->body('/sitemap.xml');
        $paths = ['/sitemap.xml'];
        if (str_contains($index, '<sitemapindex')) {
            preg_match_all('#sitemap-(\\d+)\\.xml#', $index, $matches);
            $paths = array_map(
                static fn (int $page): string => '/sitemap-' . $page . '.xml',
                array_values(array_unique(array_map('intval', $matches[1])))
            );
        }

        foreach ($paths as $path) {
            $response = $this->discovery($path);
            $this->assertNotNull($response);
            $this->assertStringNotContainsString(
                '/' . $this->collectionName . '/first',
                (string) $response->body()
            );
        }
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
