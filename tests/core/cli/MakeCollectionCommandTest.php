<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\Collection;
use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * make:collection and make:entry ride the shipped creation paths.
 *
 * This is the correction of the row's sketch: the sketch wrote a hand-rolled
 * `content/collections/<name>.yml` with a field-list format the product never
 * reads — and hand-rolled blueprint writers are exactly what broke eleven
 * fields into three before v1.2 TASK-05. These commands must go through
 * Collection::setConfig()/createDirectory() and Collection::create(), so the
 * created collection is panel-readable, trashed-aware and cache-consistent.
 */
final class MakeCollectionCommandTest extends TestCase
{
    /** @var resource */
    private $out;
    /** @var resource */
    private $err;

    protected function setUp(): void
    {
        // The command classes live next to the entry point (cli/commands/) and
        // load through the same bootstrap the binary uses.
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
    }

    private function runCli(string ...$argv): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\MakeCollectionCommand());
        $commands->register(new \gestalt\CLI\MakeEntryCommand());
        $exit = (new Console($commands, $this->out, $this->err))->run(array_merge(['gestalt'], $argv));
        rewind($this->out);
        rewind($this->err);
        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    public function testACreatedCollectionIsReadByTheShippedModel(): void
    {
        $name = 'cli-made-' . substr(md5((string) mt_rand()), 0, 6);

        [$exit, $out] = $this->runCli(
            'make:collection',
            '--name=' . $name,
            '--title=Cli Made',
            '--fields=title,story'
        );

        $this->assertSame(0, $exit);
        $this->assertStringContainsString($name, $out);

        $collection = Collection::findByName($name);
        $this->assertNotNull($collection, 'the shipped model must find the created collection');
        $this->assertSame('Cli Made', $collection->name());
        $this->assertContains('story', $collection->fields());
    }

    public function testAnExistingCollectionIsRefusedByName(): void
    {
        $name = 'cli-dup-' . substr(md5((string) mt_rand()), 0, 6);
        $this->runCli('make:collection', '--name=' . $name);

        [$exit, , $err] = $this->runCli('make:collection', '--name=' . $name);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('already exists', $err);
    }

    public function testAMissingNameFlagIsRefused(): void
    {
        [$exit, , $err] = $this->runCli('make:collection');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--name', $err);
    }

    public function testAnEntryAppearsInItsCollectionThroughTheModel(): void
    {
        $name = 'cli-entry-' . substr(md5((string) mt_rand()), 0, 6);
        $this->runCli('make:collection', '--name=' . $name);

        [$exit, $out] = $this->runCli('make:entry', $name, '--title=First Word');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('First Word', $out);

        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);
        $titles = [];
        foreach ($collection->entries() as $entry) {
            $titles[] = (string) $entry->get('title', '');
        }
        $this->assertContains('First Word', $titles);
    }

    public function testAnEntryForAnUnknownCollectionIsRefused(): void
    {
        [$exit, , $err] = $this->runCli('make:entry', 'cli-no-such-' . substr(md5((string) mt_rand()), 0, 6), '--title=x');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not found', $err);
    }

    public function testAnEntryWithoutATitleIsRefused(): void
    {
        $name = 'cli-notitle-' . substr(md5((string) mt_rand()), 0, 6);
        $this->runCli('make:collection', '--name=' . $name);

        [$exit, , $err] = $this->runCli('make:entry', $name);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--title', $err);
    }
}
