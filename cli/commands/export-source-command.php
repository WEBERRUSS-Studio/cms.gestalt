<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ExportManifestBuilder;
use gestalt\SourceBundle;

/**
 * export:source — the master bundle door (EXIT-06, Decision 0061).
 *
 * `export:source [--out=FILE.zip] [--max-mb=N]` packs everything needed to
 * re-instantiate the site elsewhere — content, the site templates and design,
 * the manifest, and the media the manifest inventories — minus secrets. The
 * bundle is the customer's master copy; the static export is its rendered
 * output.
 *
 * The door only assembles — the allowlist, the denylist and the writer live in
 * SourceBundle (the content module's own exports home, beside the builder).
 * The report (file count, total bytes, the exclusions the denylist applied,
 * named) prints before the write, and a bundle over the --max-mb ceiling
 * refuses by name rather than writing.
 */
class ExportSourceCommand extends Command
{
    /**
     * @param string $contentDir the content root — the exempt bootstrap hands
     *        it the install's CONTENT_DIR, so this door spells no storage
     *        constant (the baseline's rule: new features add no line).
     */
    public function __construct(private readonly string $contentDir, private readonly ?string $uploadsDir = null)
    {
    }

    public function getName(): string
    {
        return 'export:source';
    }

    public function getDescription(): string
    {
        return 'Pack the source master bundle — export:source [--out=FILE.zip] [--max-mb=N]';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        if ($positional !== []) {
            $console->error('export:source takes no arguments — options: --out=FILE.zip, --max-mb=N.');

            return 1;
        }

        $maxMb = self::flag($flags, 'max-mb');
        $maxBytes = null;
        if ($maxMb !== '') {
            if (!preg_match('/^\d+(?:\.\d+)?$/', $maxMb) || (float) $maxMb == 0.0) {
                $console->error('export:source --max-mb needs a positive number of megabytes, got: ' . $maxMb);

                return 1;
            }
            $maxBytes = (int) round(((float) $maxMb) * 1048576);
        }

        $out = self::flag($flags, 'out');
        $out = $out === '' ? 'source-bundle.zip' : $out;

        $console->info('export:source — ' . BASE_PATH);

        $options = $this->uploadsDir !== null ? ['uploadsDir' => $this->uploadsDir] : [];
        $manifest = ExportManifestBuilder::build($options);
        $console->info(sprintf(
            'manifest: %d routes, %d media entries, %d collections',
            count($manifest['routes'] ?? []),
            count($manifest['media'] ?? []),
            count($manifest['collections'] ?? [])
        ));

        $bundle = new SourceBundle($this->contentDir, BASE_PATH, $this->uploadsDir);
        $plan = $bundle->plan($manifest);
        $this->report($plan, $console);

        if ($maxBytes !== null && $plan['bytes'] > $maxBytes) {
            $console->error(sprintf(
                'FAIL — source: the bundle is %s, over the --max-mb ceiling (%d bytes). Refusing to write.',
                self::bytes($plan['bytes']),
                $maxBytes
            ));

            return 1;
        }

        try {
            $bundle->write($out, $plan);
        } catch (\RuntimeException $e) {
            $console->error('FAIL — source: ' . $e->getMessage());

            return 1;
        }

        $console->info('');
        $console->info(sprintf('OK — source: bundle written to %s (%d files, %s)', $out, count($plan['files']), self::bytes($plan['bytes'])));

        return 0;
    }

    /**
     * @param array{files: list<mixed>, bytes: int, exclusions: list<string>} $plan
     */
    private function report(array $plan, Console $console): void
    {
        $console->info(sprintf('bundle: %d files, %s (%d bytes)', count($plan['files']), self::bytes($plan['bytes']), $plan['bytes']));
        if ($plan['exclusions'] === []) {
            $console->info('exclusions applied: none — nothing on the denylist was present');
        } else {
            $console->info('exclusions applied:');
            foreach ($plan['exclusions'] as $exclusion) {
                $console->info('  - ' . $exclusion);
            }
        }
    }

    private static function bytes(int $bytes): string
    {
        return number_format($bytes) . ' bytes (' . round($bytes / 1048576, 2) . ' MB)';
    }
}
