<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\ContentDomainProvider;
use gestalt\Discovery;
use gestalt\Locale;
use gestalt\Page;
use gestalt\Response;
use gestalt\tests\TestCase;

/**
 * QUALITY-113 — page writes and deletes rotate the discovery generation.
 *
 * The sitemap is warmed through the real router before each library mutation.
 * The tests deliberately use the model doors, not an API-door cache flush.
 */
final class PageDiscoveryCacheInvalidationTest extends TestCase
{
    private string $run = '';

    /** @var list<string> */
    private array $directories = [];

    /** @var list<string> */
    private array $revisionSlugs = [];

    private ?array $localeConfigBefore = null;
    private ?string $localeCurrentBefore = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->run = substr(md5(uniqid('', true)), 0, 8);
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
        foreach ($this->directories as $directory) {
            $this->removeTree($directory);
        }
        foreach ($this->revisionSlugs as $slug) {
            $this->removeTree(CONTENT_REVISIONS_DIR . '/pages/' . $slug);
        }
        cache()->flush();
        foreach (glob(CACHE_DIR . '/tags_*.json') ?: [] as $tagFile) {
            @unlink($tagFile);
        }

        (new \ReflectionProperty(Locale::class, 'config'))->setValue(null, $this->localeConfigBefore);
        (new \ReflectionProperty(Locale::class, 'current'))->setValue(null, $this->localeCurrentBefore);
        parent::tearDown();
    }

    public function testPageSaveInvalidatesWarmSitemapAndKeepsUnrelatedEntries(): void
    {
        $page = $this->page('save');
        $warm = $this->warmSitemap();
        $generation = cache()->get('discovery:generation');
        cache()->set('q113:unrelated', 'keep');

        $this->assertTrue($page->save(['title' => 'After']));

        $this->assertNotSame($generation, cache()->get('discovery:generation'));
        $this->assertNotSame($warm, $this->sitemap());
        $this->assertSame('keep', cache()->get('q113:unrelated'));

        cache()->flush();
        $this->assertNotSame($warm, $this->sitemap(), 'the cold read must also describe the saved page');
    }

    public function testFirstPageWriteInvalidatesWarmSitemap(): void
    {
        $slug = 'q113-first-' . $this->run;
        $directory = CONTENT_DIR . '/98.' . $slug;
        $this->directories[] = $directory;
        $this->revisionSlugs[] = $slug;
        $warm = $this->warmSitemap();
        $this->assertStringNotContainsString('/' . $slug, $warm);

        mkdir($directory, 0777, true);
        $page = new Page($directory, $slug);
        $this->assertTrue($page->save(['title' => 'Created']));

        $after = $this->sitemap();
        $this->assertStringContainsString('/' . $slug, $after);
        $this->assertStringNotContainsString('/' . $slug, $warm);
    }

    public function testPageDeleteInvalidatesWarmSitemap(): void
    {
        $page = $this->page('delete');
        $slug = $page->slug();
        $warm = $this->warmSitemap();
        $this->assertStringContainsString('/' . $slug, $warm);
        cache()->set('q113:unrelated', 'keep');

        $this->assertTrue($page->delete());

        $after = $this->sitemap();
        $this->assertStringNotContainsString('/' . $slug, $after);
        $this->assertNotSame($warm, $after);
        $this->assertSame('keep', cache()->get('q113:unrelated'));
    }

    public function testLocaleCloneInvalidatesWarmSitemap(): void
    {
        $page = $this->page('locale');
        $this->warmSitemap();
        $generation = cache()->get('discovery:generation');

        $clone = $page->cloneToLocale('de');

        $this->assertInstanceOf(Page::class, $clone);
        $this->assertFileExists($page->directory() . '/index.de.md');
        $this->assertNotSame($generation, cache()->get('discovery:generation'));
    }

    public function testLocaleDeleteInvalidatesWarmSitemapAtTheLibrarySeam(): void
    {
        $page = $this->page('locale-delete');
        $this->assertInstanceOf(Page::class, $page->cloneToLocale('de'));
        $this->warmSitemap();
        $generation = cache()->get('discovery:generation');

        $this->assertTrue($page->deleteTranslationFile('de'));

        $this->assertFileDoesNotExist($page->directory() . '/index.de.md');
        $this->assertNotSame($generation, cache()->get('discovery:generation'));
    }

    private function page(string $kind): Page
    {
        $slug = 'q113-' . $kind . '-' . $this->run;
        $directory = CONTENT_DIR . '/98.' . $slug;
        $this->directories[] = $directory;
        $this->revisionSlugs[] = $slug;
        mkdir($directory, 0777, true);
        $file = $directory . '/index.md';
        file_put_contents($file, "---\ntitle: Before\n---\nBody.\n");
        // The sitemap serializes lastmod as a date, not a timestamp. Put the
        // fixture on the previous day so a successful save has a visible delta.
        touch($file, time() - 86400);

        return new Page($directory, $slug);
    }

    private function warmSitemap(): string
    {
        $first = $this->sitemap();
        $this->assertSame($first, $this->sitemap(), 'the fixture must warm a cache hit');
        return $first;
    }

    private function sitemap(): string
    {
        $response = $this->discovery('/sitemap.xml');
        $this->assertNotNull($response);
        return (string) $response->body();
    }

    private function discovery(string $path): ?Response
    {
        return Discovery::route($path, new ContentDomainProvider());
    }

    private function removeTree(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }
}
