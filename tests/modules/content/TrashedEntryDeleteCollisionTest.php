<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\TrashedEntry;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-108 — the delete side has no name-collision guard, so two paths
 * silently lose data when a live entry shares a filename with a trashed one
 * (the QUALITY-93 collision shape: the freed name is reusable).
 *
 * 1. trash() moved with rename(), which OVERWRITES: trashing the impostor
 *    replaced the trashed original's content and rewrote its metadata —
 *    the original was gone, with no alarm and both doors still reporting
 *    success (the probe measured "Trashed entry not found" for the
 *    original's second act, after the clobber).
 * 2. permanentlyDelete() unlinked the collection-directory copy of the
 *    name unconditionally ("in case file was restored there") — when a
 *    live impostor occupies that name, purging the trashed entry deletes
 *    the live entry with it.
 *
 * The row's decision (issue #544, refined by rank 14): refuse on the way in
 * — trash() will not clobber, and the endpoint names the occupant; guard by
 * ownership on the way out — permanentlyDelete() never unlinks a
 * collection-side file. A byte-identical pair is ownership-ambiguous, so the
 * purge refuses before any unlink and the endpoint answers 409. A different
 * content impostor stays live while the trash artifacts purge. Ambiguous
 * means untouched: an ambiguous shape alarms and skips, never reinterpreted.
 *
 * Fixture family: TrashedEntryRestoreCollisionTest — the same original +
 * impostor sharing the minted filename, built through the normal create
 * door.
 */
final class TrashedEntryDeleteCollisionTest extends TestCase
{
    private string $name;

    protected function setUp(): void
    {
        $this->name = 'q108-delete-' . substr(md5(uniqid('', true)), 0, 8);
    }

    protected function tearDown(): void
    {
        foreach ([CONTENT_COLLECTIONS_DIR, CONTENT_TRASH_DIR, CONTENT_REVISIONS_DIR] as $base) {
            $dir = $base . '/' . $this->name;
            if (is_dir($dir)) {
                exec('rm -rf ' . escapeshellarg($dir));
            }
        }
        @rmdir(CONTENT_TRASH_DIR);
    }

    private function makeCollection(): Collection
    {
        $dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        mkdir($dir, 0777, true);
        file_put_contents(
            $dir . '/_config.yml',
            "name: {$this->name}\ntitle: Q108 Delete Guard\nblueprint:\n  fields:\n    title:\n      type: text\n"
        );

        $collection = Collection::findByName($this->name);
        $this->assertNotNull($collection, 'the scratch collection is discovered');

        return $collection;
    }

    /**
     * The collision shape both findings need: an entry trashed (its trash
     * metadata recorded under a distinct deleter) and a live impostor
     * minted with the identical filename through the normal create door.
     */
    private function trashedOriginalAndImpostor(Collection $collection): void
    {
        $original = $collection->create([
            'title' => 'Original',
            'body' => 'The first content.',
            'date' => '2026-12-10',
            'slug' => 'shared-name',
        ]);
        $this->assertSame('2026-12-10.shared-name.md', $original->filename());
        $this->assertTrue(TrashedEntry::trash($collection, $original, 'first-deleter'));

        $impostor = $collection->create([
            'title' => 'Impostor',
            'body' => 'The second content.',
            'date' => '2026-12-10',
            'slug' => 'shared-name',
        ]);
        $this->assertSame(
            '2026-12-10.shared-name.md',
            $impostor->filename(),
            'the freed name was reused — the collision shape QUALITY-93 measured'
        );
    }

    public function testTrashRefusesToClobberATrashedNamesake(): void
    {
        $collection = $this->makeCollection();
        $this->trashedOriginalAndImpostor($collection);

        $trashDir = CONTENT_TRASH_DIR . '/' . $this->name;
        $collectionDir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;

        // The nameable shape, before the act (the endpoint's alarm half).
        $this->assertTrue(
            TrashedEntry::trashedNameOccupied($this->name, '2026-12-10.shared-name.md'),
            'the occupied trash target is nameable before the move'
        );

        // The refusal — asserted first, because it is the defect: shipped,
        // trash() renamed over the trashed original, reported success, and
        // overwrote the metadata.
        $impostorEntry = (new Collection($this->name))->find('shared-name');
        $this->assertNotNull($impostorEntry, 'the live impostor is addressable');
        $this->assertFalse(
            TrashedEntry::trash($collection, $impostorEntry, 'second-deleter'),
            'trashing onto a trashed namesake refuses instead of clobbering'
        );

        // Nothing moved, nothing rewrote: the trashed original's content…
        $this->assertStringContainsString(
            'The first content.',
            (string) file_get_contents($trashDir . '/2026-12-10.shared-name.md'),
            'the trashed content survives the refused trash'
        );
        // …and its metadata (the shipped path rewrote deletedBy)…
        $metadata = json_decode(
            (string) file_get_contents($trashDir . '/2026-12-10.shared-name.md.trash.json'),
            true
        );
        $this->assertSame('first-deleter', $metadata['deletedBy'] ?? null, 'the metadata survives');
        // …and the live impostor stays live.
        $this->assertFileExists($collectionDir . '/2026-12-10.shared-name.md');
        $this->assertStringContainsString(
            'The second content.',
            (string) file_get_contents($collectionDir . '/2026-12-10.shared-name.md'),
            'the live entry survives the refused trash'
        );
    }

    public function testPermanentlyDeleteNeverUnlinksTheLiveImpostor(): void
    {
        $collection = $this->makeCollection();
        $this->trashedOriginalAndImpostor($collection);

        $trashDir = CONTENT_TRASH_DIR . '/' . $this->name;
        $collectionDir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;

        $found = $collection->findTrashed('shared-name');
        $this->assertNotNull($found, 'the trashed original is addressable');

        $this->assertTrue(
            $found->permanentlyDelete(),
            'the purge of its own artifacts still succeeds — the guard refuses the stranger, not the job'
        );

        // The trashed entry's own artifacts are gone…
        $this->assertFileDoesNotExist($trashDir . '/2026-12-10.shared-name.md');
        $this->assertFileDoesNotExist($trashDir . '/2026-12-10.shared-name.md.trash.json');

        // …and the live impostor is untouched — shipped, this file was
        // unlinked with the trashed entry ("in case file was restored
        // there", measured while an unrelated live entry owned the name).
        $this->assertFileExists(
            $collectionDir . '/2026-12-10.shared-name.md',
            'the collection-side copy of a name this entry does not own is never unlinked'
        );
        $this->assertStringContainsString(
            'The second content.',
            (string) file_get_contents($collectionDir . '/2026-12-10.shared-name.md'),
            'the impostor keeps its own content'
        );
    }

    public function testNormalCreateDoorCanRecreateAnIdenticalPairWithoutProvingOwnership(): void
    {
        $collection = $this->makeCollection();
        $data = [
            'title' => 'Original',
            'body' => 'The same bytes in both places.',
            'date' => '2026-12-10',
            'slug' => 'shared-name',
            '___id' => 'q108-stable-identity',
        ];

        $original = $collection->create($data);
        $this->assertTrue(TrashedEntry::trash($collection, $original, 'first-deleter'));
        $replica = $collection->create($data);

        $this->assertSame($original->filename(), $replica->filename());
        $collectionPath = CONTENT_COLLECTIONS_DIR . '/' . $this->name . '/' . $replica->filename();
        $trashPath = CONTENT_TRASH_DIR . '/' . $this->name . '/' . $replica->filename();
        $this->assertSame(
            file_get_contents($trashPath),
            file_get_contents($collectionPath),
            'the normal library create door can recreate the audited byte-identical pair'
        );

        $found = $collection->findTrashed('shared-name');
        $this->assertNotNull($found);
        $this->assertFalse(
            $found->permanentlyDelete(),
            'byte identity is not an ownership signal; the purge refuses before any unlink'
        );
        $this->assertTrue($found->collectionCopyOwnershipIsAmbiguous());
        $this->assertFileExists($collectionPath, 'the live copy survives the refused purge');
        $this->assertFileExists($trashPath, 'the trashed content survives the refused purge');
        $this->assertFileExists($trashPath . '.trash.json', 'the metadata survives the refused purge');
    }

    public function testPermanentlyDeleteRefusesALegacyByteIdenticalPairWithoutDeletingAnything(): void
    {
        $this->makeCollection();
        $dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        $trashDir = CONTENT_TRASH_DIR . '/' . $this->name;
        mkdir($trashDir, 0777, true);

        $filename = '2026-12-08.leftover.md';
        $body = "---\ntitle: Leftover\n---\nThe same bytes in both places.\n";
        file_put_contents($dir . '/' . $filename, $body);
        file_put_contents($trashDir . '/' . $filename, $body);
        file_put_contents(
            $trashDir . '/' . $filename . '.trash.json',
            json_encode([
                'collectionName' => $this->name,
                'filename' => $filename,
                'deletedBy' => 'tester',
                'deletedAt' => time(),
            ])
        );

        $trashed = new TrashedEntry($this->name, $filename, 'tester');

        $this->assertFalse($trashed->permanentlyDelete());
        $this->assertTrue($trashed->collectionCopyOwnershipIsAmbiguous());
        $this->assertFileExists($dir . '/' . $filename);
        $this->assertFileExists($trashDir . '/' . $filename);
        $this->assertFileExists($trashDir . '/' . $filename . '.trash.json');
    }
}
