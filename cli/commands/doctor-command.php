<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Collection;
use gestalt\ExtensionManager;
use gestalt\ManagedMode;

/**
 * doctor — the deployment preflight as a door (QUALITY-48).
 *
 * The checks live in DoctorChecks (core/cli/); this command assembles them,
 * answers every one by name, and turns the set into an exit code. The probe
 * half follows the backup command's pattern: with --url it runs the shipped
 * `bin/check-public-paths.sh` and keeps its exit code and its words — one
 * probe list, one source, no copy in PHP (a second list is QUALITY-37's
 * drift class). A dead or unservable base URL is a failure, never a vacuous
 * pass — that rule is the script's own, and this door keeps it.
 */
class DoctorCommand extends Command
{
    public function getName(): string
    {
        return 'doctor';
    }

    public function getDescription(): string
    {
        return 'Preflight the install: PHP floor, extensions, writable directories, site config, deny rules';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        $root = (string) ($flags['root'] ?? BASE_PATH);
        if (!is_dir($root)) {
            $console->error('The install root does not exist: ' . $root);
            return 1;
        }
        $url = isset($flags['url']) && $flags['url'] !== true ? (string) $flags['url'] : '';

        $console->info('cms.gestalt doctor — deployment preflight');
        $console->info('root: ' . $root);
        $console->info('');

        $ok = true;
        foreach (self::installChecks($root) as $result) {
            $ok = self::report($result, $console) && $ok;
        }

        // The cron leg (OPR-08): the scheduled-publishing door answers by
        // name too — a dead scheduler left entries waiting forever and
        // nothing detected it (the runbook admitted the dependency, the
        // preflight now watches it).
        $ok = self::report(self::scheduledLegCheck(), $console) && $ok;

        // --expect-managed (OPR-05): the expectation is the caller's, not a
        // marker in the install — a marker would be a second source of truth
        // that can drift from the flag, and travels with a copied install.
        // The check reads the flag at its one address (ManagedMode::state).
        if (isset($flags['expect-managed'])) {
            $state = ManagedMode::state();
            $result = $state === 'on'
                ? ['ok' => true, 'lines' => ['OK — managed mode is on (' . ManagedMode::flagFile() . ')']]
                : ['ok' => false, 'lines' => ['FAIL — expected managed mode, but the flag ('
                    . ManagedMode::flagFile() . ') reads ' . $state
                    . ' — this install runs UNMANAGED (structure acts are open to the panel)']];
            $ok = self::report($result, $console) && $ok;
        }

        $console->info('');
        $console->info('Deny rules:');
        if ($url !== '') {
            $ok = $this->probe($root, $url, $console) && $ok;
        } else {
            $ok = self::report(DoctorChecks::shippedConfigs($root), $console) && $ok;
        }

        $console->info('');
        $console->info(
            $ok
                ? 'OK — doctor: every check answered, none failed'
                : 'FAIL — doctor: at least one check failed (named above)'
        );

        return $ok ? 0 : 1;
    }

    /**
     * The install-level checks, in a fixed order so the answer is stable.
     *
     * @return list<array{ok: bool, lines: list<string>}>
     */
    private static function installChecks(string $root): array
    {
        return [
            DoctorChecks::phpFloor($root),
            DoctorChecks::mbstring(),
            DoctorChecks::gd(),
            DoctorChecks::zipExtension(),
        DoctorChecks::assetVariants($root),
            DoctorChecks::writableDirs($root),
            DoctorChecks::curlExtension(self::webhooksActive()),
            DoctorChecks::siteConfig($root),
            DoctorChecks::trustedProxies($root),
            DoctorChecks::uploadMimeMap($root),
        ];
    }

    /**
     * The staleness gate of the scheduled-publishing leg (OPR-08): entries
     * due more than the grace ago answer a named FAIL — collection/slug and
     * the overdue seconds, never the entry bodies (0068's alarm discipline;
     * the list is capped at eight and counted). The heartbeat reads as the
     * diagnosis: never-written says the cron line never ran, stale says it
     * stopped.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    private static function scheduledLegCheck(): array
    {
        PublishScheduledCommand::applyConfiguredTimezone();
        $now = time();
        $grace = PublishScheduledCommand::OVERDUE_GRACE_SECONDS;

        $scheduled = 0;
        $overdue = [];
        $oldest = 0;

        foreach (Collection::all() as $collection) {
            foreach ($collection->getEntries() as $entry) {
                if (strtolower((string) $entry->status()) !== 'scheduled') {
                    continue;
                }
                $scheduled++;

                $at = PublishScheduledCommand::parseDueAt((string) $entry->get('publish_at', ''));
                if ($at === null || $at > $now) {
                    continue;
                }
                if ($now - $at > $grace) {
                    $overdue[] = sprintf('%s/%s (%ds past publish_at)', $collection->name(), $entry->slug(), $now - $at);
                    $oldest = max($oldest, $now - $at);
                }
            }
        }

        if ($overdue === []) {
            return ['ok' => true, 'lines' => ['Scheduled publishing: OK — '
                . ($scheduled === 0
                    ? 'no scheduled entries (the cron leg has nothing to run)'
                    : "{$scheduled} scheduled entr" . ($scheduled === 1 ? 'y' : 'ies') . ", none more than {$grace}s overdue")]];
        }

        $hb = json_decode((string) @file_get_contents(PublishScheduledCommand::heartbeatPath()), true);
        $last = is_array($hb) ? (int) ($hb['last_run'] ?? 0) : 0;

        return ['ok' => false, 'lines' => [
            sprintf(
                'FAIL — publish:scheduled leg is not keeping up: %d entr%s more than %ds overdue (oldest %ds): %s%s',
                count($overdue),
                count($overdue) === 1 ? 'y' : 'ies',
                $grace,
                $oldest,
                implode(', ', array_slice($overdue, 0, 8)),
                count($overdue) > 8 ? ' (+more)' : ''
            ),
            $last === 0
                ? '  no heartbeat on record (' . PublishScheduledCommand::heartbeatPath() . '): the cron line has never run'
                : sprintf('  heartbeat: last run %ds ago — the cron line is missing, disabled, or failing', $now - $last),
        ]];
    }

    /**
     * OPR-10 — the curl leg's posture input, read at the activation door
     * (one source: the extension manager's own state, never a second read of
     * .settings.json). An install without the webhooks extension answers
     * false — the WARN posture.
     */
    private static function webhooksActive(): bool
    {
        return ExtensionManager::instance()->isExtensionActiveForUser('webhooks');
    }

    /**
     * @param array{ok: bool, lines: list<string>} $result
     */
    private static function report(array $result, Console $console): bool
    {
        foreach ($result['lines'] as $line) {
            $console->info($line);
        }

        return $result['ok'];
    }

    /**
     * Run the shipped probe against a live URL — the backup command's
     * pattern: the door runs the policy, keeps its words and its exit code.
     */
    private function probe(string $root, string $url, Console $console): bool
    {
        $script = $root . '/bin/check-public-paths.sh';
        if (!is_file($script)) {
            $console->info('FAIL — the probe script is missing at bin/check-public-paths.sh — the install is incomplete.');
            return false;
        }

        $command = 'bash ' . escapeshellarg($script) . ' ' . escapeshellarg($url);
        $lines = [];
        $status = 0;
        exec($command . ' 2>&1', $lines, $status);
        foreach ($lines as $line) {
            $console->info((string) $line);
        }

        return $status === 0;
    }
}