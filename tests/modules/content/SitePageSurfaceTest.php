<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Page;
use gestalt\Site;
use PHPUnit\Framework\TestCase;

/**
 * The Site members that absorb the api/ endpoint calls (ARCH-11
 * instalment 24): the page factory (create.php's last bare page
 * constructor) and the slug-keyed page revision reads (what
 * api/revisions/ drives). The revision reads ride Site, not Page,
 * on purpose: they answer from the revision store whether or not
 * the page directory still exists — the statics they replace were
 * slug-keyed for exactly that reason, and the rewire moves no
 * behaviour.
 *
 * Fixtures live in the scratch CONTENT tree (tests/bootstrap.php)
 * and go away in tearDown — a leftover pages/<slug> revision
 * directory is visible to every later scan.
 */
class SitePageSurfaceTest extends TestCase
{
    private const SLUG = 'arch11page-read';

    private ?string $tempBase = null;

    protected function setUp(): void
    {
        parent::setUp();
        $revisionDir = CONTENT_REVISIONS_DIR . '/pages/' . self::SLUG;
        mkdir($revisionDir, 0777, true);
        file_put_contents($revisionDir . '/v00001.json', json_encode([
            'collectionName' => 'pages',
            'entrySlug'      => self::SLUG,
            'version'        => 1,
            'fields'         => ['title' => 'First'],
            'changedBy'      => 'admin',
            'changeSummary'  => 'first save',
            'createdAt'      => 1700000001,
        ]));
        file_put_contents($revisionDir . '/v00002.json', json_encode([
            'collectionName' => 'pages',
            'entrySlug'      => self::SLUG,
            'version'        => 2,
            'fields'         => ['title' => 'Second'],
            'changedBy'      => 'editor',
            'changeSummary'  => 'second save',
            'createdAt'      => 1700000002,
        ]));

        $this->tempBase = sys_get_temp_dir() . '/gestalt-site-page-surface-test-' . uniqid();
        mkdir($this->tempBase . '/01.probe', 0777, true);
        file_put_contents($this->tempBase . '/01.probe/index.md', "---\ntitle: Probe\n---\n\nBody.\n");
    }

    protected function tearDown(): void
    {
        $revisionDir = CONTENT_REVISIONS_DIR . '/pages/' . self::SLUG;
        foreach (glob($revisionDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($revisionDir);

        if (is_dir($this->tempBase)) {
            foreach (glob($this->tempBase . '/*/*') ?: [] as $file) {
                unlink($file);
            }
            @rmdir($this->tempBase . '/01.probe');
            @rmdir($this->tempBase);
        }
        parent::tearDown();
    }

    public function testNewPageBuildsThePageForADirectory(): void
    {
        $site = new Site();
        $page = $site->newPage($this->tempBase . '/01.probe', 'probe');

        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame('probe', $page->slug());
        $this->assertSame($this->tempBase . '/01.probe', $page->directory());
    }

    public function testPageRevisionHistoryReadsNewestFirst(): void
    {
        $site = new Site();
        $revisions = $site->pageRevisionHistory(self::SLUG);

        $this->assertCount(2, $revisions);
        $this->assertSame(2, $revisions[0]->version());
        $this->assertSame(1, $revisions[1]->version());
        $this->assertSame('second save', $revisions[0]->changeSummary());
    }

    public function testPageRevisionAnswersTheVersionOrNull(): void
    {
        $site = new Site();
        $this->assertSame(1, $site->pageRevision(self::SLUG, 1)?->version());
        $this->assertNull($site->pageRevision(self::SLUG, 9));
    }

    public function testRevisionReadsNeverCrossToAnotherSlug(): void
    {
        $site = new Site();
        $this->assertSame([], $site->pageRevisionHistory('no-such-page-arch11'));
        $this->assertNull($site->pageRevision('no-such-page-arch11', 1));
    }
}
