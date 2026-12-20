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

        // The checks are COLLECTED first, answered second — one list feeds
        // both doors (OPR-07): the console's named lines and `--json` for
        // cron monitoring. The posture decided in the row: no new
        // unauthenticated /health endpoint; doctor --json IS the health
        // story, and backup-status.json's age joins these checks.
        $results = array_merge(self::installChecks($root), self::managedExpectation($flags));
        // The cron leg (OPR-08) rides the collected list too — the dead
        // scheduler reddens both doors, console and --json alike.
        $results[] = self::scheduledLegCheck();
        $results[] = $url !== ''
            ? $this->probeResult($root, $url)
            : DoctorChecks::shippedConfigs($root);

        $ok = true;
        foreach ($results as $result) {
            $ok = $result['ok'] && $ok;
        }

        if (isset($flags['json'])) {
            // JSON is the whole answer: no header lines, the verdict and the
            // checks in one parseable document.
            $console->info((string) json_encode(
                ['ok' => $ok, 'checks' => $results],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ));

            return $ok ? 0 : 1;
        }

        $console->info('cms.gestalt doctor — deployment preflight');
        $console->info('root: ' . $root);
        $console->info('');

        foreach ($results as $result) {
            self::report($result, $console);
        }

        $console->info('');
        $console->info('Deny rules:');
        // The deny section already answered inside $results (probe or shipped
        // configs) — the header names it, the lines above carry the answer.

        $console->info('');
        $console->info(
            $ok
                ? 'OK — doctor: every check answered, none failed'
                : 'FAIL — doctor: at least one check failed (named above)'
        );

        return $ok ? 0 : 1;
    }

    /**
     * --expect-managed (OPR-05): the expectation is the caller's, not a
     * marker in the install — a marker would be a second source of truth
     * that can drift from the flag, and travels with a copied install.
     * The check reads the flag at its one address (ManagedMode::state).
     *
     * @return list<array{ok: bool, lines: list<string>}>
     */
    private static function managedExpectation(array $flags): array
    {
        if (!isset($flags['expect-managed'])) {
            return [];
        }

        $state = ManagedMode::state();

        return [$state === 'on'
            ? ['ok' => true, 'lines' => ['OK — managed mode is on (' . ManagedMode::flagFile() . ')']]
            : ['ok' => false, 'lines' => ['FAIL — expected managed mode, but the flag ('
                . ManagedMode::flagFile() . ') reads ' . $state
                . ' — this install runs UNMANAGED (structure acts are open to the panel)']]];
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
            DoctorChecks::opcachePosture(),
        DoctorChecks::assetVariants($root),
            DoctorChecks::writableDirs($root),
            DoctorChecks::curlExtension(self::webhooksActive()),
            DoctorChecks::siteConfig($root),
            DoctorChecks::trustedProxies($root),
            DoctorChecks::uploadMimeMap($root),
            DoctorChecks::logRetention($root),
            DoctorChecks::backupStatusAge($root),
            DoctorChecks::migrationState($root),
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
        $unparseable = [];
        $oldest = 0;

        foreach (Collection::all() as $collection) {
            foreach ($collection->getEntries() as $entry) {
                if (strtolower((string) $entry->status()) !== 'scheduled') {
                    continue;
                }
                $scheduled++;

                $raw = (string) $entry->get('publish_at', '');
                $at = PublishScheduledCommand::parseDueAt($raw);
                if ($at === null) {
                    // OPR-16 (issue #548): null is TWO shapes. Empty is the
                    // genuinely undated arm — the cron command names those in
                    // its own summary, and this gate does not punish it.
                    // A PRESENT value that never parses marks an entry
                    // scheduled that can NEVER fire — the shipped gate
                    // skipped it in green silence (OPS-FS-5). It fails here,
                    // naming the entry and the value: the value is the
                    // diagnosis (0068's discipline caps the list, not the
                    // name). quoteConsoleValue keeps it on one physical line.
                    if (trim($raw) !== '') {
                        $unparseable[] = sprintf('%s/%s (publish_at: %s)', $collection->name(), $entry->slug(), self::quoteConsoleValue($raw));
                    }
                    continue;
                }
                if ($at > $now) {
                    continue;
                }
                if ($now - $at > $grace) {
                    $overdue[] = sprintf('%s/%s (%ds past publish_at)', $collection->name(), $entry->slug(), $now - $at);
                    $oldest = max($oldest, $now - $at);
                }
            }
        }

        if ($overdue === [] && $unparseable === []) {
            return ['ok' => true, 'lines' => ['Scheduled publishing: OK — '
                . ($scheduled === 0
                    ? 'no scheduled entries (the cron leg has nothing to run)'
                    : "{$scheduled} scheduled entr" . ($scheduled === 1 ? 'y' : 'ies') . ", none more than {$grace}s overdue")]];
        }

        $lines = [];
        if ($overdue !== []) {
            $hb = json_decode((string) @file_get_contents(PublishScheduledCommand::heartbeatPath()), true);
            $last = is_array($hb) ? (int) ($hb['last_run'] ?? 0) : 0;

            $lines[] = sprintf(
                'FAIL — publish:scheduled leg is not keeping up: %d entr%s more than %ds overdue (oldest %ds): %s%s',
                count($overdue),
                count($overdue) === 1 ? 'y' : 'ies',
                $grace,
                $oldest,
                implode(', ', array_slice($overdue, 0, 8)),
                count($overdue) > 8 ? ' (+more)' : ''
            );
            $lines[] = $last === 0
                ? '  no heartbeat on record (' . PublishScheduledCommand::heartbeatPath() . '): the cron line has never run'
                : sprintf('  heartbeat: last run %ds ago — the cron line is missing, disabled, or failing', $now - $last);
        }
        if ($unparseable !== []) {
            $lines[] = sprintf(
                'FAIL — publish:scheduled leg carries entries that can never fire: %d scheduled entr%s with an unparseable publish_at: %s%s',
                count($unparseable),
                count($unparseable) === 1 ? 'y' : 'ies',
                implode(', ', array_slice($unparseable, 0, 8)),
                count($unparseable) > 8 ? ' (+more)' : ''
            );
            $lines[] = '  the value never parsed — set an ISO datetime (YYYY-MM-DDTHH:MM) or the entry stays scheduled forever';
        }

        return ['ok' => false, 'lines' => $lines];
    }

    /**
     * Quote one stored value for a physical console line. JSON escapes CR/LF
     * and C0/C1 controls; PHP leaves DEL raw, so escape that code point too.
     * Invalid UTF-8 is substituted rather than allowed to break the encoder.
     */
    private static function quoteConsoleValue(string $value): string
    {
        $quoted = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return str_replace("\x7F", '\\u007F', $quoted === false ? '""' : $quoted);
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
    /**
     * The probe half as a result shape (OPR-07): the shipped script runs,
     * its exit code and its words ride along — one probe list, one source,
     * and the --json door answers the same question the console does.
     *
     * @return array{ok: bool, lines: list<string>}
     */
    private function probeResult(string $root, string $url): array
    {
        $script = $root . '/bin/check-public-paths.sh';
        if (!is_file($script)) {
            return ['ok' => false, 'lines' => [
                'FAIL — the probe script is missing at bin/check-public-paths.sh — the install is incomplete.',
            ]];
        }

        $lines = [];
        $status = 0;
        exec('bash ' . escapeshellarg($script) . ' ' . escapeshellarg($url) . ' 2>&1', $lines, $status);

        return ['ok' => $status === 0, 'lines' => array_map(static fn($l): string => (string) $l, $lines)];
    }
}