<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\DesignPreview;
use gestalt\Locale;
use gestalt\Preview;
use gestalt\Request;
use gestalt\Response;
use gestalt\Router;
use gestalt\tests\TestCase;

// The trait's worktree copy, declared before any class compiles against it —
// the three preview tests require_once it the same way; an autoloaded
// (vendor-side) declaration would collide with this file's require.
require_once __DIR__ . '/../PreviewKeyHygiene.php';

/**
 * DES-09 — the discovery path: robots.txt, sitemap.xml and the per-collection
 * Atom feed as ROUTER endpoints (the recorded posture: runtime routes, not
 * build-time files — the live tree is a flat-file tree with no build step).
 *
 * The invariants under test:
 *  - robots.txt is the door that always answers; the Sitemap: line rides only
 *    while the sitemap toggle is on (a site opts out of sitemap/feed per
 *    install — robots itself is never the opt-out);
 *  - the sitemap lists published entries and pages only — a draft never
 *    reaches a crawler — with lastmod and the hreflang alternates DES-08
 *    decided (Locale::urlFor's prefix rule, absolute hrefs);
 *  - bounded paging: over the page size, sitemap.xml becomes the index and
 *    the pages ride sitemap-1.xml … (QUALITY-74's second bound, aligned);
 *  - one Atom feed per collection: title/link/date/excerpt, HTML-escaped,
 *    published-only (the protected-content posture cross-checked with the
 *    protected-media one — protected entries never leak);
 *  - the preview guard covers the discovery answers: a preview-active
 *    dispatch noindexes them (DES-07's X-Robots-Tag posture).
 */
final class DiscoveryRoutesTest extends TestCase
{
    use \gestalt\tests\SiteConfigHygiene;
    use \gestalt\tests\PreviewKeyHygiene;

    private string $run = '';
    private string $collectionName = '';
    private string $collectionDir = '';
    private string $pageDir = '';

    /** @var array<string,mixed>|null the Locale config before the test set it */
    private ?array $localeConfigBefore = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->protectSiteConfig();
        $this->protectPreviewKey();

        $this->run = substr(md5(uniqid('', true)), 0, 8);
        $this->collectionName = 'zz-disc-' . $this->run;
        $this->collectionDir = CONTENT_COLLECTIONS_DIR . '/' . $this->collectionName;

        mkdir($this->collectionDir, 0777, true);
        file_put_contents($this->collectionDir . '/_config.yml', 'name: ' . $this->collectionName . "\n");

        // The published entry carries an excerpt that MUST come out escaped —
        // the feed's HTML-escape pin plants the attack shape in the content.
        file_put_contents($this->collectionDir . '/pub.md', "---\n"
            . "title: Zz Disc Pub\n"
            . "status: published\n"
            . "date: 2026-12-01\n"
            . "excerpt: '<script>alert(1)</script> pub excerpt'\n"
            . "---\n"
            . "Pub body " . $this->run . "\n");
        file_put_contents($this->collectionDir . '/draft.md', "---\n"
            . "title: Zz Disc Draft\n"
            . "status: draft\n"
            . "---\n"
            . "Draft body " . $this->run . "\n");

        // A page directory the sitemap must list beside the entries.
        $this->pageDir = CONTENT_DIR . '/98.zz-page-' . $this->run;
        mkdir($this->pageDir, 0777, true);
        file_put_contents($this->pageDir . '/index.md', "---\ntitle: Zz Disc Home\n---\n");

        // Two locales — the hreflang alternates need a real pair (the
        // SeoHeadFieldsTest pattern: init, pin, restore).
        $prop = new \ReflectionProperty(Locale::class, 'config');
        $this->localeConfigBefore = $prop->getValue(null);
        Locale::init(['available_locales' => ['en', 'de'], 'default_locale' => 'en']);

        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        DesignPreview::end();

        if ($this->localeConfigBefore !== null) {
            (new \ReflectionProperty(Locale::class, 'config'))->setValue(null, $this->localeConfigBefore);
        }
        $this->removeTree($this->collectionDir);
        $this->removeTree($this->pageDir);
        $this->restoreSiteConfig();
        $this->restorePreviewKey();

        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    // ── robots.txt ──────────────────────────────────────────────────────────

    public function testRobotsTxtIsTheDoorThatAlwaysAnswers(): void
    {
        $response = $this->discovery('/robots.txt');

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('text/plain', $this->contentType($response));
        $body = $response->body();
        $this->assertStringContainsString('User-agent: *', $body);
        $this->assertStringContainsString('Allow: /', $body);
        $this->assertStringContainsString('Disallow: /panel/', $body, 'the panel is no crawl surface');
        $this->assertStringContainsString('Disallow: /api/', $body, 'the API is not for crawlers');
        $this->assertStringContainsString('Sitemap:', $body, 'the sitemap is on by default — the line names it');
        $this->assertStringContainsString('sitemap.xml', $body);
    }

