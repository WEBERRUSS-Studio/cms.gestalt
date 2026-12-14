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

    /**
     * Collections this class created in the suite's scratch content — every
     * name recorded at creation, removed in tearDown. Left behind (the old
     * shape) a reversed-order run let the export inventory trip over
     * `cli-entry-*` routes its children could not render (QUALITY-70, root 1,
     * measured on the control run: the same 7 export tests red in reverse).
     *
     * @var list<string>
     */
    private array $created = [];

    /** All names this class ever created — the final no-trace test reads it. */
    private static array $seen = [];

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

        foreach ($this->created as $name) {
            if (!in_array($name, self::$seen, true)) {
                self::$seen[] = $name;
            }
            $dir = CONTENT_DIR . '/collections/' . $name;
            if (is_dir($dir)) {
                $this->removeTree($dir);
            }
            \gestalt\Collection::clearCache($name);
        }
        $this->created = [];
        cache()->forget('collections:list');
    }

    /** Track a created collection and hand back its name. */
    private function created(string $name): string
    {
        $this->created[] = $name;
        return $name;
    }

    private function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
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
        $name = $this->created('cli-made-' . substr(md5((string) mt_rand()), 0, 6));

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
        $name = $this->created('cli-dup-' . substr(md5((string) mt_rand()), 0, 6));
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
        $name = $this->created('cli-entry-' . substr(md5((string) mt_rand()), 0, 6));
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
        $name = $this->created('cli-notitle-' . substr(md5((string) mt_rand()), 0, 6));
        $this->runCli('make:collection', '--name=' . $name);

        [$exit, , $err] = $this->runCli('make:entry', $name);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--title', $err);
    }

    /**
     * Standing pin (QUALITY-70, root 1): the class leaves the scratch content
     * as it found it. Declared last, so it runs after every creation and its
     * tearDown — if the cleanup above ever goes missing, the created
     * collections are still sitting in the scratch content and this reddens.
     * The reversed-order export child (the measured victim) runs classes in
     * exactly this shape: creation first, inventory second.
     */
    public function testCreatedCollectionsLeaveNoTraceInScratchContent(): void
    {
        $this->assertNotEmpty(self::$seen, 'the earlier tests must have created something to clean up');

        foreach (self::$seen as $name) {
            $this->assertDirectoryDoesNotExist(
                CONTENT_DIR . '/collections/' . $name,
                "collection {$name} is still in the scratch content — the next class sees it"
            );
            $this->assertNull(
                \gestalt\Collection::findByName($name),
                "collection {$name} still resolves through the shipped model"
            );
        }
    }
}
