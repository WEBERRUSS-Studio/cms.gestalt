<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\Collection;
use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\Events;
use gestalt\HookNames;
use PHPUnit\Framework\TestCase;

/**
 * publish:scheduled — the cron leg of scheduled publishing (EDT-02, Decision 0075).
 *
 * The acceptance promise, measured: an entry whose `publish_at` has passed flips
 * to published THROUGH THE NORMAL PATH — one new revision (recorded with the
 * scheduler as the author's summary), cache seams riding Entry::save, the
 * entry.updated hook firing so webhooks ride (the CLI is a transport like the
 * panel's), the entry appears in the published listing. A second run is a
 * no-op. Entries that are not due, undated, or not scheduled are left exactly
 * as they are.
 */
final class PublishScheduledCommandTest extends TestCase
{
    private string $collectionName = '';

    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';

        $this->collectionName = 'q75sched-' . substr(md5((string) mt_rand()), 0, 6);
        $dir = CONTENT_DIR . '/collections/' . $this->collectionName;
        mkdir($dir, 0777, true);

        file_put_contents($dir . '/_config.yml', "name: {$this->collectionName}\n"
            . "title: Scheduled Publishing Test\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
            . "    status:\n"
            . "      type: select\n"
            . "      options:\n"
            . "        published: Published\n"
            . "        draft: Draft\n"
            . "        scheduled: Scheduled\n"
            . "    publish_at:\n"
            . "      type: datetime\n");

        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        exec('rm -rf ' . escapeshellarg(CONTENT_DIR . '/collections/' . $this->collectionName)
            . ' ' . escapeshellarg(CONTENT_REVISIONS_DIR . '/' . $this->collectionName));
    }

    /** @param array<string,string> $fields */
    private function writeEntry(string $slug, array $fields): void
    {
        $lines = ["---"];
        foreach ($fields as $key => $value) {
            $lines[] = "{$key}: {$value}";
        }
        $lines[] = "___id: id-{$slug}";
        $lines[] = "---";
        file_put_contents(
            CONTENT_DIR . '/collections/' . $this->collectionName . '/' . $slug . '.md',
            implode("\n", $lines) . "\n"
        );
    }

    private function runCommand(): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\PublishScheduledCommand());
        $exit = (new Console($commands, $this->out, $this->err))->run(['gestalt', 'publish:scheduled']);
        rewind($this->out);
        rewind($this->err);

        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    private function revisionCount(string $slug): int
    {
        return count(glob(CONTENT_REVISIONS_DIR . '/' . $this->collectionName . '/' . $slug . '/v*.json') ?: []);
    }

    private function bytes(string $slug): string
    {
        return (string) file_get_contents(
            CONTENT_DIR . '/collections/' . $this->collectionName . '/' . $slug . '.md'
        );
    }

    // ── OPR-08: the cron leg reports truth (exit classes, heartbeat, lock) ──

    /** Make a whole collection read-only to its writes: the save fails, the scan reads. */
    private function freezeCollectionDir(string $name): string
    {
        $dir = CONTENT_DIR . '/collections/' . $name;
        chmod($dir, 0555);
        return $dir;
    }

    private function heartbeatFile(): string
    {
        return \gestalt\CLI\PublishScheduledCommand::heartbeatPath();
    }

    private function isolateHeartbeatDir(): string
    {
        $dir = TESTS_DIR . '/tmp/q08-logs-' . substr(md5((string) mt_rand()), 0, 6);
        mkdir($dir, 0755, true);
        (new \ReflectionProperty(\gestalt\Log::class, 'logDir'))->setValue(null, $dir);
        return $dir;
    }

    /** Hand the logs door back to its default and remove the scratch dir. */
    private function releaseHeartbeatDir(string $dir): void
    {
        array_map('unlink', glob($dir . '/*') ?: []);
        @rmdir($dir);
        (new \ReflectionProperty(\gestalt\Log::class, 'logDir'))->setValue(null, null);
    }

    public function testAFailedPublishExitsNonZeroAndClassesTheFailure(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('a root writer is not stopped by chmod 0555');
        }

        $this->writeEntry('due', ['title' => 'Due now', 'status' => 'scheduled',
            'publish_at' => date('Y-m-d\TH:i', time() - 120)]);

        // A second, frozen collection: its one due entry cannot be saved.
        // Both halves of the freeze are load-bearing (measured): the atomic
        // writer renames over a target regardless of the TARGET's mode, so an
        // unwritable file alone is written through; and it falls back to
        // copy() when the rename is refused, so an unwritable DIRECTORY alone
        // is written through too (copy overwrites an openable file). Only
        // dir 0555 + file 0444 closes rename and copy together.
        $frozenName = $this->collectionName . 'x';
        $frozenDir = CONTENT_DIR . '/collections/' . $frozenName;
        mkdir($frozenDir, 0777, true);
        file_put_contents($frozenDir . '/_config.yml', "name: {$frozenName}\n");
        file_put_contents($frozenDir . '/stuck.md',
            "---\ntitle: Stuck\nstatus: scheduled\npublish_at: "
            . date('Y-m-d\TH:i', time() - 120) . "\n---\nBody.\n");
        chmod($frozenDir . '/stuck.md', 0444);

        $this->freezeCollectionDir($frozenName);
        try {
            [$exit, $out, $err] = $this->runCommand();

            $this->assertStringContainsString('published: ' . $this->collectionName . '/due', $out,
                'the healthy leg still publishes');
            // the per-entry failure line rides the error stream (the console's own
            // split) — the summary counts it on the info stream
            $this->assertStringContainsString('failed: ' . $frozenName . '/stuck', $err);
            // Red first (measured on main): exit 0 over a failed publish —
            // cron monitoring that trusts exit codes saw green over a dead leg.
            $this->assertSame(1, $exit,
                'one due entry failed among successes: the class is PARTIAL — non-zero, and distinguishable from ALL');
        } finally {
            chmod($frozenDir, 0755);
            chmod($frozenDir . '/stuck.md', 0644);
            exec('rm -rf ' . escapeshellarg($frozenDir));
        }
    }

    public function testAllFailedPublishesExitsWithItsOwnClass(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('a root writer is not stopped by chmod 0555');
        }

        $frozenDir = CONTENT_DIR . '/collections/' . $this->collectionName;
        // The entry lands before the freeze: readable, unwritable in place.
        $this->writeEntry('stuck', ['title' => 'Stuck', 'status' => 'scheduled',
            'publish_at' => date('Y-m-d\TH:i', time() - 120)]);
        chmod($frozenDir . '/stuck.md', 0444); // see above: file and dir must be frozen together
        $this->freezeCollectionDir($this->collectionName);
        try {
            [$exit] = $this->runCommand();
            $this->assertSame(2, $exit,
                'every due entry failed: a class of its own — an operator reading the code alone knows the whole leg is dead');
        } finally {
            chmod($frozenDir, 0755);
            chmod($frozenDir . '/stuck.md', 0644);
        }
    }

    public function testTheRunWritesAHeartbeatWithDueFiredAndFailedCounts(): void
    {
        $logDir = $this->isolateHeartbeatDir();

        $this->writeEntry('due', ['title' => 'Due now', 'status' => 'scheduled',
            'publish_at' => date('Y-m-d\TH:i', time() - 120)]);

        [$exit] = $this->runCommand();
        $this->assertSame(0, $exit);

        // The backup-status.json posture, deliberately re-used: the last act
        // is always recorded, even a failing one (a run that died before the
        // record is what the OLD silence hid).
        $heartbeat = $this->heartbeatFile();
        $this->assertFileExists($heartbeat, 'the cron leg leaves a last-run marker — nothing else detects a dead cron');
        $data = json_decode((string) file_get_contents($heartbeat), true);
        $this->assertIsArray($data);
        $this->assertGreaterThanOrEqual(time() - 30, (int) ($data['last_run'] ?? 0), 'the heartbeat carries last_run');
        $this->assertSame(1, $data['due'] ?? null, 'due entries counted');
        $this->assertSame(1, $data['fired'] ?? null, 'publishes counted');
        $this->assertSame(0, $data['failed'] ?? null, 'failures counted');

        $this->releaseHeartbeatDir($logDir);
    }

    public function testASecondLegWhileTheFirstHoldsTheLockNoOps(): void
    {
        // The overlap posture (the row decides it here): the heartbeat act
        // takes the flock — one leg per moment, the second reports and leaves.
        $logDir = $this->isolateHeartbeatDir();
        $this->writeEntry('due', ['title' => 'Due now', 'status' => 'scheduled',
            'publish_at' => date('Y-m-d\TH:i', time() - 120)]);

        $hb = $this->heartbeatFile();
        $dir = dirname($hb);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $handle = fopen($hb, 'c');
        $this->assertNotFalse($handle);
        $this->assertTrue(flock($handle, LOCK_EX));
        try {
            [$exit, $out] = $this->runCommand();
            $this->assertStringContainsString('lock', strtolower($out), 'the second leg says why it did nothing');
            $this->assertStringNotContainsString('published:', $out, 'no double-dispatch — the entry.updated hook must not fire twice');
            $this->assertStringNotContainsString('status: published', $this->bytes('due'), 'and nothing was written');
            $this->assertSame(0, $exit, 'an overlapping cron is posture, not failure');
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
            $this->releaseHeartbeatDir($logDir);
        }
    }

    public function testAPastScheduledEntryBecomesPublishedThroughTheNormalPath(): void
    {
        $this->writeEntry('due', [
            'title' => 'Due now',
            'status' => 'scheduled',
            'publish_at' => date('Y-m-d\TH:i', time() - 120),
        ]);
        $this->assertSame(0, $this->revisionCount('due'), 'no revisions before the act');

        $updates = 0;
        Events::on(HookNames::ENTRY_UPDATED, static function () use (&$updates): void {
            $updates++;
        });

        [$exit, $out] = $this->runCommand();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('due', $out);
        $this->assertMatchesRegularExpression('/\b1\b.*publish/i', $out, 'the command counts what it published');

        $this->assertStringContainsString('status: published', $this->bytes('due'));
        $this->assertStringContainsString('publish_at: ' . date('Y-m-d\TH:i', time() - 120), $this->bytes('due'),
            'the field stays where it was — the flip changes status, not history');
        $this->assertSame(1, $this->revisionCount('due'), 'exactly one revision through the normal path');
        $this->assertSame(1, $updates, 'the updated hook rides — webhooks hear the flip');

        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);
        $this->assertCount(1, $collection->getEntries()->published(), 'the frontend gate now surfaces it');
    }

    public function testASecondRunIsANoOp(): void
    {
        $this->writeEntry('due', [
            'title' => 'Due now',
            'status' => 'scheduled',
            'publish_at' => date('Y-m-d\TH:i', time() - 120),
        ]);

        $this->runCommand();
        [$exit, $out] = $this->runCommand();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('0', $out);
        $this->assertSame(1, $this->revisionCount('due'), 'the second run records nothing');
    }

    public function testAFutureEntryStaysScheduled(): void
    {
        $this->writeEntry('later', [
            'title' => 'Not due',
            'status' => 'scheduled',
            'publish_at' => date('Y-m-d\TH:i', time() + 3600),
        ]);

        [$exit] = $this->runCommand();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('status: scheduled', $this->bytes('later'));
        $this->assertSame(0, $this->revisionCount('later'));
    }

    public function testAScheduledEntryWithoutAPublishDateIsLeftAlone(): void
    {
        // The honesty rule (0075): the panel shows "scheduled — no date"; the
        // cron leg publishes nothing it cannot name a time for.
        $this->writeEntry('undated', [
            'title' => 'No date',
            'status' => 'scheduled',
        ]);

        [$exit] = $this->runCommand();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('status: scheduled', $this->bytes('undated'));
        $this->assertSame(0, $this->revisionCount('undated'));
    }

    public function testARequiredBlueprintFieldDoesNotBlockTheFlip(): void
    {
        // The flip writes ONE trusted constant; required-field validation
        // belongs to the full-form transports (update.php pre-validates and
        // saves with validation skipped — the scheduler is the same kind of
        // transport). The news bundle ships title required: true — this is
        // that shape, measured.
        $dir = CONTENT_DIR . '/collections/' . $this->collectionName;
        file_put_contents($dir . '/_config.yml', "name: {$this->collectionName}\n"
            . "title: Required Fields\nblueprint:\n  fields:\n"
            . "    title:\n      type: text\n      required: true\n"
            . "    status:\n      type: select\n      options:\n"
            . "        published: Published\n        draft: Draft\n        scheduled: Scheduled\n"
            . "    publish_at:\n      type: datetime\n");
        $this->writeEntry('req', [
            'title' => 'Required and due',
            'status' => 'scheduled',
            'publish_at' => date('Y-m-d\TH:i', time() - 60),
        ]);

        [$exit] = $this->runCommand();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('status: published', $this->bytes('req'));
    }

    public function testMalformedPublishAtIsNamedAndFailsMonitoring(): void
    {
        $this->writeEntry('broken', [
            'title' => 'Broken schedule',
            'status' => 'scheduled',
            'publish_at' => 'tomorow',
        ]);

        [$exit, $out, $err] = $this->runCommand();

        $this->assertSame(1, $exit, 'an entry that can never fire is not green for cron monitoring');
        $this->assertStringContainsString($this->collectionName . '/broken', $err,
            'the console names the affected entry');
        $this->assertStringContainsString('unparseable publish_at', $err . $out);
        $this->assertStringNotContainsString('carry no publish_at', $out,
            'malformed is not the legitimately undated arm');
        $this->assertStringContainsString('status: scheduled', $this->bytes('broken'));
        $this->assertStringContainsString('publish_at: tomorow', $this->bytes('broken'),
            'the stored value is evidence for the operator, not rewritten by monitoring');
    }

    public function testMalformedEmptyAndValidDatesHaveDistinctMonitoringOutcomes(): void
    {
        $logDir = $this->isolateHeartbeatDir();
        try {
            $this->writeEntry('due', [
                'title' => 'Due now',
                'status' => 'scheduled',
                'publish_at' => date('Y-m-d\\TH:i', time() - 120),
            ]);
            $this->writeEntry('undated', ['title' => 'No date', 'status' => 'scheduled']);
            $this->writeEntry('broken', [
                'title' => 'Broken schedule',
                'status' => 'scheduled',
                'publish_at' => 'tomorow',
            ]);

            [$exit, $out, $err] = $this->runCommand();

            $this->assertSame(1, $exit);
            $this->assertStringContainsString('1 published', $out);
            $this->assertStringContainsString('1 scheduled entries carry no publish_at', $out);
            $this->assertStringContainsString('1 scheduled entries have unparseable publish_at', $out);
            $this->assertStringContainsString($this->collectionName . '/broken', $err);
            $this->assertStringContainsString('status: published', $this->bytes('due'));
            $this->assertStringContainsString('status: scheduled', $this->bytes('undated'));
            $this->assertStringContainsString('status: scheduled', $this->bytes('broken'));

            $heartbeat = json_decode((string) file_get_contents($this->heartbeatFile()), true);
            $this->assertIsArray($heartbeat);
            $this->assertSame(1, $heartbeat['fired'] ?? null);
            $this->assertSame(1, $heartbeat['undated'] ?? null);
            $this->assertSame(1, $heartbeat['malformed'] ?? null);
            $this->assertNotSame('ok', $heartbeat['status'] ?? null);
        } finally {
            $this->releaseHeartbeatDir($logDir);
        }
    }

    public function testDraftsAndPublishedEntriesAreNeverTouched(): void
    {
        $this->writeEntry('plain', ['title' => 'Plain', 'status' => 'draft']);
        $this->writeEntry('live', ['title' => 'Live', 'status' => 'published']);

        [$exit] = $this->runCommand();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('status: draft', $this->bytes('plain'));
        $this->assertStringContainsString('status: published', $this->bytes('live'));
        $this->assertSame(0, $this->revisionCount('plain') + $this->revisionCount('live'));
    }
}
