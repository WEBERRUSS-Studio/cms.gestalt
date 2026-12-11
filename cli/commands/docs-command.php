<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\BlueprintDocs;
use gestalt\Collection;

/**
 * docs — the CLI door for blueprint documentation (v1.3 TASK-15).
 *
 * Default output is STDOUT: pipeable, CI-safe, and it keeps the command
 * from writing anywhere unprompted — the sketch defaulted to a hard-coded
 * `.agents/docs/` path, which is a directory of one repository, not a
 * product location. `--out=` is the explicit write. The rendering itself
 * rides BlueprintDocs (content module), so the file the CLI writes and the
 * markdown the API returns are the same bytes.
 */
class DocsCommand extends Command
{
    public function getName(): string
    {
        return 'docs';
    }

    public function getDescription(): string
    {
        return 'Render blueprint documentation to stdout (--out=FILE writes it)';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);
        $target = self::flag($flags, 'out');

        try {
            $markdown = BlueprintDocs::render(Collection::all());

            if ($target === '') {
                $console->info($markdown);
                return 0;
            }

            // atomicFilePutContents creates missing parent directories —
            // measured during the mutation pass, so no second mkdir
            // mechanism lives here (the mutation of one was unobservable).
            if (!atomicFilePutContents($target, $markdown)) {
                $console->error("Failed to write '$target'. Check file permissions.");
                return 1;
            }

            $console->info("Blueprint documentation written to $target.");
            return 0;
        } catch (\Throwable $error) {
            $console->error('Failed to render the documentation: ' . $error->getMessage());
            return 1;
        }
    }
}
