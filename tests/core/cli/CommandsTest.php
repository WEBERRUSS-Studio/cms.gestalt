<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Command;
use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * CLI command registry.
 */
final class CommandsTest extends TestCase
{
    public function testAnUnregisteredNameResolvesToNull(): void
    {
        $this->assertNull((new Commands())->get('nope'));
    }

    public function testNamesAreListedSortedAndUnique(): void
    {
        $commands = new Commands();
        $commands->register(new StubCommand('beta'));
        $commands->register(new StubCommand('alpha'));

        $this->assertSame(['alpha', 'beta'], $commands->names());
    }

    public function testRegisteringTheSameNameAgainReplacesIt(): void
    {
        $commands = new Commands();
        $replacement = new StubCommand('tool');

        $commands->register(new StubCommand('tool'));
        $commands->register($replacement);

        $this->assertSame($replacement, $commands->get('tool'));
        $this->assertSame(['tool'], $commands->names());
    }
}

class StubCommand extends Command
{
    public function __construct(private string $name)
    {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): string
    {
        return 'stub';
    }

    public function execute(array $args, Console $console): int
    {
        return 0;
    }
}
