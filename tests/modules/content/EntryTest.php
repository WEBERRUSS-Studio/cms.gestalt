<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Entry;
use PHPUnit\Framework\TestCase;

/**
 * Entry-Tests.
 *
 * Testet Entry-Methoden mit temporären Verzeichnissen:
 * slug(), url(), date(), isPublished(), collection().
 */
class EntryTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-entry-test-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->testDir);
        // Cache zwischen Tests leeren – Entry::load() cached nach
        // entry:{slug}:{filename}:{locale} OHNE Verzeichnis, daher
        // teilen sich verschiedene Temp-Verzeichnisse denselben Cache-Key.
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * The prefix Entry::url() applies. BASE_URL is a process-wide constant and
     * tests/core/utils/StrTest.php leaves '/myapp' defined for every test that
     * runs after it, so expectations compute the prefix instead of assuming a
     * clean process (PILLAR-04 slice 1 moved these tests behind StrTest).
     * See .agents/memory/process-wide-constants-and-isolated-process-traps.md.
     */
    private function urlPrefix(): string
    {
        return defined('BASE_URL') ? BASE_URL : '';
    }

    // ========================
    // url() — nginx-Routing
    // ========================

    public function testEntryUrl(): void
    {
        // Create a minimal entry file
        $entryFile = $this->testDir . '/2024-06-15.hello-world.md';
        file_put_contents($entryFile, "---\ntitle: Hello World\n---\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, '2024-06-15.hello-world.md', $collection);

        $this->assertSame($this->urlPrefix() . '/news/hello-world', $entry->url());
    }

    public function testEntryUrlWithDateSlug(): void
    {
        $entryFile = $this->testDir . '/2024-01-01.new-year.md';
        file_put_contents($entryFile, "---\ntitle: New Year\n---\nHappy.");

        $collection = Collection::fromConfig('events', []);
        $entry = new Entry($this->testDir, '2024-01-01.new-year.md', $collection);

        $this->assertSame($this->urlPrefix() . '/events/new-year', $entry->url());
    }

    public function testEntryUrlWithHyphenatedSlug(): void
    {
        $entryFile = $this->testDir . '/my-post.md';
        file_put_contents($entryFile, "---\ntitle: My Post\n---\nBody.");

        $collection = Collection::fromConfig('blog', []);
        $entry = new Entry($this->testDir, 'my-post.md', $collection);

        $this->assertSame($this->urlPrefix() . '/blog/my-post', $entry->url());
    }

    public function testEntryUrlWithUnderscoredSlug(): void
    {
        $entryFile = $this->testDir . '/test_entry.md';
        file_put_contents($entryFile, "---\ntitle: Test\n---\nData.");

        $collection = Collection::fromConfig('docs', []);
        $entry = new Entry($this->testDir, 'test_entry.md', $collection);

        $this->assertSame($this->urlPrefix() . '/docs/test_entry', $entry->url());
    }

    // ========================
    // slug()
    // ========================

    public function testEntrySlug(): void
    {
        $entryFile = $this->testDir . '/2024-06-15.hello-world.md';
        file_put_contents($entryFile, "---\ntitle: Hello\n---\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, '2024-06-15.hello-world.md', $collection);

        $this->assertSame('hello-world', $entry->slug());
    }

    public function testEntrySlugNonDated(): void
    {
        $entryFile = $this->testDir . '/about.md';
        file_put_contents($entryFile, "---\ntitle: About\n---\nInfo.");

        $collection = Collection::fromConfig('pages', []);
        $entry = new Entry($this->testDir, 'about.md', $collection);

        $this->assertSame('about', $entry->slug());
    }

    // ========================
    // date()
    // ========================

    public function testEntryDateFromFilename(): void
    {
        $entryFile = $this->testDir . '/2024-06-15.hello-world.md';
        file_put_contents($entryFile, "---\ntitle: Hello\n---\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, '2024-06-15.hello-world.md', $collection);

        $this->assertSame('2024-06-15', $entry->date('Y-m-d'));
    }

    // ========================
    // isPublished() / status()
    // ========================

    public function testEntryPublishedByDefault(): void
    {
        $entryFile = $this->testDir . '/published.md';
        file_put_contents($entryFile, "---\ntitle: Published\n---\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, 'published.md', $collection);

        $this->assertTrue($entry->isPublished());
        $this->assertSame('published', $entry->status());
    }

    public function testEntryDraft(): void
    {
        // Entry nutzt ===-Delimiter (nicht YAML-Frontmatter)
        $entryFile = $this->testDir . '/draft.md';
        file_put_contents($entryFile, "=== title\nDraft\n=== status\ndraft\n=== content\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, 'draft.md', $collection);

        $this->assertFalse($entry->isPublished());
        $this->assertSame('draft', $entry->status());
    }

    // ========================
    // collection()
    // ========================

    public function testEntryCollection(): void
    {
        $entryFile = $this->testDir . '/test.md';
        file_put_contents($entryFile, "---\ntitle: Test\n---\nData.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, 'test.md', $collection);

        $this->assertSame('news', $entry->collection()->slug());
    }

    // ========================
    // get() / has()
    // ========================

    public function testEntryGetField(): void
    {
        // Entry nutzt ===-Delimiter (nicht YAML-Frontmatter)
        $entryFile = $this->testDir . '/test.md';
        file_put_contents($entryFile, "=== title\nHello\n=== excerpt\nA brief intro\n=== content\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, 'test.md', $collection);

        $this->assertSame('Hello', $entry->get('title'));
        $this->assertSame('A brief intro', $entry->get('excerpt'));
    }

    public function testEntryHasField(): void
    {
        $entryFile = $this->testDir . '/test.md';
        file_put_contents($entryFile, "=== title\nHello\n=== content\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, 'test.md', $collection);

        $this->assertTrue($entry->has('title'));
        $this->assertFalse($entry->has('nonexistent'));
    }

    public function testEntryGetDefault(): void
    {
        $entryFile = $this->testDir . '/test.md';
        file_put_contents($entryFile, "=== title\nHello\n=== content\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, 'test.md', $collection);

        $this->assertSame('fallback', $entry->get('missing', 'fallback'));
    }

    // ========================
    // id() / filename()
    // ========================

    public function testEntryId(): void
    {
        $entryFile = $this->testDir . '/2024-06-15.hello-world.md';
        file_put_contents($entryFile, "---\ntitle: Hello\n---\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, '2024-06-15.hello-world.md', $collection);

        $this->assertSame('2024-06-15.hello-world', $entry->id());
    }

    public function testEntryFilename(): void
    {
        $entryFile = $this->testDir . '/2024-06-15.hello-world.md';
        file_put_contents($entryFile, "---\ntitle: Hello\n---\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, '2024-06-15.hello-world.md', $collection);

        $this->assertSame('2024-06-15.hello-world.md', $entry->filename());
    }

    // ========================
    // saveAs() — rename ohne Datenverlust
    // ========================

    public function testSaveAsRenamesFile(): void
    {
        $entryFile = $this->testDir . '/old-slug.md';
        file_put_contents($entryFile, "---\ntitle: Hello\n---\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, 'old-slug.md', $collection);

        $result = $entry->saveAs('new-slug.md');

        $this->assertTrue($result);
        $this->assertFileDoesNotExist($entryFile, 'Old file must be removed after successful rename');
        $this->assertFileExists($this->testDir . '/new-slug.md');
    }

    public function testSaveAsPreservesOldFileWhenSaveFails(): void
    {
        $entryFile = $this->testDir . '/my-entry.md';
        file_put_contents($entryFile, "---\ntitle: Hello\n---\nContent.");

        $collection = Collection::fromConfig('news', []);
        $entry = new Entry($this->testDir, 'my-entry.md', $collection);
        $this->assertTrue($entry->exists());

        // Create a directory with the exact target filename: the atomic rename
        // into it cannot succeed, so save() must fail — and the old file must
        // survive. (Before the fix, the old file was unlinked BEFORE save.)
        mkdir($this->testDir . '/blocked-target.md');

        $result = $entry->saveAs('blocked-target.md');

        $this->assertFalse($result, 'saveAs must fail when the target path cannot be written');
        $this->assertFileExists($entryFile, 'Old entry file must survive a failed saveAs');
    }
}
