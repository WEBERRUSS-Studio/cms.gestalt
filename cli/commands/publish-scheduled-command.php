<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Collection;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\Log;

/**
 * publish:scheduled — the cron leg of scheduled publishing (EDT-02, Decision 0075).
 *
 * Every N minutes (the operator's cron, same placement as bin/backup.sh):
 * entries whose `publish_at` has passed flip to published THROUGH THE NORMAL
 * SAVE PATH — revision recorded, cache seams invalidating, and the
 * `entry.updated` hook dispatched after the write so webhooks hear the flip
 * exactly as they hear a panel save. The CLI is a transport here, like the
 * panel and the MCP — the hooks are transport-level by decision (0063-era),
 * so the dispatch rides with the command, not hidden inside Entry::save.
 *
 * The honesty rule (0075): if cron never runs, nothing publishes. Nothing
 * here emulates a clock — undated scheduled entries are left named in the
 * answer (the panel shows them as "scheduled, no date"), future entries
 * wait, and a second run of this command is a no-op.
 *
 * The timezone posture (0075): `publish_at` is stored as written — no
 * offset, no conversion — and "passed" is decided in the installation's
 * timezone: the config key `site.timezone` pins it when set, otherwise the
 * PHP default stands. Same rule for the panel display: as written.
 */
class PublishScheduledCommand extends Command
{
    public function getName(): string
    {
        return 'publish:scheduled';
    }

    public function getDescription(): string
    {
        return 'Publish scheduled entries whose publish_at has passed (the cron leg)';
    }

    public function execute(array $args, Console $console): int
    {
        if (array_intersect($args, ['--help', '-h'])) {
            $console->info('Usage: php cli/gestalt publish:scheduled [--dry-run]');
            $console->info('Publishes entries with status "scheduled" whose publish_at has passed,');
            $console->info('through the normal save path (revision, cache, entry.updated hook).');
            $console->info('Cron example: */15 * * * * cd /var/www/gestalt && php cli/gestalt publish:scheduled');
            return 0;
        }

        $dryRun = in_array('--dry-run', $args, true);

        self::applyConfiguredTimezone();
        $now = time();

        // The overlap posture (OPR-08, decided in this row): the heartbeat
        // act IS the lock — one leg per moment. An overlapping cron leg
        // reports why it did nothing and leaves green: overlap is posture,
        // not failure. (Without this, two legs could double-dispatch
        // entry.updated once the hook wiring lands.)
        $heartbeat = null;
        if (!$dryRun) {
            $heartbeat = self::openHeartbeatLock($console);
            if ($heartbeat === null) {
                return 0;
            }
        }

        $published = 0;
        $undated = 0;
        $malformed = 0;
        $due = 0;
        $failed = 0;

        try {
            foreach (Collection::all() as $collection) {
                foreach ($collection->getEntries() as $entry) {
                    if (strtolower((string) $entry->status()) !== 'scheduled') {
                        continue;
                    }

                    $slug = method_exists($entry, 'slug') ? (string) $entry->slug() : (string) $entry->get('___id', '?');
                    $publishAt = (string) $entry->get('publish_at', '');
                    $at = $this->dueAt($publishAt, $now);
                    if ($at === null) {
                        if (trim($publishAt) === '') {
                            $undated++;
                        } else {
                            $malformed++;
                            $console->error("unparseable publish_at: {$collection->name()}/{$slug}");
                        }
                        continue;
                    }
                    if ($at > $now) {
                        continue;
                    }
                    $due++;
                    if ($dryRun) {
                        $console->info("would publish: {$collection->name()}/{$slug}");
                        $published++;
                        continue;
                    }

                    // The flip writes ONE trusted constant, so the caller carries
                    // the validation like update.php does ("blueprint already
                    // validated above") — required-field checks belong to the
                    // full-form transports, not to a status flip.
                    $result = $entry->save(['status' => 'published'], true);
                    if ($result === false || is_array($result)) {
                        Log::error('publish:scheduled could not save', [
                            'collection' => $collection->name(),
                            'entry' => $slug,
                        ]);
                        $console->error("failed: {$collection->name()}/{$slug}");
                        $failed++;
                        continue;
                    }

                    // The transport's own sentence (api/entries/update.php does the
                    // same after a successful save): the hook rides the published
                    // flip so webhooks and package listeners hear it.
                    ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_UPDATED, $entry);

                    Log::info('Entry published on schedule', [
                        'collection' => $collection->name(),
                        'entry' => $slug,
                        'publish_at' => (string) $entry->get('publish_at', ''),
                    ]);
                    $console->info("published: {$collection->name()}/{$slug}");
                    $published++;
                }
            }
        } finally {
            // The backup.sh habit, deliberately re-used (its note 1 is the
            // measured lesson): the LAST ACT is always recorded, a failing
            // one included — the old silence hid exactly the run that died
            // before it could tell anyone. finally guarantees the record.
            if ($heartbeat !== null) {
                self::recordHeartbeat($heartbeat, $due, $published, $failed, $undated, $malformed);
            }
        }

