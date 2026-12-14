<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ExportVerifier;
use gestalt\ExtensionManager;

/**
 * export:verify — the export's reconciliation door (EXIT-04, Decision 0061).
 *
 * `export:verify --dir=DIR [--live]` proves an existing export is what its
 * manifest claims: every route file present, every media file matching its
 * sha256 and size, every internal link resolving inside the export, and (with
 * --live) the counts reconciling against a fresh inventory. A green verify is
 * the licence to freeze a customer site; a red one names the divergence.
 *
 * The door only assembles — the checks live in ExportVerifier (the content
 * module's own exports home, beside the builder), one probe list each, and
 * the doctor's discipline holds: a check that cannot run is a failure, never
 * a silent pass. `doctor` stays the installation preflight; this is the
 * artefact preflight — one probe list each, no shared second truth.
 *
 * --live is opt-in: the artefact checks (routes, media, links) answer "is this
 * export well-formed"; the live reconciliation answers "is it still current
 * with the installation". The heavier check is the operator's to ask for.
 */
class ExportVerifyCommand extends Command
{
    public function __construct(
        private readonly ?string $uploadsDir = null,
        private readonly ?ExtensionManager $manager = null,
    )
    {
    }

    public function getName(): string
    {
        return 'export:verify';
    }

    public function getDescription(): string
    {
        return 'Prove an export matches its manifest — export:verify --dir=DIR [--live]';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        if ($positional !== []) {
            $console->error('export:verify takes no arguments — options: --dir=DIR, --live.');

            return 1;
        }

        $dir = self::flag($flags, 'dir');
        if ($dir === '') {
            $console->error('export:verify needs --dir=DIR — the export to verify; without a target there is nothing to reconcile.');

            return 1;
        }
        if (!is_dir($dir)) {
            $console->error('The export directory does not exist: ' . $dir);

            return 1;
        }

        $live = ($flags['live'] ?? false) === true || ($flags['live'] ?? '') === 'true';

        $verifier = new ExportVerifier($this->uploadsDir, $this->manager);
        $verifier->load($dir);

        $console->info('export:verify — ' . $dir);
        $manifest = $verifier->manifest();
        if ($manifest === null) {
            $console->error('FAIL — verify: ' . (string) $verifier->manifestError());

            return 1;
        }

        $console->info(sprintf(
            'manifest: %d routes, %d media entries, %d collections, profile %s',
            count($manifest['routes'] ?? []),
            count($manifest['media'] ?? []),
            count($manifest['collections'] ?? []),
            (string) ($manifest['profile'] ?? '?')
        ));
        $console->info('');

        $checks = [$verifier->checkRoutes(), $verifier->checkMedia(), $verifier->checkLinks()];
        $checks[] = $this->live($verifier, $live);

        return $this->report($checks, $console);
    }

    /**
     * @return array{ok: bool, lines: list<string>}
     */
    private function live(ExportVerifier $verifier, bool $live): array
    {
        if ($live) {
            return $verifier->checkLive();
        }

        return ['ok' => true, 'lines' => ['live    : skipped — pass --live to reconcile against the live installation']];
    }

    /**
     * @param list<array{ok: bool, lines: list<string>}> $checks
     */
    private function report(array $checks, Console $console): int
    {
        $ok = true;
        foreach ($checks as $result) {
            foreach ($result['lines'] as $line) {
                $console->info($line);
            }
            $ok = $result['ok'] && $ok;
        }

        $console->info('');
        $console->info($ok
            ? 'OK — verify: every check answered, none failed'
            : 'FAIL — verify: at least one check failed (named above)');

        return $ok ? 0 : 1;
    }
}