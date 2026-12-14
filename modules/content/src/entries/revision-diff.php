<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\FieldVersion;

/**
 * gestalt - revision field diff (EDT-06, Decision 0063's structure)
 *
 * The revision dialog lists versions and restores them, but an editor
 * choosing a restore saw no diff — they restored blind or re-read the whole
 * entry. The revision snapshots already carry the stored field map, so the
 * same field structure answers "what changed between vN and vN+1": a field
 * is changed exactly when its 0063 fingerprint differs (the shared source —
 * FieldVersion::fingerprint — the write precondition and this diff never
 * disagree), added or removed when it is present on one side only.
 *
 * Long text fields get a line diff, not a whole blob: both sides capped at
 * MAX_DP_LINES for the LCS, the emitted diff capped at MAX_DIFF_LINES — the
 * diff is computed on demand and never stored in the revision file.
 */
final class RevisionDiff
{
    /** A changed text field of at least this many newlines gets a line diff. */
    private const LINE_DIFF_THRESHOLD = 12;

    /** LCS input cap per side; beyond it the field answers a truncation marker. */
    private const MAX_DP_LINES = 300;

    /** Emitted diff lines cap per field. */
    private const MAX_DIFF_LINES = 200;

    private function __construct()
    {
    }

    /**
     * The field-level diff between two revision field maps.
     *
     * @param array<string,mixed> $from   The older snapshot's fields.
     * @param array<string,mixed> $to     The newer snapshot's fields.
     * @param string              $locale The locale variant the compared
     *                                    snapshots belong to, when the caller
     *                                    knows it — the answer names it.
     * @return array{locale: string, fields: array<string,array<string,mixed>>}
     *         Only changed/added/removed fields appear, sorted by name.
     */
    public static function between(array $from, array $to, string $locale = ''): array
    {
        $names = array_values(array_unique(array_merge(array_keys($from), array_keys($to))));
        sort($names, SORT_STRING);

        $fields = [];
        foreach ($names as $name) {
            $inFrom = array_key_exists($name, $from);
            $inTo = array_key_exists($name, $to);

            if ($inFrom && !$inTo) {
                $fields[$name] = ['status' => 'removed'];
                continue;
            }
            if (!$inFrom && $inTo) {
                $fields[$name] = ['status' => 'added'];
                continue;
            }

            $fromFp = FieldVersion::fingerprint($name, $from[$name]);
            $toFp = FieldVersion::fingerprint($name, $to[$name]);
            if ($fromFp === $toFp) {
                continue;
            }

            $entry = ['status' => 'changed'];
            if (
                is_string($from[$name]) && is_string($to[$name])
                && substr_count($from[$name], "\n") + substr_count($to[$name], "\n") >= self::LINE_DIFF_THRESHOLD
            ) {
                $entry['lines'] = self::lineDiff($from[$name], $to[$name]);
            }
            $fields[$name] = $entry;
        }

        return ['locale' => $locale, 'fields' => $fields];
    }

    /**
     * The LCS table over the two line arrays: dp[i][j] is the longest
     * common subsequence length of a[i..] and b[j..].
     *
     * @param list<string> $a
     * @param list<string> $b
     * @return list<int[]>
     */
    private static function lcsTable(array $a, array $b): array
    {
        $m = count($a);
        $n = count($b);
        $dp = array_fill(0, $m + 1, array_fill(0, $n + 1, 0));
        for ($i = $m - 1; $i >= 0; $i--) {
            for ($j = $n - 1; $j >= 0; $j--) {
                $dp[$i][$j] = $a[$i] === $b[$j]
                    ? $dp[$i + 1][$j + 1] + 1
                    : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
            }
        }
        return $dp;
    }

    /**
     * The LCS line diff of two text values: one row per line of the union,
     * tagged '+', '-' or ' '. Bounded on both ends — the DP sees at most
     * MAX_DP_LINES per side, the answer carries at most MAX_DIFF_LINES rows.
     */
    private static function lineDiff(string $from, string $to): array
    {
        $a = explode("\n", $from);
        $b = explode("\n", $to);
        $truncated = false;
        if (count($a) > self::MAX_DP_LINES) {
            $a = array_slice($a, 0, self::MAX_DP_LINES);
            $truncated = true;
        }
        if (count($b) > self::MAX_DP_LINES) {
            $b = array_slice($b, 0, self::MAX_DP_LINES);
            $truncated = true;
        }

        $dp = self::lcsTable($a, $b);
        $m = count($a);
        $n = count($b);

        $rows = [];
        $i = 0;
        $j = 0;
        while ($i < $m && $j < $n) {
            if ($a[$i] === $b[$j]) {
                $rows[] = ['op' => ' ', 'text' => $a[$i]];
                $i++;
                $j++;
            } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
                $rows[] = ['op' => '-', 'text' => $a[$i]];
                $i++;
            } else {
                $rows[] = ['op' => '+', 'text' => $b[$j]];
                $j++;
            }
        }
        while ($i < $m) {
            $rows[] = ['op' => '-', 'text' => $a[$i]];
            $i++;
        }
        while ($j < $n) {
            $rows[] = ['op' => '+', 'text' => $b[$j]];
            $j++;
        }
        if (count($rows) > self::MAX_DIFF_LINES) {
            $rows = array_slice($rows, 0, self::MAX_DIFF_LINES);
            $truncated = true;
        }
        if ($truncated) {
            $rows[] = ['op' => '…', 'text' => ''];
        }
        return $rows;
    }
}
