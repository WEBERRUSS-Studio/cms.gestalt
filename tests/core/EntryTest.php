<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Collection;
use gestalt\Entry;
use PHPUnit\Framework\TestCase;

/**
 * Entry-Tests.
 *
 * Testet Entry-Klasse mit temporärem Dateisystem.
 */
class EntryTest extends TestCase
{
    protected string $testDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDir = sys_get_temp_dir() . '/gestalt_entry_test_' . uniqid();
        mkdir($this->testDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->cleanupDirectory($this->testDir);
        // Clear the cache to prevent test interference
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    private function cleanupDirectory(string $dir): void
    {
        if (!is_dir($dir)) return;
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->cleanupDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }

    // ========================
    // Test: Konstruktor und Dateipfad
    // ========================

    public function testEntryCreatesWithCorrectFilename(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals('test-entry.md', $entry->filename());
    }

    public function testEntryReturnsCorrectFilePath(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals($filePath, $entry->getFilePath());
    }

    public function testEntryDetectsExists(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertTrue($entry->exists());
    }

    public function testEntryDetectsNotExists(): void
    {
        $entry = new Entry($this->testDir, 'nonexistent.md');
        $this->assertFalse($entry->exists());
    }

    // ========================
    // Test: Felder lesen und schreiben
    // ========================

    public function testEntryGetsField(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: My Title\nauthor: John\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals('My Title', $entry->get('title'));
        $this->assertEquals('John', $entry->get('author'));
    }

    public function testEntryReturnsNullForMissingField(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: My Title\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertNull($entry->get('nonexistent'));
    }

    public function testEntryReturnsDefaultForMissingField(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: My Title\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals('default', $entry->get('nonexistent', 'default'));
    }

    public function testEntrySetsField(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: My Title\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $entry->set('author', 'Jane');
        $this->assertEquals('Jane', $entry->get('author'));
    }

    public function testEntryHasField(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: My Title\nauthor: John\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertTrue($entry->has('title'));
        $this->assertTrue($entry->has('author'));
        $this->assertFalse($entry->has('nonexistent'));
    }

    // ========================
    // Test: Inhalt speichern
    // ========================

    public function testEntrySavesContentToFile(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Old Title\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $entry->set('title', 'New Title');
        $entry->save(['title' => 'New Title'], true);
        
        $this->assertEquals('New Title', $entry->get('title'));
    }

    public function testEntrySavesNewEntry(): void
    {
        $filePath = $this->testDir . '/new-entry.md';
        
        $entry = new Entry($this->testDir, 'new-entry.md');
        $entry->set('title', 'New Entry');
        $entry->save(['title' => 'New Entry'], true);
        
        $this->assertTrue(file_exists($filePath));
        $this->assertEquals('New Entry', $entry->get('title'));
    }

    // ========================
    // Test: Inhalt löschen
    // ========================

    public function testEntryDeletesFile(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $entry->delete();
        
        $this->assertFalse(file_exists($filePath));
    }

    // ========================
    // Test: Slug und Dateiname
    // ========================

    public function testEntryGetsSlug(): void
    {
        $filePath = $this->testDir . '/my-test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, 'my-test-entry.md');
        $this->assertEquals('my-test-entry', $entry->slug());
    }

    public function testEntryGetsSlugFromFilename(): void
    {
        $filePath = $this->testDir . '/2024-01-15.my-post.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, '2024-01-15.my-post.md');
        // The slug is extracted from the filename, excluding the date prefix
        $this->assertEquals('my-post', $entry->slug());
        // The date is extracted from the filename via the date() method with format
        $this->assertEquals('2024-01-15', $entry->date('Y-m-d'));
    }

    // ========================
    // Test: Datum und Zeit
    // ========================

    public function testEntryGetsCreatedAt(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\ncreated_at: 2024-01-15\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals('2024-01-15', $entry->get('created_at'));
    }

    public function testEntryGetsUpdatedAt(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\nupdated_at: 2024-02-20\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals('2024-02-20', $entry->get('updated_at'));
    }

    // ========================
    // Test: Lokalisierung
    // ========================

    public function testEntryGetsLocale(): void
    {
        $filePath = $this->testDir . '/test-entry.en.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.en.md');
        $this->assertEquals('en', $entry->locale());
    }

    public function testEntrySetsLocale(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $entry->locale('de');
        $this->assertEquals('de', $entry->locale());
    }

    // ========================
    // Test: Sammlung
    // ========================

    public function testEntryGetsCollection(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $collection = new Collection($this->testDir);
        $entry = new Entry($this->testDir, 'test-entry.md', $collection);
        $this->assertSame($collection, $entry->collection());
    }

    // ========================
    // Test: Magic methods
    // ========================

    public function testEntryMagicMethodGetsField(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: My Title\nstatus: published\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals('My Title', $entry->title());
        $this->assertEquals('published', $entry->status());
    }

    public function testEntryMagicMethodReturnsNullForMissingField(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: My Title\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertNull($entry->nonexistent());
    }

    // ========================
    // Test: Status
    // ========================

    public function testEntryIsPublished(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\nstatus: published\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertTrue($entry->isPublished());
    }

    public function testEntryIsNotPublished(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\nstatus: draft\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertFalse($entry->isPublished());
    }

    public function testEntryGetsStatus(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\nstatus: published\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals('published', $entry->status());
    }

    // ========================
    // Test: ID
    // ========================

    public function testEntryGetsId(): void
    {
        $filePath = $this->testDir . '/my-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, 'my-entry.md');
        $this->assertEquals('my-entry', $entry->id());
    }

    // ========================
    // Test: Tags
    // ========================

    public function testEntryGetsTags(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\ntags: php,testing,unit\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $tags = $entry->tags();
        $this->assertIsArray($tags);
        $this->assertContains('php', $tags);
        $this->assertContains('testing', $tags);
    }

    // ========================
    // Test: toArray
    // ========================

    public function testEntryToArray(): void
    {
        $filename = 'entry-array-test-' . uniqid() . '.md';
        $filePath = $this->testDir . '/' . $filename;
        file_put_contents($filePath, "---\ntitle: Test\nauthor: John\nstatus: published\n---\n");
        
        $entry = new Entry($this->testDir, $filename);
        $array = $entry->toArray();
        $this->assertArrayHasKey('title', $array);
        $this->assertArrayHasKey('status', $array);
        // author is in the fields sub-array
        $this->assertArrayHasKey('fields', $array);
        $this->assertArrayHasKey('author', $array['fields']);
    }

    // ========================
    // Test: Content-Parser
    // ========================

    public function testEntryParsesCustomFormat(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test Title\nauthor: John Doe\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals('Test Title', $entry->get('title'));
        $this->assertEquals('John Doe', $entry->get('author'));
    }

    public function testEntryHandlesEmptyFile(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertTrue($entry->exists());
    }

    public function testEntryHandlesMalformedContent(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "This is not a valid gestalt entry format.");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertTrue($entry->exists());
    }

    // ========================
    // Test: Directory
    // ========================

    public function testEntryGetsDirectory(): void
    {
        $filePath = $this->testDir . '/test-entry.md';
        file_put_contents($filePath, "---\ntitle: Test\n---\n");
        
        $entry = new Entry($this->testDir, 'test-entry.md');
        $this->assertEquals($this->testDir, $entry->directory());
    }
}
