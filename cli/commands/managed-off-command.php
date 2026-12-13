<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Log;
use gestalt\ManagedMode;

/**
 * managed:off — the switch back (Decision 0060, E1/E5).
 *
 * Removal of the flag file; idempotent (off is off), and the act is logged.
 * The mode is an accident guard: turning it off is the operator's reversible
 * choice, logged like every other act on the channel.
 */
class ManagedOffCommand extends Command
{
    public function getName(): string
    {
        return 'managed:off';
    }

    public function getDescription(): string
    {
        return 'Turn managed mode off (removes site/managed.php)';
    }

    public function execute(array $args, Console $console): int
    {
        self::parse($args);

        $file = ManagedMode::flagFile();

        if (!is_file($file)) {
            $console->info('Managed mode is already off.');
            return 0;
        }

        if (!@unlink($file)) {
            $console->error("Could not remove {$file} — check the site/ directory is writable.");
            return 1;
        }

        Log::info('Managed mode disabled', ['flag' => $file]);
        $console->info("Managed mode: off — {$file} removed.");

        return 0;
    }
}
