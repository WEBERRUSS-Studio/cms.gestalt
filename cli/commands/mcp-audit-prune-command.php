<?php

declare(strict_types=1);

namespace gestalt\CLI;

/**
 * mcp:audit-prune — the MCP audit retention act (OPR-11, Decision 0091 §2).
 *
 * The row's second acceptance names the door: "a retention/deletion door
 * for the audit surfaces … a config-retention posture or a `cli/gestalt`
 * act — the row decides which, not silence." Decision 0091 takes both: the
 * configured retention posture — the extension's settings home, the
 * webhooks config pattern (committed defaults + machine-local runtime
 * override) — applied by this named act, the BackupCleanup precedent
 * (config-driven age/count, the act applies it).
 *
 * The tension the decision names rather than hides: the recorder stays
 * append-only (the mechanism's own sentence); this act is an explicit
 * operator act that filters the file — the one writer that rewrites it.
 * The named race: records appended between the read and the atomic rename
 * are lost to the rewrite; the act is an operator act, run it outside the
 * request peak or accept the window (the docs note names it).
 *
 * The levers (both off = keep everything):
 *   - `audit_retention_days`  — records older than N days prune (0 = off);
 *   - `audit_retention_max`   — the file keeps the newest N records (0 = off).
 * A line that is not a record rides through both levers: the act does not
 * judge what it cannot read (the store's own stance — the reader skips
 * such lines; a hand-edit or a truncated write must not be "repaired"
 * into data loss).
 *
 * The activity feed is NOT here: it is derived (revisions/trash/pages) —
 * no independent store to prune; its door is the content lifecycle.
 */
class McpAuditPruneCommand extends Command
{
    /** Committed-default retention posture (the config home's own defaults). */
    private const DEFAULT_RETENTION_DAYS = 90;

    private const DEFAULT_RETENTION_MAX = 0;

    public function getName(): string
    {
        return 'mcp:audit-prune';
    }

    public function getDescription(): string
    {
        return 'Apply the MCP audit retention posture (age/count) to content/mcp_audit.jsonl';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);
        $root = rtrim((string) ($flags['root'] ?? (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2))), '/');

        if (!is_dir($root)) {
            $console->error('The install root does not exist: ' . $root);

            return 1;
        }

        $auditFile = $root . '/content/mcp_audit.jsonl';
        if (!is_file($auditFile)) {
            $console->info('No audit file at ' . $auditFile . ' — nothing to prune.');

            return 0;
        }

        [$days, $max] = $this->retention($root);
        $lines = file($auditFile, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            $console->error('The audit file cannot be read: ' . $auditFile);

            return 1;
        }

        $kept = $this->prune($lines, $days, $max);
        $pruned = count($lines) - count($kept);

        if ($pruned === 0) {
            $console->info('Nothing to prune — kept ' . count($kept) . ' lines.');

            return 0;
        }

        $content = implode("\n", $kept) . "\n";
        if (atomicFilePutContents($auditFile, $content) === false) {
            $console->error('The pruned audit file cannot be written — the original keeps its bytes: ' . $auditFile);

            return 1;
        }
        @chmod($auditFile, 0600); // the recorder's confidentiality posture

        $console->info(sprintf(
            'Pruned %d of %d lines (retention: %s days, cap %s).',
            $pruned,
            count($lines),
            $days > 0 ? (string) $days : 'off',
            $max > 0 ? (string) $max : 'off'
        ));

        return 0;
    }

    /**
     * The retention posture: committed defaults, then the extension's
     * config.json, then the machine-local runtime override — the webhooks
     * config pattern, read here because the act is the transport position
     * (cli/bootstrap.php's own sentence).
     *
     * @return array{0:int, 1:int} days, max
     */
    private function retention(string $root): array
    {
        $config = [
            'audit_retention_days' => self::DEFAULT_RETENTION_DAYS,
            'audit_retention_max' => self::DEFAULT_RETENTION_MAX,
        ];
        foreach ([$root . '/extensions/mcp/config.json', $root . '/extensions/mcp/runtime/config.json'] as $file) {
            if (is_file($file)) {
                $decoded = json_decode((string) file_get_contents($file), true);
                if (is_array($decoded)) {
                    $config = array_merge($config, $decoded);
                }
            }
        }

        return [
            max(0, (int) ($config['audit_retention_days'] ?? self::DEFAULT_RETENTION_DAYS)),
            max(0, (int) ($config['audit_retention_max'] ?? self::DEFAULT_RETENTION_MAX)),
        ];
    }

    /**
     * Both levers, age first then the cap. A line that is not a record
     * rides through: the act does not judge what it cannot read.
     *
     * @param list<string> $lines
     * @return list<string>
     */
    private function prune(array $lines, int $days, int $max): array
    {
        $cutoff = $days > 0 ? time() - $days * 86400 : null;

        // Age lever: drop records whose timestamp is older than the cutoff.
        $aged = [];
        foreach ($lines as $line) {
            $ts = self::recordTimestamp($line);
            if ($cutoff !== null && $ts !== null && $ts < $cutoff) {
                continue;
            }
            $aged[] = $line;
        }

        if ($max <= 0) {
            return $aged;
        }

        // Cap lever: keep the newest $max records (append order is
        // chronological); unreadable lines are not records and ride.
        $kept = [];
        $records = 0;
        for ($i = count($aged) - 1; $i >= 0; $i--) {
            $isRecord = self::recordTimestamp($aged[$i]) !== null || self::isRecordLine($aged[$i]);
            if ($isRecord) {
                $records++;
                if ($records > $max) {
                    continue;
                }
            }
            array_unshift($kept, $aged[$i]);
        }

        return $kept;
    }

    /**
     * The record's timestamp, or null when the line is not a record with a
     * parseable `ts` (the act does not judge what it cannot read).
     */
    private static function recordTimestamp(string $line): ?int
    {
        $record = json_decode($line, true);
        if (!is_array($record) || !isset($record['ts']) || !is_string($record['ts'])) {
            return null;
        }
        $ts = strtotime($record['ts']);

        return $ts === false ? null : $ts;
    }

    /**
     * A JSON object line counts as a record even without a parseable `ts`
     * (the cap counts records; the age lever cannot place them).
     */
    private static function isRecordLine(string $line): bool
    {
        return is_array(json_decode($line, true));
    }
}