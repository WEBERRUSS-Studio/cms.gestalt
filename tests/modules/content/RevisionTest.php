<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Entry;
use gestalt\Revision;
use gestalt\tests\TestCase;

/**
 * Revision-Tests.
 *
 * Testet Slug-Auflösung und das Aufzeichnen/Lesen von Revisionen
 * über eine temporäre Wegwerf-Collection.
 */
class RevisionTest extends TestCase
{
    private string $collectionName = '';
    private string $collectionDir = '';
    private string $revisionDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->collectionName = 'revision-test-' . uniqid();
        $this->collectionDir = CONTENT_COLLECTIONS_DIR . '/' . $this->collectionName;
        $this->revisionDir = CONTENT_REVISIONS_DIR . '/' . $this->collectionName;

        mkdir($this->collectionDir, 0777, true);
        file_put_contents(
            $this->collectionDir . '/_config.yml',
            "name: {$this->collectionName}\n"
            . "title: Revision Test\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
            . "    content:\n"
            . "      type: markdown\n"
        );
    }

    protected function tearDown(): void
    {
        foreach ([$this->collectionDir, $this->revisionDir] as $dir) {
            if (is_dir($dir)) {
                $this->removeDir($dir);
            }
        }
        parent::tearDown();
    }

    private function removeDir(string $dir): void
    {
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    private function createEntry(string $filename, array $fields): Entry
    {
        $collection = Collection::findByName($this->collectionName);
        $entry = new Entry($collection->directory(), $filename, $collection);
        $entry->save($fields, true);
        return $entry;
    }

    // ========================
    // resolveEntrySlug()
    // ========================

    public function testResolveEntrySlugAcceptsPlainSlug(): void
    {
        $this->createEntry('hello-world.md', ['title' => 'Hello']);
        $collection = Collection::findByName($this->collectionName);

        $this->assertSame('hello-world', Revision::resolveEntrySlug($collection, 'hello-world'));
    }

    public function testResolveEntrySlugResolvesDatePrefixedId(): void
    {
        $this->createEntry('2024-02-20.customer-success.md', ['title' => 'Case Study']);
        $collection = Collection::findByName($this->collectionName);

        // Panel sends the full filename-based id; revisions are keyed by slug
        $this->assertSame(
            'customer-success',
            Revision::resolveEntrySlug($collection, '2024-02-20.customer-success')
        );
    }

    public function testResolveEntrySlugFallsBackForUnknownId(): void
    {
        $collection = Collection::findByName($this->collectionName);

        $this->assertSame(
            'does-not-exist',
            Revision::resolveEntrySlug($collection, 'does-not-exist')
        );
    }

    // ========================
    // save() / getHistory() round-trip
    // ========================

    public function testUpdateRecordsRevisionOfPreviousState(): void
    {
        $this->createEntry('roundtrip.md', ['title' => 'Version 1', 'content' => 'First']);

        $collection = Collection::findByName($this->collectionName);
        $entry = $collection->entries()->findBySlug('roundtrip');
        $entry->save(['title' => 'Version 2', 'content' => 'Second'], true);

        $revisions = Revision::getHistory($collection, 'roundtrip');
        $this->assertCount(1, $revisions);
        $this->assertSame(1, $revisions[0]->version());
        $this->assertSame('Version 1', $revisions[0]->fields()['title'] ?? null);
    }

    public function testRevisionsDisabledViaConfigRecordsNothing(): void
    {
        file_put_contents(
            $this->collectionDir . '/_config.yml',
            "name: {$this->collectionName}\n"
            . "revisions: false\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
        );

        $this->createEntry('no-revs.md', ['title' => 'Version 1']);

        $collection = Collection::findByName($this->collectionName);
        $entry = $collection->entries()->findBySlug('no-revs');
        $entry->save(['title' => 'Version 2'], true);

        $this->assertCount(0, Revision::getHistory($collection, 'no-revs'));
    }
}
