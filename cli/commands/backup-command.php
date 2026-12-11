<?php

declare(strict_types=1);

namespace gestalt\CLI;

/**
 * backup — a door, not a second policy.
 *
 * The product has one backup implementation: `bin/backup.sh` (content +
 * uploads + live state, lock/cache exclusions, daily/weekly rotation,
 * optional off-site remote — pinned by BackupScriptTest). Growing a PHP
 * archiver next to it would be the classic two-mechanisms failure; this
 * command runs the shipped script and keeps its exit code.
 *
 * GESTALT_BACKUP_APP_DIR defaults to THIS installation explicitly: the
 * script's own default is the directory above itself, and O8 measured that
 * running from a fresh checkout silently produced a partial backup that
 * reported "ok".
 */
class BackupCommand extends Command
{
    public function getName(): string
    {
        return 'backup';
    }

    public function getDescription(): string
    {
        return 'Create a content backup (runs bin/backup.sh <target-dir>)';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        $target = (string) ($positional[0] ?? self::flag($flags, 'target'));

        if ($target === '') {
            $console->error('Missing target directory (backup /var/backups/gestalt). See bin/backup.sh for rotation and off-site options.');
            return 1;
        }

        $script = BASE_PATH . '/bin/backup.sh';
        if (!is_file($script)) {
            $console->error('The backup script is missing at bin/backup.sh — the install is incomplete.');
            return 1;
        }

        // The script inherits this process's environment (GESTALT_BACKUP_*
        // configuration included); only its app-dir default is pinned, so a
        // checkout run cannot silently produce a partial backup (O8).
        $prefix = getenv('GESTALT_BACKUP_APP_DIR') === false
            ? 'GESTALT_BACKUP_APP_DIR=' . escapeshellarg(BASE_PATH) . ' '
            : '';
        $command = $prefix . 'bash ' . escapeshellarg($script) . ' ' . escapeshellarg($target);
        $lines = [];
        $status = 0;
        exec($command . ' 2>&1', $lines, $status);
        foreach ($lines as $line) {
            $console->info((string) $line);
        }

        return $status === 0 ? 0 : 1;
    }
}