    public function testRobotsTxtDropsTheSitemapLineWhenTheSitemapIsOff(): void
    {
        $this->writeConfig(['seo' => ['sitemap' => false]]);

        $body = $this->discovery('/robots.txt')->body();

        $this->assertStringNotContainsString('Sitemap:', $body, 'an opted-out install names no sitemap');
        $this->assertStringContainsString('Disallow: /panel/', $body, 'the disallows never ride the toggle');
        $this->assertStringContainsString('User-agent: *', $body, 'robots itself is never the opt-out');
    }

    // ── sitemap.xml ─────────────────────────────────────────────────────────

    public function testTheSitemapListsPublishedContentWithAlternates(): void
    {
        $response = $this->discovery('/sitemap.xml');

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('application/xml', $this->contentType($response));
        $body = $response->body();

        $this->assertStringContainsString('<urlset', $body);
        $this->assertStringContainsString($this->collectionName . '/pub', $body, 'the published entry is listed');
        $this->assertStringContainsString('zz-page-' . $this->run, $body, 'the page rides as its slug');
        $this->assertStringNotContainsString('/draft', $body, 'a draft never reaches a crawler');
        $this->assertStringNotContainsString('Zz Disc Draft', $body);
        $this->assertStringContainsString('<lastmod>', $body, 'lastmod rides — content hash/mtime');

        // DES-08's decision re-used: hreflang alternates, absolute, the
        // Locale::urlFor prefix rule (the default locale carries none).
        $this->assertStringContainsString('xhtml:link', $body);
        $this->assertStringContainsString('hreflang="en"', $body);
        $this->assertStringContainsString('hreflang="de"', $body);
        $this->assertStringContainsString('hreflang="x-default"', $body);
        $this->assertStringContainsString('/de/' . $this->collectionName . '/pub', $body, 'the de alternate carries the prefix');
    }

    public function testTheSitemapRidesTheRouterDoor(): void
    {
        // The wiring pin: the dispatch door answers the discovery paths
        // before the frontend — the reflection pins above prove the content,
        // this one proves the router reaches it.
        $response = $this->dispatchGet('/sitemap.xml');

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('<urlset', $response->body());
        $this->assertStringContainsString($this->collectionName . '/pub', $response->body());
    }

    public function testTheSitemapIsBoundedByPaging(): void
    {
        $this->writeConfig(['seo' => ['sitemapPageSize' => 1]]);

        // Over a bound of one, sitemap.xml becomes the index — the page count
        // rides the install's own content (seeded demo included), so the pin
        // walks the index instead of assuming a number.
        $index = $this->discovery('/sitemap.xml');
        $this->assertSame(200, $index->status());
        $this->assertStringContainsString('<sitemapindex', $index->body());

        preg_match_all('#sitemap-(\d+)\.xml#', $index->body(), $mm);
        $pages = array_values(array_unique(array_map('intval', $mm[1])));
        $this->assertNotEmpty($pages, 'the index names its pages');
        $this->assertContains(1, $pages, 'the pages start at 1');

        $listed = '';
        $firstPage = '';
        foreach ($pages as $n) {
            $page = $this->discovery('/sitemap-' . $n . '.xml');
            $this->assertSame(200, $page->status());
            $this->assertStringContainsString('<urlset', $page->body());
            $this->assertStringNotContainsString('<sitemapindex', $page->body());
            if ($n === 1) {
                $firstPage = $page->body();
            }
            $listed .= $page->body();
        }

        // The bound holds: one base URL per page, × the two locales.
        $this->assertSame(2, substr_count($firstPage, '<url>'), 'the page carries the bound — one base URL, both locales');

        $this->assertStringContainsString($this->collectionName . '/pub', $listed);
        $this->assertStringContainsString('zz-page-' . $this->run, $listed);
        $this->assertStringNotContainsString('/draft', $listed);

        // An unknown page number is not a discovery resource — it 404s like
        // any other unknown path.
        $this->assertSame(404, $this->dispatchGet('/sitemap-99.xml')->status());
    }

    public function testTheSitemapOffIsTheNormal404(): void
    {
        $this->writeConfig(['seo' => ['sitemap' => false]]);

        $this->assertSame(404, $this->dispatchGet('/sitemap.xml')->status(), 'an opted-out install serves no sitemap');
    }

    // ── the collection feed ─────────────────────────────────────────────────

    public function testTheFeedIsAtomPublishedOnlyAndEscaped(): void
    {
        $response = $this->discovery('/' . $this->collectionName . '/feed.xml');

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('application/atom+xml', $this->contentType($response));
        $body = $response->body();

        $this->assertStringContainsString('<feed xmlns="http://www.w3.org/2005/Atom"', $body);
        $this->assertStringContainsString('Zz Disc Pub', $body, 'the published entry rides');
        $this->assertStringContainsString($this->collectionName . '/pub', $body, 'its link names the collection and slug');
        $this->assertStringContainsString('2026-12-01', $body, 'the date rides');
        $this->assertStringNotContainsString('Zz Disc Draft', $body, 'protected content never leaks into a feed');
        $this->assertStringNotContainsString('<script>', $body, 'the excerpt escapes — raw markup never rides');
        $this->assertStringContainsString('&lt;script&gt;', $body, 'the escaped shape rides instead');
    }

