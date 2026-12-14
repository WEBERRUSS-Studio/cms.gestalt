<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Content;
use gestalt\utils\ContentReader;
use gestalt\Entry;
use gestalt\Page;
use PHPUnit\Framework\TestCase;

/**
 * FORMAT-02 acceptance criterion 5 — the save-path audit.
 *
 * Every write entry point emits frontmatter from FORMAT-02 on. The write
 * grammar lives once (`renderBlockFields()` → `FrontmatterWriter`, the
 * QUALITY-25 unification), so the audit's claim is that every door funnels
 * through it and that what lands on disk is the fence shape. The eight doors,
 * enumerated:
 *
 * 1. `Entry::save`               — exercised below.
 * 2. `Entry::saveAs`             — exercised (delegates to save).
 * 3. Entry duplication           — `api/entries/duplicate.php` calls
 *    `Collection::create()` → `Entry::save`; exercised via create(), seam pinned.
 * 4. Locale copies               — `Entry::cloneToLocale()` → save(); exercised.
 * 5. `Content::save`             — exercised.
 * 6. `Page::save`                — exercised (delegates to content()->save()).
 * 7. Importers                   — Txt/Wxr importers write through
 *    `Collection::create()` → `Entry::save`; the create() door carries them.
 * 8. Revision restore            — `api/revisions/restore.php` writes via
 *    `$entry->save($revisionFields)` ("Entry::update() does not exist —
 *    save() is the real one", the endpoint's own comment); seam pinned.
 */
final class FrontmatterSaveAuditTest extends TestCase
{
    private string $testDir;

    /**
     * The one collection this class creates in the suite's scratch content
     * (the create()-door test) — QUALITY-70 root 1, third face: left behind,
     * its routes answer the next class's inventory and the export's render
     * child 404s on the created route of a left-behind `fm-audit-…`
     * collection (measured on the reversed run).
     */
    private string $createdCollection = '';
    private static string $seenCollection = '';

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-fm-audit-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->testDir);

        if ($this->createdCollection !== '') {
            self::$seenCollection = $this->createdCollection;
            $dir = CONTENT_DIR . '/collections/' . $this->createdCollection;
            if (is_dir($dir)) {
                $this->removeDirectory($dir);
            }
            \gestalt\Collection::clearCache($this->createdCollection);
            cache()->forget('collections:list');
            $this->createdCollection = '';
        }
    }

    private function removeDirectory(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $file) {
            is_dir($file) ? $this->removeDirectory($file) : @unlink($file);
        }
        @rmdir($dir);
    }

    /**
     * The audit's assertion, at every door: the file on disk is a frontmatter
     * file, it reads through the unified reader, and the map round-trips.
     */
    private function assertFrontmatterOnDisk(string $path): void
    {
        $this->assertFileExists($path);
        $raw = (string) file_get_contents($path);

        $this->assertStringStartsWith("---\n", $raw, "{$path} must be a frontmatter file from FORMAT-02 on");
        $this->assertStringNotContainsString("\n=== ", $raw, 'no === block may survive a save');

        $fields = ContentReader::read($raw);
        $this->assertArrayHasKey('title', $fields, 'the title field must survive the write/read');
        $this->assertSame($fields, ContentReader::read(renderBlockFields($fields)), 'the saved map must be round-trip stable');
    }

    public function testEntrySaveWritesFrontmatter(): void
    {
        $entry = new Entry($this->testDir, '2026-01-01.hello.md');
        $this->assertTrue($entry->save(['title' => 'Hello', 'content' => 'Body.']));

        $this->assertFrontmatterOnDisk($this->testDir . '/2026-01-01.hello.md');
    }

    public function testEntrySaveAsWritesFrontmatter(): void
    {
        $entry = new Entry($this->testDir, '2026-01-01.hello.md');
        $entry->save(['title' => 'Hello']);

        $result = $entry->saveAs('2026-01-02.renamed.md', ['title' => 'Renamed']);
        $this->assertNotFalse($result);

        $this->assertFrontmatterOnDisk($this->testDir . '/2026-01-02.renamed.md');
    }

    public function testLocaleCopyWritesFrontmatter(): void
    {
        $entry = new Entry($this->testDir, 'news-item.md');
        $entry->save(['title' => 'Base']);
        $entry->cloneToLocale('de');

        $this->assertFrontmatterOnDisk($this->testDir . '/news-item.de.md');
    }

    public function testCollectionCreateWritesFrontmatter(): void
    {
        // The door entry duplication and the importers ride on (doors 3 + 7).
        $this->createdCollection = 'fm-audit-' . uniqid();
        $collection = Collection::fromConfig($this->createdCollection, []);
        $collection->createDirectory();
        $entry = $collection->create(['title' => 'Created']);

        $this->assertFrontmatterOnDisk($entry->getFilePath());
    }

    public function testContentSaveWritesFrontmatter(): void
    {
        $content = new Content($this->testDir);
        $content->set('title', 'A page');
        $content->set('content', 'Body.');
        $this->assertTrue($content->save());

        $this->assertFrontmatterOnDisk($this->testDir . '/index.md');
    }

    public function testPageSaveWritesFrontmatter(): void
    {
        $pageDir = $this->testDir . '/01.home';
        mkdir($pageDir, 0777, true);
        file_put_contents($pageDir . '/index.md', "---\ntitle: Home\n---\nOld body.\n");

        $page = new Page($pageDir, 'home');
        $this->assertTrue($page->save(['title' => 'Home 2']));

        $this->assertFrontmatterOnDisk($pageDir . '/index.md');
    }

    public function testTheApiDoorsWriteThroughThePinnedSeams(): void
    {
        // Doors 3 and 8 are API endpoints: their write path is the create()/
        // save() doors above. The pin is that the endpoint source still calls
        // them — a reroute to a bespoke writer would fail this.
        $duplicate = (string) file_get_contents(BASE_PATH . '/api/entries/duplicate.php');
        $this->assertStringContainsString(
            '$collection->create(',
            $duplicate,
            'api/entries/duplicate.php must write through Collection::create()'
        );

        $restore = (string) file_get_contents(BASE_PATH . '/api/revisions/restore.php');
        $this->assertStringContainsString(
            '$entry->save(',
            $restore,
            'api/revisions/restore.php must write through Entry::save()'
        );
    }

    /**
     * Standing pin (QUALITY-70 root 1, third face): the create()-door's
     * scratch collection is gone when the class is done — declared last, so
     * it runs after the door test and its tearDown.
     */
    public function testCreatedCollectionLeavesNoTraceInScratchContent(): void
    {
        $this->assertNotSame('', self::$seenCollection, 'the door test must have created a collection');
        $this->assertDirectoryDoesNotExist(
            CONTENT_DIR . '/collections/' . self::$seenCollection,
            'the create()-door collection is still in the scratch content — the next class sees it'
        );
        $this->assertNull(
            Collection::findByName(self::$seenCollection),
            'the create()-door collection still resolves through the shipped model'
        );
    }
}
