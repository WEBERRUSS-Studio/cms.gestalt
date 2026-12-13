<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ManagedMode;

/**
 * managed:status — the mode's one-line truth (Decision 0060, E5).
 *
 * The operator channel answers the question the panel can no longer act on:
 * is the installation managed, where does the flag live, and what does the
 * mode mean while it is on? Read-only; exit 0 either way.
 */
class ManagedStatusCommand extends Command
{
    public function getName(): string
    {
        return 'managed:status';
    }

    public function getDescription(): string
    {
        return 'Show managed mode (on/off, flag path, effect summary)';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);

        $file = ManagedMode::flagFile();

        // --json: the shape for harnesses and automation (OPR-05). The
        // human one-liner below stays the default.
        if (isset($flags['json'])) {
            $state = ManagedMode::state();
            $console->info(json_encode([
                'managed' => $state === 'on',
                'state' => $state,
                'flag_file' => $file,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return 0;
        }

        if (ManagedMode::enabled()) {
            $console->info("Managed mode: ON — {$file} present.");
            $console->info('Structure acts through the panel are refused (blueprint writes, collection');
            $console->info('structure, update mutations); content stays free. The operator channel is');
            $console->info('this CLI: managed:status|on|off, blueprint:show|validate|set, collection:delete.');
        } else {
            $console->info("Managed mode: off — {$file} absent.");
            $console->info('managed:on writes the flag; the panel then refuses structure acts.');
        }

        return 0;
    }
}