    public function testTheFeedOfAnUnknownCollectionIs404(): void
    {
        $this->assertSame(404, $this->dispatchGet('/zz-no-such-collection-' . $this->run . '/feed.xml')->status());
    }

    public function testTheFeedTitleReadsTheCollectionNameNotTheSlug(): void
    {
        // DES-15 (issue #538): the reader sees the name the site shows. The
        // audit measured the split (OUT-FS-8): /news/feed.xml titled "News —
        // …" while the collection is named "Journal". The fixture rewrites
        // its display name away from the slug — the shipped state titles by
        // the capitalized slug, so this reddens against it.
        $display = 'Zz Disc Journal ' . $this->run;
        file_put_contents($this->collectionDir . '/_config.yml', 'name: ' . $display . "\n");
        if (function_exists('cache')) {
            // The feed body is cached per slug+locale — the pin must not
            // read a body generated before the rewrite.
            cache()->flush();
        }

        $response = $this->discovery('/' . $this->collectionName . '/feed.xml');
        $this->assertSame(200, $response->status());

        $body = $response->body();
        $this->assertStringContainsString($display, $body, 'the feed title reads the display name');
        $this->assertStringNotContainsString(
            'Zz-disc-' . $this->run,
            $body,
            'the capitalized slug is not the title while a name exists (links carry the raw slug)'
        );
    }

    public function testTheFeedTitleFallsBackToTheSlugWithoutAName(): void
    {
        // The acceptance's other half: the slug carries the title only when
        // the collection declares no name — Collection::name()'s own rule,
        // which the seam now reads instead of re-implementing.
        file_put_contents($this->collectionDir . '/_config.yml', "template: news\n");
        if (function_exists('cache')) {
            cache()->flush();
        }

        $response = $this->discovery('/' . $this->collectionName . '/feed.xml');
        $this->assertSame(200, $response->status());
        $this->assertStringContainsString(
            'Zz-disc-' . $this->run,
            $response->body(),
            'the nameless collection titles by its capitalized slug'
        );
    }

    public function testTheFeedOffIs404(): void
    {
        $this->writeConfig(['seo' => ['feed' => false]]);

        $this->assertSame(404, $this->dispatchGet('/' . $this->collectionName . '/feed.xml')->status(), 'an opted-out install serves no feed');
    }

    // ── the preview guard covers the discovery answers ──────────────────────

    public function testAPreviewActiveDispatchNoindexesTheDiscoveryAnswers(): void
    {
        // The shipped design resolves the preview door (DES-07's resolution
        // test signs tokens the same way) — a preview-active request noindexes
        // whatever the router answers, the discovery answers included.
        $response = $this->dispatchGet('/robots.txt', ['design_preview' => Preview::designToken('default-design')]);

        $this->assertSame(200, $response->status());
        $this->assertTrue(
            $response->hasHeader('X-Robots-Tag'),
            'the preview guard covers the discovery answers — noindex rides'
        );
        $this->assertStringContainsString('noindex', (string) $response->getHeaders()['X-Robots-Tag']);
    }

    // ── the doors ───────────────────────────────────────────────────────────

    private function discovery(string $path): Response
    {
        $provider = \gestalt\ModuleRegistry::instance()->contentProvider();
        $response = \gestalt\Discovery::route($path, $provider);
        $this->assertNotNull($response, $path . ' is a discovery path');

        return $response;
    }

    /**
     * The full dispatch door — the user's view, 404s included. The request
     * singleton and the server globals are the RequestTest pattern: set,
     * dispatch, hand back.
     *
     * @param array<string,string> $get
     */
    private function dispatchGet(string $path, array $get = []): Response
    {
        $_GET = $get;
        $_SERVER['REQUEST_URI'] = $path;
        $_SERVER['PHP_SELF'] = '/index.php';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_HOST'] = 'localhost';

        try {
            $this->resetRequestSingleton();

            return (new Router())->dispatch();
        } finally {
            $_GET = [];
            unset($_SERVER['REQUEST_URI'], $_SERVER['PHP_SELF'], $_SERVER['SCRIPT_NAME'], $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_HOST']);
            DesignPreview::end();
            $this->resetRequestSingleton();
        }
    }

    private function resetRequestSingleton(): void
    {
        (new \ReflectionProperty(Request::class, 'instance'))->setValue(null, null);
    }

    private function contentType(Response $response): string
    {
        return strtolower((string) ($response->getHeaders()['Content-Type'] ?? $response->getHeaders()['content-Type'] ?? ''));
    }

    /** @param array<string,mixed> $extra the config sections beyond users */
    private function writeConfig(array $extra): void
    {
        \gestalt\tests\Support\SiteConfigFixture::write(SITE_CONFIG_FILE, [], $extra);
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($dir);
    }
}