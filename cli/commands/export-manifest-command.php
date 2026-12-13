<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ExportManifestBuilder;

/**
 * export:manifest — the exit manifest door (EXIT-02, Decision 0061).
 *
 * `export:manifest --out=DIR`
 * The door only assembles — the builder (ExportManifestBuilder) does the
 * work: the manifest rides the content module's own discovery, secret-free
 * by construction, and lands as DIR/manifest.json. The refusals carry the
 * import door's pattern: validate before the first write, a refusal exits 1
 * with the reason, the Iron Loop holds a failure as an error, never a stack
 * trace.
 *
 * --out is mandatory: the manifest is an export artefact, and an export
 * without a destination is the accident this door refuses. The directory is
 * created when missing — the export tree's root belongs to the operator's
 * choice, never to the installation's.
 */
class ExportManifestCommand extends Command
{
    public function getName(): string
    {
        return 'export:manifest';
    }

    public function getDescription(): string
    {
        return 'Write the exit manifest (manifest.json) of the live installation — export:manifest --out=DIR';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        if ($positional !== []) {
            $console->error('export:manifest takes no arguments — options: --out=DIR.');

            return 1;
        }

        $out = self::flag($flags, 'out');
        if ($out === '') {
            $console->error('export:manifest needs --out=DIR — the manifest is an export artefact; without a destination there is nothing to write.');

            return 1;
        }

        if (!is_dir($out) && !@mkdir($out, 0777, true) && !is_dir($out)) {
            $console->error("Output directory could not be created: {$out}");

            return 1;
        }

        $manifest = ExportManifestBuilder::build();
        $written = @file_put_contents($out . '/manifest.json', ExportManifestBuilder::toJson($manifest));
        if ($written === false) {
            $console->error("manifest.json could not be written into: {$out}");

            return 1;
        }

        $console->info(sprintf(
            'manifest.json written — %d routes, %d collections, %d media files, format %s %s.',
            count($manifest['routes']),
            count($manifest['collections']),
            count($manifest['media']),
            $manifest['format'],
            $manifest['format_version'],
        ));

        return 0;
    }
}
