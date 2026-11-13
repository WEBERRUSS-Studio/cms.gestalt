<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Content;
use gestalt\Entry;
use PHPUnit\Framework\TestCase;

/**
 * C55: two writers of one content file must not undo each other.
 *
 * The panel sends the field set of an already-loaded copy (collectGlobalsFormData
 * -> api.updateEntry), so a save that rewrites the whole file from that copy
 * reverts whatever the other writer changed in between - silently, with a
 * success response. The write path therefore has to
 *   (a) hold one named lock across the whole read-modify-write, and
 *   (b) merge only the fields THIS call changed onto the state on disk now.
 *
 * Both tests fail while save() writes its own in-memory field set: the second
 * save reverts the first writer's field.
 */
class ConcurrentSaveTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDir = sys_get_temp_dir() . '/gestalt_concurrent_save_' . uniqid();
        mkdir($this->testDir, 0755, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->testDir)) {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->testDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->testDir);
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    /**
     * Two editors open the same entry. A fixes the title; B - holding the copy
     * loaded before A saved - fixes the body. Both values have to be on disk.
     */
    public function testSecondEntrySaveKeepsTheFieldTheFirstWriterWrote(): void
    {
        $filename = 'news-item.md';
        file_put_contents(
            $this->testDir . '/' . $filename,
            "=== title\nOld title\n\n=== body\nOld body\n\n=== ___id\nstable-id\n\n"
        );

        $writerA = new Entry($this->testDir, $filename);
        $writerB = new Entry($this->testDir, $filename);

        $this->assertNotFalse($writerA->save(['title' => 'Fixed by A']));
        $this->assertNotFalse($writerB->save(['body' => 'Fixed by B']));

        $onDisk = new Entry($this->testDir, $filename);
        $this->assertSame('Fixed by B', $onDisk->get('body'), 'the later save must carry its own change');
        $this->assertSame(
            'Fixed by A',
            $onDisk->get('title'),
            'the later save must not revert a field it never touched'
        );
        $this->assertSame('stable-id', $onDisk->get('___id'), 'the entry identity must survive');
    }

    /**
     * The page write path (Page::save -> Content::save) has the same shape and
     * no lock at all today.
     */
    public function testSecondContentSaveKeepsTheFieldTheFirstWriterWrote(): void
    {
        file_put_contents(
            $this->testDir . '/index.md',
            "=== title\nOld title\n\n=== body\nOld body\n\n=== ___id\nstable-id\n\n"
        );

        $writerA = new Content($this->testDir);
        $writerB = new Content($this->testDir);

        $this->assertTrue($writerA->set('title', 'Fixed by A')->save());
        $this->assertTrue($writerB->set('body', 'Fixed by B')->save());

        $fields = (new Content($this->testDir))->toArray();
        $this->assertSame('Fixed by B', $fields['body'] ?? null, 'the later save must carry its own change');
        $this->assertSame(
            'Fixed by A',
            $fields['title'] ?? null,
            'the later save must not revert a field it never touched'
        );
        $this->assertSame('stable-id', $fields['___id'] ?? null, 'the content identity must survive');
    }
    /**
     * A rename writes a NEW file: there is nothing to merge onto, so the whole
     * loaded field set has to land there, not only what was changed (saveAs is
     * a move - the old path is removed only after the new one was written).
     */
    public function testSaveAsMovesTheWholeLoadedFieldSetToTheNewFile(): void
    {
        $filename = 'original.md';
        file_put_contents(
            $this->testDir . '/' . $filename,
            "=== title\nOld title\n\n=== body\nOld body\n\n=== ___id\nstable-id\n\n"
        );

        $entry = new Entry($this->testDir, $filename);
        $this->assertNotFalse($entry->saveAs('duplicate.md', ['title' => 'Edited copy']));

        $copy = new Entry($this->testDir, 'duplicate.md');
        $this->assertSame('Edited copy', $copy->get('title'), 'the change must be in the copy');
        $this->assertSame('Old body', $copy->get('body'), 'a field the caller never touched must still be copied');
        $this->assertFileDoesNotExist(
            $this->testDir . '/' . $filename,
            'saveAs() is a move: the old path is removed once the new one is written'
        );
    }
}
