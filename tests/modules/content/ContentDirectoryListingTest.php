<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Cache;
use gestalt\ContentDomainProvider;
use gestalt\Page;
use gestalt\tests\TestCase;

/**
 * The content store's directory listing lives in the module now (ARCH-02).
 *
 * Core used to `scandir(CONTENT_DIR)` itself in `routeFrontend` and cache the
 * result under its own key. Decision 0031 § 2 says a data-model shape is
 * domain knowledge, so the scan, the order, and the cache key moved here and
 * `CoreBoundaryTest` rule 2c now refuses Core naming the key. What must NOT
 * change is the public behaviour the router depends on (the row's subtask 3):
 * same order (scandir's, which is why "NN.slug" prefixes exist), same
 * skip-dot-directories rule, same absolute paths, same one-hour cache with a
 * rebuild when the stored shape is wrong — including entries written by the
 * PRE-MOVE code, which hold bare names and must not spend their TTL 404-ing.
 */
final class ContentDirectoryListingTest extends TestCase
{
    private string $scratchDir = '';
    private array $createdDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->scratchDir = CONTENT_DIR;
        Cache::instance()->forget('content_directories');
    }

    protected function tearDown(): void
    {
        foreach ($this->createdDirs as $dir) {
            if (is_dir($dir)) {
                foreach (scandir($dir) as $f) {
                    if ($f !== '.' && $f !== '..') {
                        @unlink($dir . '/' . $f);
                    }
                }
                @rmdir($dir);
            }
        }
        Cache::instance()->forget('content_directories');
        parent::tearDown();
    }

    public function testAPageWrittenForTheFirstTimeEntersTheRoutersDirectoryMap(): void
    {
        // QUALITY-73 (assessment N8), red first: the router resolves pages
        // through this map — one hour of cache. An editor creates a page in
        // the panel and the public site answers 404 until someone runs
        // clear:cache. Neither create nor delete touched the key.
        $slug = 'q73-first-' . substr(md5((string) mt_rand()), 0, 6);
        $dir = $this->scratchDir . '/95.' . $slug;
        $this->createdDirs[] = $dir;

        Page::contentDirectories(); // the live site's map, cached BEFORE the page exists

        mkdir($dir, 0755, true);
        $page = (new \gestalt\Site())->newPage($dir, $slug);
        $saved = $page->save(['title' => 'Q73', 'content' => 'First save.']);
        $this->assertIsNotArray($saved, 'fixture save hit the conflict door: ' . json_encode($saved));
        $this->assertTrue((bool) $saved);

        $names = array_map('basename', Page::contentDirectories());
        $this->assertContains(
            '95.' . $slug,
            $names,
            'the first write of a page must enter the directory map the router resolves through'
        );

        @unlink($dir . '/index.md');
    }

    public function testADeletedPageLeavesTheRoutersDirectoryMap(): void
    {
        // The other face: the map keeps a deleted page's directory for its
        // TTL — the router carries a ghost path (404 by content absence,
        // but the inventory, export and verifier read the same map).
        $slug = 'q73-gone-' . substr(md5((string) mt_rand()), 0, 6);
        $dir = $this->scratchDir . '/94.' . $slug;
        mkdir($dir, 0755, true);
        file_put_contents($dir . '/index.md', "---\ntitle: Ghost\n---\n\nBody.\n");

        Page::contentDirectories(); // cached WHILE the page exists

        $page = (new \gestalt\Site())->newPage($dir, $slug);
        $this->assertTrue($page->delete());

        $names = array_map('basename', Page::contentDirectories());
        $this->assertNotContains('94.' . $slug, $names, 'the delete must leave the map, not age out for an hour');
    }

    public function testTheRemovedPagesContentCacheEntryIsReallyForgotten(): void
    {
        // The rot found in the same grep (N8): PageFileRemover forgot
        // 'page:content:<slug>' — a key form the page cache NEVER writes.
        // The real form is 'page_content:<md5(directory)>:<locale>'
        // (Page::loadContent). Pin the real one: after the delete, the
        // entry is gone; the dead forget line provided only false comfort.
        $slug = 'q73-key-' . substr(md5((string) mt_rand()), 0, 6);
        $dir = $this->scratchDir . '/93.' . $slug;
        mkdir($dir, 0755, true);
        file_put_contents($dir . '/index.md', "---\ntitle: Cached\n---\n\nBody.\n");

        $page = (new \gestalt\Site())->newPage($dir, $slug);
        $key = 'page_content:' . md5($dir) . ':' . config('locale.default_locale', 'en');
        cache()->set($key, ['data' => ['title' => 'ghost'], 'v' => 'whatever'], 3600);
        $this->assertNotNull(cache()->get($key), 'the fixture entry must exist before the delete');

        $this->assertTrue($page->delete());
        $this->assertNull(cache()->get($key), "the removed page's content entry ({$key}) survives the delete");
    }

    public function testTheListingIsAbsoluteOrderedAndSkipsDotDirectories(): void
    {
        $this->createdDirs[] = $this->scratchDir . '/97.arch-02-probe-b';
        $this->createdDirs[] = $this->scratchDir . '/96.arch-02-probe-a';
        $this->createdDirs[] = $this->scratchDir . '/.arch-02-hidden';
        mkdir($this->scratchDir . '/97.arch-02-probe-b', 0777, true);
        mkdir($this->scratchDir . '/96.arch-02-probe-a', 0777, true);
        mkdir($this->scratchDir . '/.arch-02-hidden', 0777, true);

        $listing = Page::contentDirectories();

        $names = array_map('basename', $listing);
        $this->assertContains('96.arch-02-probe-a', $names);
        $this->assertContains('97.arch-02-probe-b', $names);
        $this->assertNotContains('.arch-02-hidden', $names, 'dot directories are skipped');
        foreach ($listing as $path) {
            $this->assertSame('/', $path[0], 'entries are absolute paths — the router must not rebuild them');
        }
        $this->assertLessThan(
            array_search('97.arch-02-probe-b', $names, true),
            array_search('96.arch-02-probe-a', $names, true),
            'the NN prefix keeps the listing in NN.slug order, as Core relied on'
        );
    }

    public function testTheCacheIsTheModulesOwnAndSurvivesTheShapeChange(): void
    {
        // Valid new-shape entry: returned as-is (this is the 1 h cache, one hour is
        // not asserted — that the KEY works for this module is).
        Cache::instance()->set('content_directories', ['/definitely/not/re-read'], 3600);
        $this->assertSame(['/definitely/not/re-read'], Page::contentDirectories());

        // Pre-move entries hold bare NAMES (the old Core scan stored names).
        // Rebuild, do not 404 for an hour.
        Cache::instance()->set('content_directories', ['01.home'], 3600);
        $rebuilt = Page::contentDirectories();
        $this->assertNotContains('01.home', $rebuilt, 'legacy name entries must rebuild, not reach the router');
        foreach ($rebuilt as $path) {
            $this->assertSame('/', $path[0]);
        }

        // The provider answers with the module's listing — the contract Core calls.
        $this->assertSame($rebuilt, (new ContentDomainProvider())->pageDirectories());
    }
}
