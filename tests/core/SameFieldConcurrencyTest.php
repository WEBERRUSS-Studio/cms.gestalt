<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Collection;
use gestalt\Entry;
use gestalt\Revision;
use PHPUnit\Framework\TestCase;

/**
 * Decision 0036 (QUALITY-12): two editors changing the SAME field collide as
 * last-write-wins, and the losing value is recoverable from the revisions.
 *
 * Decision 0063 supersedes 0036 ON THE WIRE: a writer that carries a version
 * precondition (the API doors) gets a defined 409 for a stale same-field
 * claim instead of a silent overwrite — pinned by
 * tests/api/ContentVersionConflictTest.php. The TOKEN-LESS model path this
 * test exercises — $entry->save($data) without a precondition, as imports,
 * restores and CLI writers call it — explicitly keeps 0036 semantics: no
 * claim, no conflict, last write wins with the revision recovery leg intact.
 * This test stays green and keeps meaning for that path; if the model path
 * ever grows a claim, this is the record it must supersede.
 *
 * C55 (`ConcurrentSaveTest`) settled the different-field case — the save
 * merges only what the call changed onto the state on disk, under one named
 * lock. This test pins the remaining case next to it: both editors started
 * from the same state and write `title`; each save runs on a freshly loaded
 * entry, exactly as `api/entries/update.php` does (one load per request).
 * The semantic is a decision, and a decision has to fail a test when someone
 * changes it without a record:
 *
 *   - the later save's value is the one on disk (last write wins);
 *   - the earlier writer's value is in `Revision::getHistory()` — the
 *     revision-before-write at entry.php:804 is not incidental, it is the
 *     recovery leg of the decision (proven by mutation: disabling that call
 *     failed the recovery assertion, and a first-write-wins merge change
 *     failed the last-write-wins assertion, each reverted after measuring);
 *   - the entry identity survives both saves.
 *
 * Everything runs in the scratch collection root (CONTENT_COLLECTIONS_DIR
 * under tests/tmp/ — Decisions 0014/0016), mirroring RevisionTest's fixture.
 */
final class SameFieldConcurrencyTest extends TestCase
{
    private string $collectionName = '';
    private string $collectionDir = '';
    private string $revisionDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->collectionName = 'same-field-' . uniqid();
        $this->collectionDir = CONTENT_COLLECTIONS_DIR . '/' . $this->collectionName;
        $this->revisionDir = CONTENT_REVISIONS_DIR . '/' . $this->collectionName;

        mkdir($this->collectionDir, 0777, true);
        file_put_contents(
            $this->collectionDir . '/_config.yml',
            "name: {$this->collectionName}\n"
            . "title: Same-Field Concurrency Test\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
            . "    body:\n"
            . "      type: markdown\n"
        );
        file_put_contents(
            $this->collectionDir . '/story.md',
            "---\ntitle: Original title\nbody: Original body\n___id: stable-id\n---\n"
        );
    }

    protected function tearDown(): void
    {
        foreach ([$this->collectionDir, $this->revisionDir] as $dir) {
            if (is_dir($dir)) {
                $this->removeDir($dir);
            }
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    public function testSameFieldSecondSaveWinsAndTheLoserIsInRevisionHistory(): void
    {
        $collection = new Collection($this->collectionName);

        // Two editors, one entry. Both EDITORS loaded the same state, but each
        // SAVE runs on a freshly loaded entry — the panel's update endpoint
        // (api/entries/update.php) loads the entry per request, and each
        // request is a new process. So B's save merges onto the disk state
        // that already carries A's write; only the edited field collides.
        $writerA = new Entry($this->collectionDir, 'story.md', $collection);
        $this->assertNotFalse($writerA->save(['title' => 'Value by A']));

        $writerB = new Entry($this->collectionDir, 'story.md', $collection);
        $this->assertNotFalse($writerB->save(['title' => 'Value by B']));

        // Decision 0036, leg 1: last write wins.
        $onDisk = new Entry($this->collectionDir, 'story.md', $collection);
        $this->assertSame(
            'Value by B',
            $onDisk->get('title'),
            'same-field collision is last-write-wins (Decision 0036) — a merge change here needs a decision record'
        );
        $this->assertSame('Original body', $onDisk->get('body'), 'the merge rule of C55 still holds around the collision');

        // Decision 0036, leg 2: the losing value is recoverable, not lost.
        $history = Revision::getHistory($collection, 'story');
        $titles = array_map(
            static fn (Revision $revision): ?string => $revision->fields()['title'] ?? null,
            $history
        );
        $this->assertContains(
            'Value by A',
            $titles,
            'the pre-overwrite state must be in the revision history — that recovery is what makes LWW acceptable'
        );
        $this->assertSame('stable-id', $onDisk->get('___id'), 'entry identity survives both saves');
    }

    public function testTheRecoveryLegHasTeethWhenRevisionsAreDisabled(): void
    {
        // The paired collection: same collision, revisions opted out. The
        // overwrite is unrecoverable here — pinning that, so nobody can claim
        // "revisions always save you" without revisions being on.
        $name = $this->collectionName . '-no-rev';
        $dir = CONTENT_COLLECTIONS_DIR . '/' . $name;
        mkdir($dir, 0777, true);
        file_put_contents(
            $dir . '/_config.yml',
            "name: {$name}\nrevisions: false\n"
            . "blueprint:\n  fields:\n    title:\n      type: text\n"
        );
        file_put_contents($dir . '/story.md', "---\ntitle: Original title\n___id: stable-id\n---\n");

        $collection = new Collection($name);
        $writerA = new Entry($dir, 'story.md', $collection);
        $writerA->save(['title' => 'Value by A']);
        $writerB = new Entry($dir, 'story.md', $collection);
        $writerB->save(['title' => 'Value by B']);

        $this->assertSame('Value by B', (new Entry($dir, 'story.md', $collection))->get('title'));
        $this->assertSame(
            [],
            Revision::getHistory($collection, 'story'),
            'with revisions: false there is no recovery — the LWW decision is safe only with revisions on'
        );

        $this->removeDir($dir);
    }

    private function removeDir(string $dir): void
    {
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink((string) $item->getPathname());
        }
        @rmdir($dir);
    }
}
