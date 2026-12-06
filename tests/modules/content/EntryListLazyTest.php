<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\EntryList;
use PHPUnit\Framework\TestCase;

/**
 * EntryList Lazy-Loading-Tests.
 *
 * Testet das Lazy-Loading für große Sammlungen.
 */
class EntryListLazyTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-lazy-test-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        // Clean up test directory
        $this->removeDirectory($this->testDir);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }

    // ========================
    // Lazy EntryList Creation
    // ========================

    public function testLazyEntryListCreation(): void
    {
        $paths = [
            ['path' => $this->testDir . '/entry1.md', 'collection' => null],
            ['path' => $this->testDir . '/entry2.md', 'collection' => null],
        ];

        $list = EntryList::lazy($paths);

        $this->assertTrue($list->isLazy());
        $this->assertSame(2, $list->count());
        $this->assertTrue($list->isEmpty());
    }

    public function testEmptyLazyEntryList(): void
    {
        $list = EntryList::lazy([]);

        $this->assertTrue($list->isLazy());
        $this->assertSame(0, $list->count());
        $this->assertTrue($list->isEmpty());
    }

    // ========================
    // Lazy Entry Loading
    // ========================

    public function testLoadEntryFromPath(): void
    {
        // Create a minimal entry file
        $entryFile = $this->testDir . '/test-entry.md';
        file_put_contents($entryFile, "---\ntitle: Test Entry\n---\nContent here.");

        $paths = [
            ['path' => $entryFile, 'collection' => null],
        ];

        $list = EntryList::lazy($paths);

        // Load the entry
        $entry = $list->loadEntry(0);

        $this->assertNotNull($entry);
        // Verify entry has an ID (proves it was created successfully)
        $this->assertNotEmpty($entry->id());
    }

    public function testLoadEntryReturnsNullForMissingFile(): void
    {
        $paths = [
            ['path' => $this->testDir . '/nonexistent.md', 'collection' => null],
        ];

        $list = EntryList::lazy($paths);

        $entry = $list->loadEntry(0);

        $this->assertNull($entry);
    }

    public function testLoadEntryReturnsNullForInvalidIndex(): void
    {
        $paths = [
            ['path' => $this->testDir . '/entry1.md', 'collection' => null],
        ];

        $list = EntryList::lazy($paths);

        $entry = $list->loadEntry(999);

        $this->assertNull($entry);
    }

    // ========================
    // Force Load
    // ========================

    public function testForceLoadAllEntries(): void
    {
        // Create entry files
        file_put_contents($this->testDir . '/entry1.md', "---\ntitle: Entry 1\n---\nContent 1.");
        file_put_contents($this->testDir . '/entry2.md', "---\ntitle: Entry 2\n---\nContent 2.");

        $paths = [
            ['path' => $this->testDir . '/entry1.md', 'collection' => null],
            ['path' => $this->testDir . '/entry2.md', 'collection' => null],
        ];

        $list = EntryList::lazy($paths);

        // Force load all entries
        $list->forceLoad();

        $this->assertSame(2, count($list->toArray()));
    }

    // ========================
    // Iterator Triggers Lazy Load
    // ========================

    public function testIteratorTriggersLazyLoad(): void
    {
        // Create entry files
        file_put_contents($this->testDir . '/entry1.md', "---\ntitle: Entry 1\n---\nContent 1.");
        file_put_contents($this->testDir . '/entry2.md', "---\ntitle: Entry 2\n---\nContent 2.");

        $paths = [
            ['path' => $this->testDir . '/entry1.md', 'collection' => null],
            ['path' => $this->testDir . '/entry2.md', 'collection' => null],
        ];

        $list = EntryList::lazy($paths);

        // Iterate to trigger lazy load
        $count = 0;
        foreach ($list as $entry) {
            $count++;
        }

        $this->assertSame(2, $count);
        $this->assertSame(2, $list->count());
    }

    // ========================
    // Non-Lazy EntryList Unchanged
    // ========================

    public function testNonLazyEntryListUnchanged(): void
    {
        $entries = [
            $this->createMock(\gestalt\Entry::class),
            $this->createMock(\gestalt\Entry::class),
        ];

        $list = new EntryList($entries);

        $this->assertFalse($list->isLazy());
        $this->assertSame(2, $list->count());
    }

    // ========================
    // Edge Cases
    // ========================

    public function testLazyListWithInvalidEntries(): void
    {
        // Create one valid and one invalid entry file
        file_put_contents($this->testDir . '/valid.md', "---\ntitle: Valid\n---\nContent.");
        // Invalid file (no frontmatter)
        file_put_contents($this->testDir . '/invalid.md', "Just plain text.");

        $paths = [
            ['path' => $this->testDir . '/valid.md', 'collection' => null],
            ['path' => $this->testDir . '/invalid.md', 'collection' => null],
        ];

        $list = EntryList::lazy($paths);

        // Load valid entry
        $validEntry = $list->loadEntry(0);
        $this->assertNotNull($validEntry);

        // Invalid entry file still creates an Entry object, but with empty title
        $invalidEntry = $list->loadEntry(1);
        $this->assertNotNull($invalidEntry);
        $this->assertEmpty($invalidEntry->get('title'));
    }

    public function testLazyListCountWithoutParsing(): void
    {
        $paths = [
            ['path' => $this->testDir . '/entry1.md', 'collection' => null],
            ['path' => $this->testDir . '/entry2.md', 'collection' => null],
            ['path' => $this->testDir . '/entry3.md', 'collection' => null],
        ];

        $list = EntryList::lazy($paths);

        // Count should work without parsing entries
        $this->assertSame(3, $list->count());
        $this->assertTrue($list->isEmpty()); // No entries parsed yet
    }
}
