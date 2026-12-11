<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Log;

/**
 * The CLI console: argv in, exit code out.
 *
 * Three contracts, all measured by ConsoleTest. (1) A throwing command is
 * contained — the row's risk table names incomplete CLI error handling as
 * High, and the Iron Loop applies here too: the exception is logged, the
 * message reaches stderr, the process exits 1. (2) Usage and version answer
 * without a command. (3) `ask()` refuses on a pipe instead of blocking —
 * the CI case: a prompt waiting for a terminal that will never type hangs
 * the job, so commands carry flags and get null back here to demand them.
 */
class Console
{
    /** @var resource */
    private $stdout;
    /** @var resource */
    private $stderr;
    /** @var resource */
    private $stdin;

    /**
     * @param resource|null $stdout
     * @param resource|null $stderr
     */
    public function __construct(private Commands $commands, $stdout = null, $stderr = null)
    {
        $this->stdout = $stdout ?? STDOUT;
        $this->stderr = $stderr ?? STDERR;
        $this->stdin = defined('STDIN') ? STDIN : (fopen('php://stdin', 'r') ?: $this->stderr);
    }

    /**
     * @param list<string>|null $argv Defaults to the real process arguments.
     */
    public function run(?array $argv = null): int
    {
        $argv = $argv ?? ($_SERVER['argv'] ?? []);
        $script = basename((string) ($argv[0] ?? 'gestalt'));
        $name = $argv[1] ?? null;

        if ($name === null || in_array($name, ['help', '--help', '-h'], true)) {
            $this->usage($script);
            return 0;
        }

        if ($name === '--version') {
            $this->info(\GESTALT_VERSION);
            return 0;
        }

        $command = $this->commands->get($name);
        if ($command === null) {
            $this->error("Command '$name' not found.");
            $this->commandList($this->stderr);
            $this->error('');
            $this->error("Usage: {$script} <command> [options] — run '{$script} help' for the list.");
            return 1;
        }

        try {
            return $command->execute(array_slice($argv, 2), $this);
        } catch (\Throwable $error) {
            Log::error('CLI command failed', ['command' => $name, 'error' => $error->getMessage()]);
            $this->error("Command '$name' failed: " . $error->getMessage());
            return 1;
        }
    }

    public function info(string $message): void
    {
        fwrite($this->stdout, $message . PHP_EOL);
    }

    public function error(string $message): void
    {
        fwrite($this->stderr, $message . PHP_EOL);
    }

    /**
     * Ask only where a human is typing; a pipe gets null and the calling
     * command must answer with a flag instead.
     */
    public function ask(string $prompt): ?string
    {
        fwrite($this->stdout, $prompt . ' ');
        if (!stream_isatty($this->stdin)) {
            return null;
        }
        $line = fgets($this->stdin);
        if ($line === false) {
            return null;
        }
        $line = trim($line);
        return $line === '' ? null : $line;
    }

    private function usage(string $script): void
    {
        $this->info('cms.gestalt ' . \GESTALT_VERSION . ' — command line');
        $this->info('');
        $this->commandList($this->stdout);
        $this->info('');
        $this->info("Usage: {$script} <command> [options]");
        $this->info('Help: ' . $script . ' help | Version: ' . $script . ' --version');
    }

    /**
     * @param resource $stream
     */
    private function commandList($stream): void
    {
        foreach ($this->commands->names() as $name) {
            fwrite($stream, sprintf("  %-20s %s\n", $name, (string) $this->commands->get($name)?->getDescription()));
        }
    }
}
