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
