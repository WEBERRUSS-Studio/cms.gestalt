<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\EntryList;
use PHPUnit\Framework\TestCase;

/**
 * The trash reads the api/trash/ endpoints need — the aggregate list
 * (Collection::allTrashed()) and the per-collection slug lookup
 * (Collection::findTrashed()) — pinned before they absorb the endpoints'
 * own TrashedEntry calls (ARCH-11 instalment 13).
 *
 * The slug lookup mirrors what the endpoints did inline: match slug(),
 * not filename. Trashed entries keep their original filename, and the
 * date prefix the trash listing strips is part of the identity the
 * trash UI addresses (tests/e2e/specs/30-entries.spec.js pins it).
 */
class CollectionTrashedTest extends TestCase
{
    /** @var list<string> Trash directories this test made, removed in tearDown. */
    private array $createdCollections = [];

    protected function tearDown(): void
    {
        // The scratch CONTENT tree is shared by the whole suite — every
        // fixture directory this test made is removed again (the
        // CollectionSoftDeletesTest shape), the trash base with it when it
        // became empty: a leftover CONTENT_DIR/trash shows up in
        // Page::contentDirectories() and shifts the per-entry assertions
        // ContentDirectoryListingTest carries.
        foreach ($this->createdCollections as $name) {
            $dir = CONTENT_TRASH_DIR . '/' . $name;
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
        @rmdir(CONTENT_TRASH_DIR);
    }

    private function makeCollection(string $prefix): string
    {
        $name = $prefix . '-' . substr(md5(uniqid('', true)), 0, 8);
        $this->createdCollections[] = $name;
        mkdir(CONTENT_TRASH_DIR . '/' . $name, 0777, true);

        return $name;
    }

    private function writeTrash(string $collection, string $filename, int $deletedAt): void
    {
        $dir = CONTENT_TRASH_DIR . '/' . $collection;
        file_put_contents($dir . '/' . $filename . '.trash.json', json_encode([
            'collectionName' => $collection,
            'filename' => $filename,
            'deletedBy' => 'tester',
            'deletedAt' => $deletedAt,
        ]));
        // getAllTrashed() skips metadata whose content file is missing —
        // the orphan guard makes the content file part of the fixture.
        file_put_contents($dir . '/' . $filename, "---\ntitle: Trashed\n---\n");
    }

    // The fixtures carry recent timestamps on purpose: every
    // TrashedEntry construction runs pruneExpiredTrash() (30-day
    // retention), so an older fixture is deleted from under the scan
    // that is reading it — measured while writing this test.

    public function testAllTrashedCoversEveryCollection(): void
    {
        $first = $this->makeCollection('arch11-13-all-a');
        $second = $this->makeCollection('arch11-13-all-b');
        $this->writeTrash($first, 'hello.md', time() - 3600);
        $this->writeTrash($second, '2026-01-02.world.md', time() - 60);

        $trashed = Collection::allTrashed();

        $this->assertInstanceOf(
            EntryList::class,
            $trashed,
            'the aggregate is the list surface trashed() already returns'
        );

        // Filtered to this test's own collections — the scratch tree is
        // shared, and the claim under test is the span, not a global count.
        $mine = [];
        foreach ($trashed->toArray() as $entry) {
            if (in_array($entry->collectionName(), [$first, $second], true)) {
                $mine[] = $entry;
            }
        }

        $this->assertCount(2, $mine, 'the aggregate spans collections — trashed() is scoped to one');
        $this->assertSame(
            '2026-01-02.world.md',
            $mine[0]->filename(),
            'most recent first — the sort the wire already carries'
        );
        $this->assertSame('hello.md', $mine[1]->filename());
    }

    public function testFindTrashedMatchesTheSlugNotTheFilename(): void
    {
        $name = $this->makeCollection('arch11-13-find');
        $this->writeTrash($name, 'hello.md', time() - 3600);
        $this->writeTrash($name, '2026-01-02.world.md', time() - 60);

        $collection = new Collection($name);

        // The date-prefixed entry is addressed by its stripped slug —
        // the identity the trash endpoints match on.
        $found = $collection->findTrashed('world');
        $this->assertNotNull($found, 'the slug match finds the date-prefixed entry');
        $this->assertSame('2026-01-02.world.md', $found->filename());

        $plain = $collection->findTrashed('hello');
        $this->assertNotNull($plain, 'a plain filename addresses by its slug too');
        $this->assertSame('hello.md', $plain->filename());

        $this->assertNull($collection->findTrashed('missing'), 'nothing with that slug is trashed');
    }

    public function testFindTrashedIsScopedToTheCollection(): void
    {
        $first = $this->makeCollection('arch11-13-scope-a');
        $second = $this->makeCollection('arch11-13-scope-b');
        $this->writeTrash($first, 'only-in-a.md', time() - 60);

        $this->assertNull(
            (new Collection($second))->findTrashed('only-in-a'),
            'the lookup never crosses collections'
        );
    }
}
