<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Log;
use gestalt\ManagedMode;

/**
 * managed:on — the switch (Decision 0060, E1/E5).
 *
 * The flag file is written atomically (temp + rename through
 * atomicFilePutContents) and the act is logged. No confirm: the act is the
 * operator's own, it is reversible with managed:off, and shell access is the
 * gate (EXTUX E5 — no password prompt). The file is written only here: the
 * panel has no path to it (pinned by ManagedModeTest).
 */
class ManagedOnCommand extends Command
{
    public function getName(): string
    {
        return 'managed:on';
    }

    public function getDescription(): string
    {
        return 'Turn managed mode on (writes site/managed.php atomically)';
    }

    public function execute(array $args, Console $console): int
    {
        self::parse($args);

        $file = ManagedMode::flagFile();

        if (ManagedMode::enabled()) {
            $console->info('Managed mode is already on.');
            return 0;
        }

        $contents = "<?php\n"
            . "// Managed-mode flag (Decision 0060) — written by cli/gestalt managed:on.\n"
            . "// Its existence turns managed mode on; managed:off removes the file.\n"
            . "return true;\n";

        if (atomicFilePutContents($file, $contents) === false) {
            $console->error("Could not write {$file} — check the site/ directory is writable.");
            return 1;
        }

        Log::info('Managed mode enabled', ['flag' => $file]);
        $console->info("Managed mode: ON — {$file} written.");
        $console->info('The panel now refuses structure acts; the operator channel is this CLI.');

        return 0;
    }
}
