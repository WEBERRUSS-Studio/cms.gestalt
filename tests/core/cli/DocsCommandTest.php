<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\Collection;
use PHPUnit\Framework\TestCase;

/**
 * The `docs` door (v1.3 TASK-15) — the CLI renders the blueprint docs.
 *
 * Default is STDOUT (pipeable, CI-safe): the sketch wrote into a hard-coded
 * `.agents/docs/` path by default, which is a private directory of this
 * repository, not a product location. `--out=` is the explicit write, and
 * the written bytes must equal the printed ones — one generator, one
 * output, no door-specific template.
 */
final class DocsCommandTest extends TestCase
{
    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    private string $slug = '';

    protected function setUp(): void
    {
        // The command classes live next to the entry point (cli/commands/)
        // and load through the same bootstrap the binary uses.
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
        $this->slug = 'cli-docs-' . substr(md5(uniqid('', true)), 0, 6);

        $collection = new Collection($this->slug);
        $collection->setConfig(['name' => 'Cli Docs Probe', 'template' => $this->slug]);
        $collection->createDirectory();
        $collection->saveBlueprint(['fields' => [
            'headline' => ['type' => 'text', 'label' => 'Headline', 'required' => true],
        ]]);
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        exec('rm -rf ' . escapeshellarg(CONTENT_COLLECTIONS_DIR . '/' . $this->slug));
    }

    private function runCli(string ...$args): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\DocsCommand());
        $exit = (new Console($commands, $this->out, $this->err))
            ->run(array_merge(['gestalt', 'docs'], $args));
        rewind($this->out);
        rewind($this->err);
        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    public function testDocsPrintsTheBlueprintsToStdout(): void
    {
        [$exit, $out] = $this->runCli();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('## Cli Docs Probe', $out);
        $this->assertStringContainsString('| `headline` | text |', $out);
    }

    public function testTheOutFlagWritesExactlyWhatStdoutPrints(): void
    {
        [, $printed] = $this->runCli();

        $target = TESTS_DIR . '/tmp/docs-out/' . $this->slug . '.md';
        [$exit, $writtenOut, $err] = $this->runCli('--out=' . $target);

        $this->assertSame(0, $exit, $err);
        $this->assertFileExists($target, 'the missing directory is created like the command promises');
        $this->assertStringContainsString($this->slug, $writtenOut);
        // Console::info ends its line — modulo that trailing newline, the
        // stdout render and the written file are the same bytes.
        $this->assertSame(rtrim($printed), rtrim((string) file_get_contents($target)));

        exec('rm -rf ' . escapeshellarg(TESTS_DIR . '/tmp/docs-out'));
    }
}
