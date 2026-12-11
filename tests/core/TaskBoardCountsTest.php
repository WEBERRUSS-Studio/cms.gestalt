<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The task board is the source of truth for row state (`.agents/tasks/quality/README.md`
 * says so itself), and two of its summary sentences are claims about the table below
 * them. Both drifted twice on 2026-12-09 while the stacked merge queue was running —
 * once the per-board header still counted a row that had moved, once the top-level
 * index still said "32 rows" for a board with 35 — and both times nothing in the suite
 * noticed, because the numbers were prose.
 *
 * So the prose is measured. This file reads the Markdown the way a person does
 * (a row is a `| [ID](file.md)` line, its status is the third cell) and refuses any
 * index that disagrees with its own table. The rule is deliberately small: it does not
 * judge what a row's status SHOULD be, only that a stated count matches the rows that
 * exist, that one id has one row, that a row links to a file that is there, and that a
 * row is still a row — it ends with "|" and carries the header's cell count.
 *
 * The duplicate rule is the cheapest line here and the one that pays: PR #97's cleanup
 * measured **14 ids carrying 29 rows** (one id carried three), produced by resolving
 * shared-file conflicts keep-both across the queue.
 *
 * The shape rule is the second cheapest, measured the same day: status flips appended
 * their notes AFTER the closing pipe (five rows carried such a tail across the board's
 * history), and every count gate above read straight through the stray text — the notes
 * were outside the table nobody was counting. This change repaired eight malformed rows
 * in total: five tails (QUALITY-08, QUALITY-23, QUALITY-24, QUALITY-25, ARCH-11), one
 * missing closing pipe (QUALITY-18), two rows with unescaped pipes in their text
 * (QUALITY-14, QUALITY-17).
 *
 * The sixth check reads the row's own file, added 2026-12-10: eight quality rows said
 * ✅ Merged in the table and 🔴 Open / "PR open" / "In review" in the file a person
 * opens by clicking the row. See testARowFileStatesTheStatusItsTableRowStates() for the
 * shape rule that keeps that check from flagging boards whose third cell is a priority.
 *
 * The seventh check, added 2026-12-10 after PR #95's merge resolution: a board states
 * its counts once. Resolving #142's conflict kept both sides' `> **Status (` lines, and
 * statusHeader() below reads the FIRST match — so the stale second line (a 48-row count
 * for a 50-row board) was invisible to every count gate while plain to every reader. It
 * survived on main from f6001f6d (#142's merge resolution) to 2fbbeeab (#95's).
 */
final class TaskBoardCountsTest extends TestCase
{
    /** Every board index: `.agents/tasks/<board>/README.md`. */
    private static function boardIndexes(): array
    {
        $files = glob(BASE_PATH . '/.agents/tasks/*/README.md');

        return $files === false ? [] : $files;
    }

    /**
     * Rows of a board table: id, linked row file, status cell.
     *
     * @return array<int, array{id: string, file: string, status: string}>
     */
    private static function rowsOf(string $indexFile): array
    {
        $rows = [];
        foreach (explode("\n", (string) file_get_contents($indexFile)) as $line) {
            if (preg_match('/^\| \[([^\]]+)\]\(([^)]+)\) \|/', $line, $m) !== 1) {
                continue;
            }
            $cells = explode('|', $line);
            $rows[] = ['id' => $m[1], 'file' => $m[2], 'status' => trim($cells[3] ?? '')];
        }

        return $rows;
    }

    public function testEveryIdCarriesExactlyOneRowInItsBoard(): void
    {
        $duplicates = [];
        foreach (self::boardIndexes() as $index) {
            $counts = [];
            foreach (self::rowsOf($index) as $row) {
                $counts[$row['id']] = ($counts[$row['id']] ?? 0) + 1;
            }
            foreach ($counts as $id => $count) {
                if ($count > 1) {
                    $duplicates[] = basename(dirname($index)) . "/{$id} carries {$count} rows";
                }
            }
        }

        $this->assertSame(
            [],
            $duplicates,
            "a task id with two rows in one board is how the merge queue lies about state:\n"
                . "the rows disagree, and `wt-pilot` resolves the id to whichever it reads first.\n"
                . "PR #97 removed 29 rows for 14 ids created this way — resolve a shared-file\n"
                . "conflict by keeping one row, never both."
        );
    }

    public function testEveryRowLinksToARowFileThatExists(): void
    {
        $missing = [];
        foreach (self::boardIndexes() as $index) {
            foreach (self::rowsOf($index) as $row) {
                if (!is_file(dirname($index) . '/' . $row['file'])) {
                    $missing[] = basename(dirname($index)) . "/{$row['id']} -> {$row['file']}";
                }
            }
        }

        $this->assertSame(
            [],
            $missing,
            "a board row whose file does not exist is a row nobody can open.\n"
                . 'Add the row file, or delete the row.'
        );
    }

    public function testTheStatusHeaderMatchesTheTableBelowIt(): void
    {
        $disagreements = self::headerDisagreements();

        $this->assertSame(
            [],
            $disagreements,
            "a board header that counts its own table is a claim, and it has to match.\n"
                . "Both counts are recomputed from the table on every row change — the header is\n"
                . "the sentence that gets forgotten when a row moves status."
        );
    }

    /**
     * For every index that states its counts, compare the stated numbers with the table.
     *
     * @return string[] human-readable disagreements, empty when all agree
     */
    private static function headerDisagreements(): array
    {
        $problems = [];
        foreach (self::boardIndexes() as $index) {
            $header = self::statusHeader($index);
            if ($header === null) {
                // Measured on this very branch: a flip pass wrote the status line
                // as "> > **Status (…", and the reader below looks for a line that
                // starts with "> **Status (" — so every count gate for that board
                // stopped running while the counts in the file stayed plausible.
                // A header the reader cannot read is reported, never skipped.
                $unread = self::unreadableHeader(basename(dirname($index)), $index);
                if ($unread !== null) {
                    $problems[] = $unread;
                }
                continue;
            }

            $actual = [];
            $idsByStatus = [];
            foreach (self::rowsOf($index) as $row) {
                $actual[$row['status']] = ($actual[$row['status']] ?? 0) + 1;
                $idsByStatus[$row['status']][] = $row['id'];
            }
            $total = array_sum($actual);

            if (preg_match('/— (\d+) rows/', $header, $m) === 1 && (int) $m[1] !== $total) {
                $problems[] = sprintf(
                    '%s: header says %d rows, the table has %d',
                    basename(dirname($index)),
                    (int) $m[1],
                    $total
                );
            }

            preg_match_all('/\*\*(\d+) (\S+) ([^*]+)\*\*(?:\s*\(([^)]*)\))?/', $header, $stated, PREG_SET_ORDER);
            $statedByStatus = [];
            foreach ($stated as $part) {
                $status = trim($part[2] . ' ' . $part[3]);
                $statedByStatus[$status] = (int) $part[1];
                $problem = self::idListDisagreement(
                    basename(dirname($index)),
                    $status,
                    $part[4] ?? '',
                    $idsByStatus[$status] ?? []
                );
                if ($problem !== null) {
                    $problems[] = $problem;
                }
            }
            foreach ($statedByStatus as $status => $count) {
                if (($actual[$status] ?? 0) !== $count) {
                    $problems[] = sprintf(
                        '%s: header says %d "%s", the table has %d',
                        basename(dirname($index)),
                        $count,
                        $status,
                        $actual[$status] ?? 0
                    );
                }
            }
            foreach ($actual as $status => $count) {
                if (!isset($statedByStatus[$status])) {
                    $problems[] = sprintf(
                        '%s: the table has %d rows with status "%s" and the header never mentions it',
                        basename(dirname($index)),
                        $count,
                        $status
                    );
                }
            }
        }

        return $problems;
    }

    /**
     * The header's parenthesised id list for one status, compared with the ids the
     * table carries for that status. Null when the header names no list (the
     * top-level index states bare counts) or when the two agree.
     *
     * Measured 2026-12-10: the quality header said **8 🔴 Open** and named **six**
     * ids — QUALITY-34 and QUALITY-35 were added by the same commit that raised the
     * number, and the number gate passed because the number was right. The list is
     * the half a person actually reads ("which rows are still open?"), so it is the
     * half that misleads, and until now nothing compared it.
     */
    private static function idListDisagreement(string $board, string $status, string $list, array $tableIds): ?string
    {
        $named = array_values(array_filter(array_map('trim', explode(',', $list)), static fn (string $id): bool => $id !== ''));
        if ($named === []) {
            return null;
        }

        $expected = $tableIds;
        sort($named);
        sort($expected);
        if ($named === $expected) {
            return null;
        }

        return sprintf(
            '%s: the "%s" count is right but its list is not — the header names (%s), the table has (%s)',
            $board,
            $status,
            implode(', ', $named),
            implode(', ', $expected)
        );
    }

    /**
     * A board that states its counts in a line the reader cannot find. Null when
     * the board states no counts at all, which is the only case where skipping the
     * board is correct.
     */
    private static function unreadableHeader(string $board, string $indexFile): ?string
    {
        foreach (explode("\n", (string) file_get_contents($indexFile)) as $line) {
            if (!str_contains($line, 'counted from the table below')) {
                continue;
            }

            return sprintf(
                '%s: a line states counts "counted from the table below" without the "> **Status (" prefix '
                    . 'the reader looks for, so no count in this board is checked: %s…',
                $board,
                substr(trim($line), 0, 60)
            );
        }

        return null;
    }

    /** The `> **Status (…counted from the table below…)**` line, or null when a board does not state counts. */
    private static function statusHeader(string $indexFile): ?string
    {
        foreach (explode("\n", (string) file_get_contents($indexFile)) as $line) {
            if (str_starts_with($line, '> **Status (') && str_contains($line, 'counted from the table below')) {
                return $line;
            }
        }

        return null;
    }

    public function testTheBoardIndexCountsMatchTheBoard(): void
    {
        $index = BASE_PATH . '/.agents/tasks/README.md';
        $problems = [];

        foreach (self::boardIndexes() as $boardIndex) {
            $board = basename(dirname($boardIndex));
            $rows = self::rowsOf($boardIndex);
            $line = null;
            foreach (explode("\n", (string) file_get_contents($index)) as $candidate) {
                if (str_starts_with($candidate, "| [{$board}](")) {
                    $line = $candidate;
                    break;
                }
            }

            if ($line === null || $rows === []) {
                continue;
            }

            if (preg_match('/(\d+) rows?:/', $line, $m) === 1 && (int) $m[1] !== count($rows)) {
                $problems[] = sprintf(
                    'the index says board "%s" has %d rows, its table has %d',
                    $board,
                    (int) $m[1],
                    count($rows)
                );
            }
        }

        $this->assertSame(
            [],
            $problems,
            "the top-level index restates each board's row count; a stale number there is\n"
                . "the number most people read first. Recompute it when a row is added or removed."
        );
    }

    public function testEveryBoardRowIsWellFormedMarkdown(): void
    {
        $problems = [];
        foreach (self::boardIndexes() as $index) {
            $lines = explode("\n", (string) file_get_contents($index));
            $board = basename(dirname($index));

            // The table's shape is whatever its header row says: the line above
            // the separator.
            $headerCells = null;
            foreach ($lines as $n => $line) {
                if ($n > 0 && preg_match('/^\|[\s\-|]+\|$/', rtrim($line)) === 1) {
                    $headerCells = self::cellCount($lines[$n - 1]);
                    break;
                }
            }
            if ($headerCells === null) {
                continue;
            }

            foreach ($lines as $line) {
                if (!str_starts_with($line, '| [')) {
                    continue;
                }
                $trimmed = rtrim($line);

                // Measured 2026-12-09: three status flips appended their note
                // AFTER the closing pipe, leaving the note outside the table —
                // the row rendered as a short cell plus stray text, and no gate
                // looked at the shape. A row must end with "|" …
                if (!str_ends_with($trimmed, '|')) {
                    $problems[] = sprintf(
                        '%s: a row does not end with "|" — its tail is outside the table: %s…',
                        $board,
                        substr($trimmed, 0, 72)
                    );
                    continue;
                }

                // …and carry exactly the header's cells. A note appended as an
                // extra cell is the same defect wearing a pipe.
                if (self::cellCount($trimmed) !== $headerCells) {
                    $problems[] = sprintf(
                        '%s: a row carries %d cells, the table header says %d: %s…',
                        $board,
                        self::cellCount($trimmed),
                        $headerCells,
                        substr($trimmed, 0, 72)
                    );
                }
            }
        }

        $this->assertSame(
            [],
            $problems,
            "a board row is a table row: it ends with \"|\" and has the header's cell count.\n"
                . "Append notes INSIDE the description cell — the flips that appended after\n"
                . "the pipe left their notes outside the table, and the count gates above read\n"
                . "straight through it."
        );
    }

    /**
     * A row's own file restates the status in its `**Status:**` line, and that
     * line is the first thing a person reads after clicking the row. Measured
     * 2026-12-10 while flipping the merged rows: **8 of the 46 quality rows** said
     * one thing in the table (✅ Merged) and another in their own file —
     * `🔴 Open` (QUALITY-13, 15, 16), `🟡 PR open — … PR #66/#68` (QUALITY-17, 20,
     * both merged long ago), `🔄 In review — PR pending` (QUALITY-24, merged as
     * #101), `🟡 Implementation verified on branch …` (QUALITY-03),
     * `🟡 Decided, implementation open` (QUALITY-14). Nothing noticed because the
     * board table is what the counts above read.
     *
     * The comparison is deliberately shape-based, not board-based: it applies only
     * where the table's third cell actually reads as a status. On the other boards
     * that cell is a priority ("🟠 Medium", "🔴 P0") or an effort ("2 Tage"), and
     * comparing those to a row file's status would be a false red, so the rule
     * stays true without naming a single board.
     */
    public function testARowFileStatesTheStatusItsTableRowStates(): void
    {
        $problems = [];
        foreach (self::boardIndexes() as $index) {
            $board = basename(dirname($index));
            foreach (self::rowsOf($index) as $row) {
                $tableStatus = self::statusOf(self::tableStatusCell($index, $row['id']));
                if ($tableStatus === null) {
                    continue;
                }

                $file = dirname($index) . '/' . $row['file'];
                if (!is_file($file)) {
                    continue; // testEveryRowLinksToARowFileThatExists reports that
                }
                // Character-safe head, measured 2026-12-11: a byte substr can cut a
                // UTF-8 character in half (QUALITY-40's own row file tripped this at
                // byte 1200), and the /u regexes below then see invalid bytes and
                // return false — a row that HAS a **Status:** line was reported as
                // having none. mb_substr is what this file already uses for its own
                // truncations.
                $head = mb_substr((string) file_get_contents($file), 0, 1200, 'UTF-8');
                if (preg_match('/\*\*Status:\*\*[^\n]*/u', $head, $m) !== 1) {
                    $problems[] = sprintf('%s/%s: the row file states no **Status:** line', $board, $row['id']);
                    continue;
                }
                $own = self::statusOf($m[0]);
                if ($own === null) {
                    $problems[] = sprintf(
                        '%s/%s: its file states a status without a status marker: %s',
                        $board,
                        $row['id'],
                        mb_substr($m[0], 0, 70)
                    );
                    continue;
                }
                if ($own !== $tableStatus) {
                    $problems[] = sprintf(
                        '%s/%s: the table says %s, its own file says %s — %s',
                        $board,
                        $row['id'],
                        $tableStatus,
                        $own,
                        mb_substr($m[0], 0, 70)
                    );
                }
            }
        }

        $this->assertSame(
            [],
            $problems,
            "a row file that disagrees with its table row is two sources of truth for one row.\n"
                . "Flip both when the row moves — the table is what the counts read, the file is\n"
                . "what the person who clicks the row reads."
        );
    }

    /**
     * A board states its counts once. Measured 2026-12-10: resolving the #142 conflict
     * kept both sides' `> **Status (` lines — the branch's and main's — and the reader
     * above returns the FIRST match, so the stale line (a 48-row count for a 50-row
     * board) passed every count gate while contradicting the one below it. It stayed on
     * main from f6001f6d to 2fbbeeab; only #95's merge resolution dropped it, and only
     * because a person noticed. A second status line is now a failure, not a skip.
     */
    public function testABoardStatesItsCountsInAtMostOneLine(): void
    {
        $problems = [];
        foreach (self::boardIndexes() as $index) {
            $lines = array_values(array_filter(
                explode("\n", (string) file_get_contents($index)),
                static fn (string $line): bool => str_starts_with($line, '> **Status (')
            ));
            if (count($lines) > 1) {
                $problems[] = sprintf(
                    '%s: %d lines start "> **Status (" — a board states its counts once, and the reader '
                        . 'takes the first, so the rest are claims nothing checks: %s…',
                    basename(dirname($index)),
                    count($lines),
                    mb_substr($lines[1], 0, 72)
                );
            }
        }

        $this->assertSame(
            [],
            $problems,
            "two status lines are two claims about one table, and the count gates read only\n"
                . "the first. A merge resolution that keeps both sides is how this happens —\n"
                . "resolve the header to one line, recomputed from the table."
        );
    }

    /**
     * The status cell of a row: the third cell of its table line (the same cell
     * `rowsOf()` reads, re-read here to keep the raw text for the shape test).
     */
    private static function tableStatusCell(string $index, string $id): string
    {
        foreach (explode("\n", (string) file_get_contents($index)) as $line) {
            if (preg_match('/^\| \[' . preg_quote($id, '/') . '\]\(/', $line) === 1) {
                $cells = explode('|', $line);

                return trim($cells[3] ?? '');
            }
        }

        return '';
    }

    /**
     * The status a cell states, or null when it does not state one at all.
     *
     * A status needs both halves of the claim: the marker (✅ 🟡 🔴 🔄) and the
     * word. A priority cell has the marker only ("🟠 P1"), an effort cell has
     * neither ("2 Tage") — neither is a status, so neither is compared.
     */
    private static function statusOf(string $text): ?string
    {
        if (preg_match('/(✅|🟡|🔴|🔄)/u', $text, $mark) !== 1) {
            return null;
        }
        if (preg_match('/\b(open|merged|partial|fixed|done|complete|review|progress)\b/iu', $text) !== 1) {
            return null;
        }

        return $mark[1];
    }

    /**
     * Cells of a pipe row, outer pipes removed: `| a | b |` → 2.
     *
     * `\|` is an escaped literal pipe INSIDE a cell (measured: the QUALITY-14
     * row lists `html\ | content\ | body\ | markdown\ | richtext` that way) —
     * it is not a delimiter and must not split the count.
     */
    private static function cellCount(string $line): int
    {
        return count(explode('|', str_replace('\|', "\0", trim($line, '|'))));
    }
}
