<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Cache;
use gestalt\Collection;
use gestalt\TrashedEntry;
use gestalt\tests\TestCase;

/**
 * QUALITY-94 — the trash family invalidates at the library layer (issue #552).
 *
 * DATA-FS-5 (2026-12-16 full-sweep campaign): Entry::trash() and the whole
 * TrashedEntry class carried zero cache references — only the HTTP doors
 * called Collection::clearCache — so a CLI or extension caller of the
 * library API left every entry listing stale until the TTL (3600 s) expired.
 * Lens probe 9 measured 13/13 stale → 12 after a manual clearCache. The fix
 * rides the family rule QUALITY-58/73/76 established: every state-changing
 * path invalidates where the change happens, not only at one transport's door.
 *
 * Measured while pinning (recorded at the issue, correcting one scope guess):
 * the hard-delete path is NOT part of the hole — deleteAllVariants() already
 * invalidates through Entry::invalidateCache(), which forgets the
 * collection:entries/published keys for every locale. The hole is exactly the
 * TrashedEntry class: trash and restore. Rank 14 removed the old
 * permanentlyDelete collection-side arm: an ambiguous pair is left untouched,
 * so there is no listing change to invalidate on that refused path.
 *
 * The probe is same-process and honest about the mechanism: each pin warms
 * the listing AFTER the prior state settled (an explicit clearCache names
 * the warm), acts through the library door, and re-reads through a fresh
 * Collection — the shipped stale blob answers the warm count, so every pin
 * reddens against it.
 */
final class TrashedEntryCacheInvalidationTest extends TestCase
{
    private string $name;

    protected function setUp(): void
    {
        parent::setUp();
        $this->name = 'q94cache-' . substr(md5((string) mt_rand()), 0, 6);
        $dir = CONTENT_DIR . '/collections/' . $this->name;
        mkdir($dir, 0777, true);
        file_put_contents(
            $dir . '/_config.yml',
            "name: Q94\nblueprint:\n  fields:\n    title:\n      type: text\n"
        );
        file_put_contents($dir . '/first.md', "---\ntitle: First\n---\n\nOne.\n");
        file_put_contents($dir . '/second.md', "---\ntitle: Second\n---\n\nTwo.\n");
        Collection::clearCache($this->name);
    }

    protected function tearDown(): void
    {
        Collection::clearCache($this->name);
        Cache::instance()->flush();
        exec('rm -rf ' . escapeshellarg(CONTENT_DIR . '/collections/' . $this->name));
        exec('rm -rf ' . escapeshellarg(CONTENT_TRASH_DIR . '/' . $this->name));
        parent::tearDown();
    }

    /**
     * Warm the per-collection listing blob from the CURRENT disk state:
     * clear first (so the warm is never a leftover blob), then read.
     *
     * @param list<string> $expect slugs the warm must answer — the state the blob records
     */
    private function warm(array $expect): void
    {
        Collection::clearCache($this->name);
        $collection = Collection::findByName($this->name);
        $this->assertNotNull($collection);
        $slugs = array_map(static fn ($e): string => (string) $e->slug(), $collection->getEntries()->toArray());
        sort($slugs);
        $this->assertSame($expect, $slugs, 'the warm records the current disk state');
    }

    private function slugsNow(): array
    {
        $slugs = array_map(
            static fn ($e): string => (string) $e->slug(),
            (new Collection($this->name))->getEntries()->toArray()
        );
        sort($slugs);
        return $slugs;
    }

    public function testALibraryTrashInvalidatesTheEntryListing(): void
    {
        $this->warm(['first', 'second']);

        $collection = Collection::findByName($this->name);
        $entry = (new Collection($this->name))->find('first');
        $this->assertNotNull($entry);
        $this->assertTrue(TrashedEntry::trash($collection, $entry, 'tester'));

        $this->assertSame(
            ['second'],
            $this->slugsNow(),
            'the listing answers the trash in the same process — shipped, the stale blob still named both (DATA-FS-5)'
        );
    }

    public function testALibraryRestoreInvalidatesTheEntryListing(): void
    {
        $collection = Collection::findByName($this->name);
        $entry = (new Collection($this->name))->find('first');
        $this->assertNotNull($entry);
        $this->assertTrue(TrashedEntry::trash($collection, $entry, 'tester'));

        // Warm on the post-trash state: the blob the restore must beat.
        // Shipped, the trash leaves NO blob behind, but the restore has to
        // invalidate its own change either way — this warm pins the shape.
        $this->warm(['second']);

        $found = (new Collection($this->name))->findTrashed('first');
        $this->assertNotNull($found);
        $this->assertTrue($found->restore());

        $this->assertSame(
            ['first', 'second'],
            $this->slugsNow(),
            'the restored entry is back in the listing without the TTL — shipped, the warm one-entry blob answered stale'
        );
    }

    public function testPermanentlyDeletingAnAmbiguousPairLeavesTheListingAndArtifactsUntouched(): void
    {
        // Rank 14 withdraws the old ownership arm: a byte-identical pair is
        // not proof that the listed collection-side file is this entry's
        // leftover. The refused purge changes neither disk nor the warm list.
        $dir = CONTENT_DIR . '/collections/' . $this->name;
        $trashDir = CONTENT_TRASH_DIR . '/' . $this->name;
        mkdir($trashDir, 0777, true);

        $body = "---\ntitle: Leftover\n---\nThe same bytes in both places.\n";
        file_put_contents($dir . '/leftover.md', $body);
        file_put_contents($trashDir . '/leftover.md', $body);
        file_put_contents(
            $trashDir . '/leftover.md.trash.json',
            json_encode([
                'collectionName' => $this->name,
                'filename' => 'leftover.md',
                'deletedBy' => 'tester',
                'deletedAt' => time(),
            ])
        );

        $this->warm(['first', 'leftover', 'second']);

        $trashed = new TrashedEntry($this->name, 'leftover.md', 'tester');
        $this->assertFalse($trashed->permanentlyDelete());

        $this->assertSame(
            ['first', 'leftover', 'second'],
            $this->slugsNow(),
            'the refused purge leaves the listed live file in place'
        );
        $this->assertFileExists($dir . '/leftover.md');
        $this->assertFileExists($trashDir . '/leftover.md');
        $this->assertFileExists($trashDir . '/leftover.md.trash.json');
    }
}