        $summary = $dryRun ? "{$published} would publish" : "{$published} published";
        if ($undated > 0) {
            $summary .= ", {$undated} scheduled entries carry no publish_at (left waiting)";
        }
        if ($malformed > 0) {
            $summary .= ", {$malformed} scheduled entries have unparseable publish_at (left waiting)";
        }
        if ($failed > 0) {
            $summary .= ", {$failed} FAILED";
        }
        $console->info($summary . '.');

        if ($dryRun) {
            return 0;
        }

        // Exit classes (OPR-08, red-first on main): cron monitoring trusts
        // exit codes, so main's plain 0 over failed publishes was a green
        // light over a dead scheduler. Nothing due (or all due fired) stays
        // green; partial and all-failed are each a class of their own, so
        // the number alone already says how dead the leg is.
        if ($failed > 0) {
            $console->error($published === 0
                ? 'publish:scheduled: ALL due entries failed — the leg is dead, not flaky'
                : "publish:scheduled: partial — {$published} published, {$failed} failed");
            return $published === 0 ? 2 : 1;
        }
        if ($malformed > 0) {
            $console->error("publish:scheduled: {$malformed} scheduled entries have unparseable publish_at — correct the stored values");
            return 1;
        }

        return 0;
    }

    /**
     * The stored wall time as a timestamp, or null when it is absent or not
     * a parseable datetime — an unparseable value is named in the log (the
     * honesty rule: silence is how broken schedules stay broken).
     */
    private function dueAt(string $publishAt, int $now): ?int
    {
        $publishAt = trim($publishAt);
        if ($publishAt === '') {
            return null;
        }

        $at = strtotime($publishAt);
        if ($at === false) {
            Log::warning('publish:scheduled could not read publish_at', ['publish_at' => $publishAt]);

            return null;
        }

        return $at;
    }

    /**
     * The datetime grammar as one door (OPR-08): the command and the
     * doctor's staleness gate read `publish_at` by the same rule — two
     * parsers would drift (QUALITY-37's class). Silent here on purpose; the
     * command's own read names unparseable values in its log.
     */
    public static function parseDueAt(string $publishAt): ?int
    {
        $publishAt = trim($publishAt);
        if ($publishAt === '') {
            return null;
        }

        $at = strtotime($publishAt);

        return $at === false ? null : $at;
    }

    /**
     * The timezone posture (0075) as one door — the command applies it, the
     * doctor applies it before comparing, one rule for "passed".
     */
    public static function applyConfiguredTimezone(): void
    {
        $timezone = (string) \app()->config('site.timezone', '');
        if ($timezone !== '') {
            date_default_timezone_set($timezone);
        }
    }

    /**
     * How long a passed `publish_at` may sit unpublished before the doctor
     * calls it a broken cron leg: 1 h — a 15-minute cycle missed four times
     * is not a late tick, it is a dead leg. Named here, quoted in the
     * operator runbook; tuning it is a decision, not a nudge.
     */
    public const OVERDUE_GRACE_SECONDS = 3600;

    public const HEARTBEAT_FILE = 'publish-scheduled-status.json';

    /** The heartbeat's place follows bin/backup.sh's status-file pattern: under the install's logs dir. */
    public static function heartbeatPath(): string
    {
        return Log::dir() . '/' . self::HEARTBEAT_FILE;
    }

    /**
     * Open the heartbeat file and hold it exclusively for the whole run —
     * the lock and the record are one act (the row's overlap decision).
     * Null means another leg holds it: the caller leaves green.
     *
     * @return resource|null
     */
    private static function openHeartbeatLock(Console $console)
    {
        $path = self::heartbeatPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true); // @ by intent — a failing mkdir surfaces in the record attempt, not as a warning
        }

        $handle = @fopen($path, 'c');
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle !== false) {
                fclose($handle);
            }
            $console->info('another publish:scheduled leg holds the lock — no-op (overlap is posture, not failure)');

            return null;
        }

        return $handle;
    }

    /**
     * Record the run over the lock handle, then release (fclose drops the
     * flock). Written whole and atomically enough for a reader of the last
     * act: truncate, write, flush — the counters of THIS run, whatever the
     * run did (the fail-guard-first habit of backup.sh's note 1). No entry
     * bodies — counts and the moment, the log privacy posture.
     *
     * @param resource $handle
     */
    private static function recordHeartbeat($handle, int $due, int $fired, int $failed, int $undated, int $malformed = 0): void
    {
        $status = ($failed === 0 && $malformed === 0) ? 'ok' : ($fired === 0 && $failed > 0 ? 'all-failed' : 'partial');
        $json = json_encode([
            'status' => $status,
            'last_run' => time(),
            'due' => $due,
            'fired' => $fired,
            'failed' => $failed,
            'undated' => $undated,
            'malformed' => $malformed,
        ], JSON_UNESCAPED_SLASHES);

        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, (string) $json . "\n");
        fflush($handle);
        fclose($handle);
    }
}
