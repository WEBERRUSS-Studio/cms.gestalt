<?php

declare(strict_types=1);

namespace gestalt\CLI;

/**
 * restore — the documented drill, turned into a checked act.
 *
 * bin/backup.sh's header says "run it, do not read about it"; this command
 * is the run. The archive is LISTED first (tar -tzf): an operator sees what
 * would land before anything lands. Extraction is destructive — it writes
 * over the install — so it requires the explicit `--yes` flag, and a plain
 * invocation never writes. `--into` names the target directory (defaults to
 * this installation); it exists for drills at a scratch path, which is
 * exactly how the restore was meant to be rehearsed all along.
 */
class RestoreCommand extends Command
{
    public function getName(): string
    {
        return 'restore';
    }

    public function getDescription(): string
    {
        return 'Verify a backup archive (--archive=); extract it only with --yes [--into=]';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);
        $archive = self::flag($flags, 'archive');
        $into = self::flag($flags, 'into') ?: BASE_PATH;

        if ($archive === '' || !is_file($archive)) {
            $console->error("Archive not found: '$archive' (restore --archive=path/to/daily/gestalt-YYYY-MM-DD.tar.gz).");
            return 1;
        }
        if (!is_dir($into)) {
            $console->error("Target directory not found: '$into'.");
            return 1;
        }

        $listing = [];
        $status = 0;
        exec('tar -tzf ' . escapeshellarg($archive) . ' 2>&1', $listing, $status);
        if ($status !== 0) {
            $console->error('The archive cannot be read: ' . implode(' ', array_slice($listing, 0, 3)));
            return 1;
        }

        $console->info('Archive contents (' . count($listing) . ' entries):');
        foreach (array_slice($listing, 0, 10) as $entry) {
            $console->info('  ' . $entry);
        }
        if (count($listing) > 10) {
            $console->info('  … ' . (count($listing) - 10) . ' more');
        }

        if (($flags['yes'] ?? false) !== true) {
            $console->error('Nothing was written. This extracts over the install — confirm with --yes, or rehearse with --into=a/scratch/directory first.');
            return 1;
        }

        $extracted = [];
        $status = 0;
        exec('tar -xzf ' . escapeshellarg($archive) . ' -C ' . escapeshellarg($into) . ' 2>&1', $extracted, $status);
        if ($status !== 0) {
            $console->error('Extraction failed: ' . implode(' ', array_slice($extracted, 0, 3)));
            return 1;
        }

        $console->info('Extracted ' . count($listing) . ' entries into ' . $into . '.');
        return 0;
    }
}
