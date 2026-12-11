<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Command;
use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * CLI console mechanics.
 *
 * Pins the contract the row's risk table names: unknown commands answer,
 * never fatal (row severity High: "Error-Handling in CLI unvollständig"),
 * every command runs inside a catch-all (Iron Loop), help and version work
 * without a command, and interactive questions refuse in a non-interactive
 * run (the CI row) instead of hanging.
 */
final class ConsoleTest extends TestCase
{
    /** @var resource */
    private $out;
    /** @var resource */
    private $err;

    protected function setUp(): void
    {
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
    }

    private function streamText($stream): string
    {
        rewind($stream);
        return (string) stream_get_contents($stream);
    }

    private function console(Commands $commands): Console
    {
        return new Console($commands, $this->out, $this->err);
    }

    public function testRunDispatchesTheNamedCommandWithTheRemainingArgs(): void
    {
        $commands = new Commands();
        $commands->register(new RecordingCommand());

        $exit = $this->console($commands)->run(['gestalt', 'record', 'alpha', '--flag=1']);

        $this->assertSame(0, $exit);
        $this->assertSame(
            "recorded:alpha|--flag=1\n",
            $this->streamText($this->out)
        );
    }

    public function testTheCommandExitCodeIsPropagated(): void
    {
        $commands = new Commands();
        $commands->register(new FailingCommand());

        $exit = $this->console($commands)->run(['gestalt', 'fail']);

        $this->assertSame(3, $exit);
    }

    public function testAnUnknownCommandIsNamedAndListedNotFatal(): void
    {
        $commands = new Commands();
        $commands->register(new RecordingCommand());

        $exit = $this->console($commands)->run(['gestalt', 'nope']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString("Command 'nope' not found", $this->streamText($this->err));
        $this->assertStringContainsString('record', $this->streamText($this->err));
    }

    public function testNoArgumentsPrintsUsageWithVersionAndExitsClean(): void
    {
        $commands = new Commands();
        $commands->register(new RecordingCommand());

        $exit = $this->console($commands)->run(['gestalt']);

        $this->assertSame(0, $exit);
        $out = $this->streamText($this->out);
        $this->assertStringContainsString(GESTALT_VERSION, $out);
        $this->assertStringContainsString('record', $out);
        $this->assertStringContainsString('Usage:', $out);
    }

    public function testHelpFlagBehavesLikeNoArguments(): void
    {
        $commands = new Commands();
        $commands->register(new RecordingCommand());

        $exit = $this->console($commands)->run(['gestalt', '--help']);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('record', $this->streamText($this->out));
    }

    public function testAThrowingCommandIsContainedByTheConsole(): void
    {
        $commands = new Commands();
        $commands->register(new ThrowingCommand());

        $exit = $this->console($commands)->run(['gestalt', 'boom']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('boom exploded', $this->streamText($this->err));
    }

    public function testAskRefusesInsteadOfBlockingOnNonInteractiveInput(): void
    {
        // phpunit's stdin is a pipe, never a tty — this is exactly the CI
        // case the row's risk table names. The command must get null back
        // and answer with a flag, not wait forever for a terminal.
        $commands = new Commands();
        $console = $this->console($commands);

        $this->assertNull($console->ask('Collection name:'));
    }
}

class RecordingCommand extends Command
{
    public function getName(): string
    {
        return 'record';
    }

    public function getDescription(): string
    {
        return 'Record the args it received';
    }

    public function execute(array $args, Console $console): int
    {
        $console->info('recorded:' . implode('|', $args));
        return 0;
    }
}

class FailingCommand extends Command
{
    public function getName(): string
    {
        return 'fail';
    }

    public function getDescription(): string
    {
        return 'Exit with 3';
    }

    public function execute(array $args, Console $console): int
    {
        return 3;
    }
}

class ThrowingCommand extends Command
{
    public function getName(): string
    {
        return 'boom';
    }

    public function getDescription(): string
    {
        return 'Throw on purpose';
    }

    public function execute(array $args, Console $console): int
    {
        throw new \RuntimeException('boom exploded');
    }
}
