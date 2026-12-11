<?php

declare(strict_types=1);

namespace gestalt\CLI;

/**
 * The command registry: name → command.
 *
 * Registration is last-wins on purpose — the entry point owns the set, and
 * a second registration of a name replaces it rather than shadowing it.
 */
class Commands
{
    /** @var array<string, Command> */
    private array $commands = [];

    public function register(Command $command): void
    {
        $this->commands[$command->getName()] = $command;
    }

    public function get(string $name): ?Command
    {
        return $this->commands[$name] ?? null;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = array_keys($this->commands);
        sort($names);
        return $names;
    }
}
