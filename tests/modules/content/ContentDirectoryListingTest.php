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
            @rmdir($dir);
        }
        Cache::instance()->forget('content_directories');
        parent::tearDown();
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
