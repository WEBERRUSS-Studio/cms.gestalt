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
                continue;
            }

            $actual = [];
            foreach (self::rowsOf($index) as $row) {
                $actual[$row['status']] = ($actual[$row['status']] ?? 0) + 1;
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

            preg_match_all('/\*\*(\d+) (\S+) ([^*]+)\*\*/', $header, $stated, PREG_SET_ORDER);
            $statedByStatus = [];
            foreach ($stated as $part) {
                $statedByStatus[trim($part[2] . ' ' . $part[3])] = (int) $part[1];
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
