<?php

declare(strict_types=1);

namespace gestalt\CLI;

/**
 * One CLI command: a name, a one-line description, an exit code.
 *
 * The exit code is the answer a script around the CLI reads — 0 is success
 * and every refusal or failure is non-zero. Flag/argument parsing is shared
 * here so every command sees the same shape.
 */
abstract class Command
{
    abstract public function getName(): string;

    abstract public function getDescription(): string;

    /**
     * @param list<string> $args Arguments after the command name.
     * @return int Process exit code.
     */
    abstract public function execute(array $args, Console $console): int;

    /**
     * Split the bare words from `--key=value` flags (a bare `--key` is true).
     *
     * @param list<string> $args
     * @return array{0: list<string>, 1: array<string, string|true>}
     */
    protected static function parse(array $args): array
    {
        $flags = [];
        $positional = [];

        foreach ($args as $arg) {
            if (str_starts_with($arg, '--')) {
                $body = substr($arg, 2);
                $eq = strpos($body, '=');
                if ($eq === false) {
                    $flags[$body] = true;
                } else {
                    $flags[substr($body, 0, $eq)] = substr($body, $eq + 1);
                }
            } else {
                $positional[] = $arg;
            }
        }

        return [$positional, $flags];
    }

    /**
     * Value of a flag as string, '' when absent.
     *
     * @param array<string, string|true> $flags
     */
    protected static function flag(array $flags, string $name): string
    {
        $value = $flags[$name] ?? '';
        return is_string($value) ? $value : '';
    }
}
