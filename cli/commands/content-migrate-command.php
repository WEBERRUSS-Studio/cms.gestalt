<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ContentMigrator;

/**
 * content:migrate — the migration door (FORMAT-03, Decision 0050 plan § 4).
 *
 * `content:migrate [--dry-run] [--dir=]`
 * The door only assembles — the converter (ContentMigrator) does the work:
 * one report line per file, a summary after. The import door's pattern
 * holds: validate before the first write, a refusal exits 1 carrying the
 * reason. A failed migration is an error line and exit 1 — the Iron Loop
 * holds it, never a stack trace.
 *
 * --dir defaults to CONTENT_DIR: the installation's own content. The
 * FORMAT-06 window on every host is: backup → dry-run → migrate → verify.
 */
class ContentMigrateCommand extends Command
{
    public function getName(): string
    {
        return 'content:migrate';
    }

    public function getDescription(): string
    {
        return 'Migrate === content files to YAML frontmatter (content:migrate [--dry-run] [--dir=])';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        if ($positional !== []) {
            $console->error('content:migrate takes no arguments — options: --dry-run, --dir=.');

            return 1;
        }

        $dir = self::flag($flags, 'dir');
        if ($dir === '') {
            $dir = defined('CONTENT_DIR') ? CONTENT_DIR : BASE_PATH . '/content';
        }
        if (!is_dir($dir)) {
            $console->error("Content directory not found: {$dir}");

            return 1;
        }

        $dryRun = !empty($flags['dry-run']) && $flags['dry-run'] !== 'false';
        $report = ContentMigrator::migrateDirectory($dir, $dryRun);

        $counts = [];
        foreach ($report as $line) {
            $console->info(sprintf('  %s: %s', $line['file'], $line['action']));
            $counts[$line['action']] = ($counts[$line['action']] ?? 0) + 1;
        }

        $summary = $dryRun
            ? sprintf('content:migrate (dry-run): %d planned, %d skipped.', $counts['planned'] ?? 0, $counts['skipped'] ?? 0)
            : sprintf(
                'content:migrate: %d migrated, %d skipped%s.',
                $counts['migrated'] ?? 0,
                $counts['skipped'] ?? 0,
                ($counts['failed'] ?? 0) > 0 ? sprintf(', %d failed', $counts['failed']) : ''
            );
        $console->info($summary);

        return ($counts['failed'] ?? 0) > 0 ? 1 : 0;
    }
}
