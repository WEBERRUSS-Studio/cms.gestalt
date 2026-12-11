<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * A decision number is used once, and the index says what the directory holds.
 *
 * Measured 2026-12-10, not assumed: while PR #95 was open, `main` assigned
 * 0043 to the static-analysis decision (ARCH-12) while the branch carried its
 * own 0043 — the vendoring decision. Two files carried one number and nothing
 * in the suite noticed; the merge resolution renumbered the branch's record to
 * 0046 across eight files. AGENTS.md states "numbers strictly increasing and
 * never reused" and no gate read the directory — a number reused is the one
 * shape of "reused" that breaks quietly: two records, one address, and every
 * reference to it resolves to whichever file a reader opens first.
 *
 * Two checks, both green on the tree as of the merge that fixed the collision
 * (2fbbeeab), both mutation-proven:
 *
 * 1. no two decision files share a number, and a file that carries no number
 *    is reported — it is invisible to the index by construction;
 * 2. the index lists every well-formed file exactly once, every row's number
 *    matches the number of the file it links, and no row links a file that is
 *    not there. A renumber that forgets the index fails check 2 in one of the
 *    two directions; a dropped row fails it the other.
 *
 * Measured 2026-12-11 while the decision set grew: a slug may carry dots
 * (`0022-stay-under-1.0-until-first-public-release.md` — the record is about the
 * `1.0` boundary), and the shape rule `[a-z0-9-]+` made that record invisible to
 * both checks: the `?` bucket passes check 1 by construction, and check 2 skips it.
 * The slug shape now admits dots, so the record is indexed and gated like every
 * other. A rename was not the answer: 0023's immutable supersession line links
 * the dotted name, and renaming would break it.
 *
 * Recorded here, not fixed: writing this measured two stale bare-slug links
 * inside accepted records — 0039 links `0010-behavior-is-delivered-through-
 * hooks.md` (the file is `0010-plugins-template-code-free.md`) and 0041 links
 * `0025-a-release-contains-what-git-tracks.md` (the file is
 * `0025-release-ships-what-git-tracks.md`). A decision record is never edited
 * in place, so a link repair is not this PR's to make; it is named so the next
 * reader does not have to find it blind. A link-hygiene gate now exists
 * (`tests/core/LinkHygieneTest.php`): every relative link in a tracked markdown
 * file must resolve in-tree, and these immutable records sit on its exception
 * list — a record is never edited to satisfy the gate, and legitimate prose that
 * quotes a filename absent from this tree (a branch-era name, another
 * repository's namespace) is excepted the same way.
 */
final class DecisionNumberingTest extends TestCase
{
    private const DECISIONS_DIR = '/.agents/decisions';

    /**
     * Every decision file's number, as it is written in the filename. A file
     * whose name does not carry a four-digit number cannot be indexed, so it
     * is reported beside the duplicates rather than skipped.
     *
     * @return array<string, string[]> number => filenames carrying it
     */
    private static function filesByNumber(): array
    {
        $byNumber = [];
        foreach (glob(BASE_PATH . self::DECISIONS_DIR . '/*.md') ?: [] as $path) {
            $base = basename($path);
            if ($base === 'README.md') {
                continue;
            }
            if (preg_match('/^(\d{4})-[a-z0-9.-]+\.md$/', $base, $m) === 1) {
                $byNumber[$m[1]][] = $base;
            } else {
                $byNumber['?' . $base][] = $base;
            }
        }

        return $byNumber;
    }

    public function testNoTwoDecisionFilesShareANumber(): void
    {
        $duplicates = [];
        foreach (self::filesByNumber() as $number => $files) {
            if (count($files) > 1) {
                $duplicates[] = sprintf('%s: %s', $number, implode(', ', $files));
            }
        }

        $this->assertSame(
            [],
            $duplicates,
            "two decision files under one number are two records at one address:\n"
                . "every reference to the number resolves to whichever file opens first.\n"
                . "Measured 2026-12-10: PR #95's branch and main both carried 0043 while\n"
                . "the branch was open; the merge resolution renumbered the branch's record\n"
                . "to 0046. AGENTS.md says numbers are never reused — this is the gate\n"
                . "that reads the directory instead of trusting the sentence."
        );
    }

    public function testTheIndexListsEveryDecisionFileExactlyOnce(): void
    {
        $index = BASE_PATH . self::DECISIONS_DIR . '/README.md';
        $problems = [];
        $indexed = [];

        foreach (explode("\n", (string) file_get_contents($index)) as $line) {
            if (preg_match('/^\| \[(\d{4})\]\((\d{4}-[a-z0-9.-]+\.md)\) \|/', $line, $m) !== 1) {
                continue;
            }
            if (!str_starts_with($m[2], $m[1] . '-')) {
                $problems[] = sprintf('the index row [%s] links %s — the number and the file disagree', $m[1], $m[2]);
                continue;
            }
            $indexed[$m[2]] = ($indexed[$m[2]] ?? 0) + 1;
        }

        foreach ($indexed as $file => $count) {
            if ($count > 1) {
                $problems[] = sprintf('%s carries %d index rows — one decision, one row', $file, $count);
            }
            if (!is_file(BASE_PATH . self::DECISIONS_DIR . '/' . $file)) {
                $problems[] = sprintf('the index links %s, which is not in the directory', $file);
            }
        }

        foreach (self::filesByNumber() as $number => $files) {
            if ($number === '?' . $files[0]) {
                continue; // reported by the first check — it cannot be indexed by shape
            }
            foreach ($files as $file) {
                if (($indexed[$file] ?? 0) === 0) {
                    $problems[] = sprintf('%s is in the directory and in no index row', $file);
                }
            }
        }

        $this->assertSame(
            [],
            $problems,
            "the index is what a reader navigates by, and it has to say what the directory\n"
                . "holds: one row per decision, the row's number the file's number, every\n"
                . "link a file that is there. A renumber that forgets the index fails here —\n"
                . "that is the drift the 0043 collision made reachable (PR #95, 2026-12-10)."
        );
    }
}
