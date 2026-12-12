<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Page;
use PHPUnit\Framework\TestCase;

/**
 * Characterization of the page-discovery seam (GODFILE-03 — the net first).
 *
 * What the seam does today, through the public surface Page carries:
 * content-file detection (index.md and index.{locale}.md), the CONTENT_DIR
 * listing with its one-hour cache key, and the numbered-prefix slug
 * resolution. Every test here is green before AND after the move — Page
 * keeps per-call delegators, so the assertions never re-point.
 */
class PageDiscoveryTest extends TestCase
{
    private ?string $tempBase = null;
    private ?string $scratchDir = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (function_exists('cache')) {
            cache()->flush();
        }
        $this->tempBase = sys_get_temp_dir() . '/gestalt-page-discovery-' . uniqid();
        mkdir($this->tempBase . '/with-index', 0777, true);
        mkdir($this->tempBase . '/locale-only', 0777, true);
        mkdir($this->tempBase . '/no-index', 0777, true);
        file_put_contents($this->tempBase . '/with-index/index.md', "---\ntitle: A\n---\nBody.");
        file_put_contents($this->tempBase . '/locale-only/index.de.md', "---\ntitle: B\n---\nBody.");
        file_put_contents($this->tempBase . '/no-index/other.md', "---\ntitle: C\n---\nBody.");
    }

    protected function tearDown(): void
    {
        if ($this->scratchDir !== null) {
            @rmdir($this->scratchDir);
            $this->scratchDir = null;
        }
        $this->removeDirectory($this->tempBase);
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    public function testHasContentFileDetectsTheDefaultAndLocaleIndexes(): void
    {
        $this->assertTrue(Page::hasContentFile($this->tempBase . '/with-index'));
        $this->assertTrue(Page::hasContentFile($this->tempBase . '/locale-only'));
        $this->assertFalse(Page::hasContentFile($this->tempBase . '/no-index'));
    }

    public function testExtractSlugStripsTheNumberedPrefix(): void
    {
        $page = new Page($this->tempBase . '/with-index', 'with-index');

        $this->assertSame('home', $this->slugOf($page, '01.home'));
        $this->assertSame('about-us', $this->slugOf($page, '02.about-us'));
        // No prefix: the directory name is the slug.
        $this->assertSame('plain', $this->slugOf($page, 'plain'));
    }

    public function testContentDirectoriesListsAbsolutePathsAndCaches(): void
    {
        $this->scratchDir = CONTENT_DIR . '/q52char-pages';
        mkdir($this->scratchDir, 0777, true);

        $first = Page::contentDirectories();

        $this->assertContains($this->scratchDir, $first);
        foreach ($first as $dir) {
            $this->assertStringStartsWith('/', $dir);
        }

        // The second call answers from the one-hour cache key — the same
        // list, and a directory created between the calls does not appear
        // until the cache is flushed (the TTL is the contract).
        mkdir(CONTENT_DIR . '/q52char-late', 0777, true);
        $second = Page::contentDirectories();
        $this->assertSame($first, $second);
        @rmdir(CONTENT_DIR . '/q52char-late');

        cache()->flush();
        $third = Page::contentDirectories();
        $this->assertContains($this->scratchDir, $third);
    }

    private function slugOf(Page $page, string $dirname): string
    {
        // extractSlug is protected — the seam's slug resolution is measured
        // through a subclass, the shape any caller within the layer uses.
        $exposed = new class($page->directory(), $page->slug()) extends Page {
            public function slugOf(string $dirname): string
            {
                return $this->extractSlug($dirname);
            }
        };

        return $exposed->slugOf($dirname);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $entry) {
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
