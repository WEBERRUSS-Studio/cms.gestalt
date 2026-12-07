<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\ActivityFeed;
use gestalt\tests\TestCase;

/**
 * The revision rows of the content activity feed.
 *
 * No test covered these rows before 2026-12-07 — the PILLAR-07 wave 3 move of
 * the feed out of api/activity/index.php shipped without one, and the review
 * found a 53-line method there that the 50-line rule should have stopped.
 * This is the characterization test that lets that method be split without
 * changing what the panel shows: one revision file in, one activity row out,
 * with the folder names as the fallback for files that do not carry every key.
 */
final class ActivityFeedRevisionsTest extends TestCase
{
    private string $run;
    private string $revisionDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->run = substr(md5(uniqid('', true)), 0, 8);
        $this->revisionDir = CONTENT_REVISIONS_DIR . '/zz-feed-' . $this->run . '/zz-entry-' . $this->run;
        mkdir($this->revisionDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree(CONTENT_REVISIONS_DIR . '/zz-feed-' . $this->run);
        parent::tearDown();
    }

    public function testARevisionFileBecomesOneActivityRowWithItsOwnKeys(): void
    {
        file_put_contents($this->revisionDir . '/rev-1.json', (string) json_encode([
            'version' => 3,
            'entrySlug' => 'the-entry',
            'collectionName' => 'zz-feed-' . $this->run,
            'changeSummary' => 'Fixed the typo',
            'changedBy' => 'admin',
            'createdAt' => 1718409600,
        ]));

        $row = $this->revisionRow();

        $this->assertSame('revision', $row['type']);
        $this->assertSame('entry.revisionCreated', $row['action']);
        $this->assertSame('v3 — the-entry', $row['title']);
        $this->assertSame('Fixed the typo', $row['description']);
        $this->assertSame('zz-feed-' . $this->run, $row['collection']);
        $this->assertSame('the-entry', $row['entry']);
        $this->assertSame('admin', $row['user']);
        $this->assertSame(1718409600, $row['timestamp']);
        $this->assertSame(date('Y-m-d H:i', 1718409600), $row['timestampFormatted']);
    }

    public function testARevisionFileWithoutKeysFallsBackToTheFolderNames(): void
    {
        file_put_contents($this->revisionDir . '/rev-2.json', (string) json_encode([
            'createdAt' => 1718409700,
        ]));

        $row = $this->revisionRow();

        $this->assertSame('v0 — zz-entry-' . $this->run, $row['title'], 'an older or hand-edited file names nothing — the folder is the slug');
        $this->assertSame('Revision 0 created', $row['description']);
        $this->assertSame('zz-feed-' . $this->run, $row['collection']);
        $this->assertSame('unknown', $row['user']);
    }

    /**
     * @return array<string,mixed>
     */
    private function revisionRow(): array
    {
        foreach (ActivityFeed::activities() as $row) {
            if (($row['type'] ?? '') === 'revision' && ($row['collection'] ?? '') === 'zz-feed-' . $this->run) {
                return $row;
            }
        }

        $this->fail('the revision written for zz-feed-' . $this->run . ' produced no activity row');
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeTree($path) : unlink($path);
        }
        rmdir($dir);
    }
}
