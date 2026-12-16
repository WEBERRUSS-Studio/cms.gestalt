<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\TrashedEntry;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-93 — a restore onto a reused name refuses; it never silently
 * discards the trashed content.
 *
 * DATA-FS-3 (2026-12-16 full-sweep campaign, the heaviest single data
 * finding): trash an entry → recreate the same filename (the freed name IS
 * reusable — Collection::create()'s collision counter scans the collection
 * directory only, and the trashed file no longer lives there) → restore()
 * took its "already in the right place" branch without checking what now
 * occupies the name: it deleted the trash metadata, returned true, and the
 * endpoint answered "entry restored successfully." + fired ENTRY_RESTORED —
 * while the impostor stayed and the trashed content lay orphaned in the
 * trash directory, invisible to every trash door (they key on .trash.json).
 * Fully reachable through normal doors: api/entries/create.php accepts date
 * and slug from the request.
 *
 * The row's decision: REFUSE, not merge-with-alarm. The content-identity
 * principle this row applied — an ambiguous shape alarms and skips, is never
 * reinterpreted: merging two entries that claim one name requires choosing
 * which content wins, and refusal keeps all three artifacts intact and
 * honest (the trashed entry stays visible, the impostor stays untouched, the
 * alarm names the occupant — the endpoint's 409).
 */
final class TrashedEntryRestoreCollisionTest extends TestCase
{
    private string $name;

    protected function setUp(): void
    {
        $this->name = 'q93-collision-' . substr(md5(uniqid('', true)), 0, 8);
    }

    protected function tearDown(): void
    {
        foreach ([CONTENT_COLLECTIONS_DIR, CONTENT_TRASH_DIR, CONTENT_REVISIONS_DIR] as $base) {
            $dir = $base . '/' . $this->name;
            if (is_dir($dir)) {
                exec('rm -rf ' . escapeshellarg($dir));
            }
        }
        // The scratch CONTENT tree is shared by the whole suite — the trash
        // base goes with its last collection (the CollectionTrashedTest
        // shape), a leftover shows up in Page::contentDirectories().
        @rmdir(CONTENT_TRASH_DIR);
    }

    private function makeCollection(): Collection
    {
        $dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        mkdir($dir, 0777, true);
        file_put_contents(
            $dir . '/_config.yml',
            "name: {$this->name}\ntitle: Q93 Collision\nblueprint:\n  fields:\n    title:\n      type: text\n"
        );

        $collection = Collection::findByName($this->name);
        $this->assertNotNull($collection, 'the scratch collection is discovered');

        return $collection;
    }

    public function testRestoreRefusesWhenTheFreedNameWasReused(): void
    {
        $collection = $this->makeCollection();

        // The normal door: date and slug come from the request, so the
        // trashed entry's exact filename is reproducible by a second create.
        $entry = $collection->create([
            'title' => 'Original',
            'date' => '2026-12-10',
            'slug' => 'my-post',
        ]);
        $this->assertSame('2026-12-10.my-post.md', $entry->filename());

        $this->assertTrue(TrashedEntry::trash($collection, $entry, 'tester'));

        $trashDir = CONTENT_TRASH_DIR . '/' . $this->name;
        $collectionDir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        $this->assertFileExists(
            $trashDir . '/2026-12-10.my-post.md',
            'the trashed content moved to the trash'
        );
        $this->assertFileExists($trashDir . '/2026-12-10.my-post.md.trash.json');

        // The impostor: the freed name is reusable — create()'s collision
        // counter scans the collection directory, where the trashed file no
        // longer lives, so it mints the identical filename.
        $impostor = $collection->create([
            'title' => 'Impostor',
            'date' => '2026-12-10',
            'slug' => 'my-post',
        ]);
        $this->assertSame(
            '2026-12-10.my-post.md',
            $impostor->filename(),
            'the freed name was reused — the collision shape DATA-FS-3 measured'
        );

        $found = $collection->findTrashed('my-post');
        $this->assertNotNull($found, 'the trashed entry is addressable by its slug');

        // The refusal — asserted first, because it is the defect: restore()
        // used to answer true here, delete the metadata and orphan the
        // trashed content while the API reported success.
        $this->assertFalse(
            $found->restore(),
            'a restore onto an occupied name refuses instead of reporting success'
        );

        // The trashed entry stays fully intact and visible…
        $this->assertFileExists($trashDir . '/2026-12-10.my-post.md', 'the trashed content is kept');
        $this->assertFileExists(
            $trashDir . '/2026-12-10.my-post.md.trash.json',
            'the metadata is kept — the trash doors still see the entry'
        );
        $this->assertNotNull(
            (new Collection($this->name))->findTrashed('my-post'),
            'the refused entry is still listed in the trash'
        );

        // …and the impostor is untouched.
        $this->assertFileExists($collectionDir . '/2026-12-10.my-post.md');
        $this->assertStringContainsString(
            'Impostor',
            (string) file_get_contents($collectionDir . '/2026-12-10.my-post.md'),
            'the occupant survives the refusal'
        );

        // The inspector the endpoint names the occupant with.
        $this->assertTrue($found->nameCollision(), 'the collision is nameable');
    }

    public function testACleanRestoreStillRestores(): void
    {
        $collection = $this->makeCollection();
        $entry = $collection->create([
            'title' => 'Clean',
            'date' => '2026-12-10',
            'slug' => 'clean-post',
        ]);
        $this->assertTrue(TrashedEntry::trash($collection, $entry, 'tester'));

        $found = $collection->findTrashed('clean-post');
        $this->assertNotNull($found);
        $this->assertFalse($found->nameCollision(), 'an unoccupied name has no collision');

        $this->assertTrue($found->restore(), 'the clean restore succeeds');
        $this->assertFileExists(
            CONTENT_COLLECTIONS_DIR . '/' . $this->name . '/2026-12-10.clean-post.md',
            'the entry is back in the collection'
        );
        $this->assertFileDoesNotExist(
            CONTENT_TRASH_DIR . '/' . $this->name . '/2026-12-10.clean-post.md.trash.json',
            'the metadata is gone'
        );
    }

    public function testRestoreIsRetrySafeWhenOnlyTheMetadataRemains(): void
    {
        // The partial-restore shape: the content was moved back, the metadata
        // unlink did not happen (a crash between the two). The retry must
        // finish the job — this leg is NOT the collision (the trashed content
        // is not sitting in the trash) and stays a success. Constructed
        // directly because getAllTrashed()'s orphan guard skips metadata
        // without its content file — the retry is only reachable model-side.
        $this->makeCollection();
        $dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        file_put_contents($dir . '/2026-12-09.retried.md', "---\ntitle: Back\n---\n");

        $trashDir = CONTENT_TRASH_DIR . '/' . $this->name;
        mkdir($trashDir, 0777, true);
        file_put_contents(
            $trashDir . '/2026-12-09.retried.md.trash.json',
            json_encode([
                'collectionName' => $this->name,
                'filename' => '2026-12-09.retried.md',
                'deletedBy' => 'tester',
                'deletedAt' => time(),
            ])
        );

        $found = new TrashedEntry($this->name, '2026-12-09.retried.md', 'tester');
        $this->assertFalse(
            $found->nameCollision(),
            'metadata without trashed content is not the collision shape'
        );

        $this->assertTrue($found->restore(), 'the retry finishes the job');
        $this->assertFileDoesNotExist($trashDir . '/2026-12-09.retried.md.trash.json');
    }
}
