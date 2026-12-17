<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * "Max 50 lines per method" is a measured rule now, not prose (review 2026-12-07).
 *
 * AGENTS.md:383 states it ("Max 50 lines per method — split longer methods")
 * and AGENTS.md:40 summarizes it, but nothing in the repository checked it:
 * composer.json configures PHPUnit only, and CI runs php -l, PHPUnit, Jest and
 * Playwright — all of which parse, none of which resolves or measures. The
 * first run of this test found 44 bodies over the limit in core/ and modules/,
 * the largest at 228 lines (core/update/updater.php::applyUpdate). A rule that
 * is stated and never measured is not a rule, it is a wish — and the review
 * cycle is where the cost of that showed up.
 *
 * The measure is the body's brace span: the line of the opening { through the
 * line of the matching }, inclusive. Signature, doc block and comments above
 * the body are not counted. State it because the number is arguable otherwise:
 * the 2026-12-07 review reported activity-feed::collectRevisions as "53 lines"
 * by counting from its doc block; measured here it was 49, inside the rule.
 *
 * The limit is read from AGENTS.md, so the rule and the gate cannot drift: if
 * the document stops stating a number in that form, this test says so instead
 * of quietly enforcing a constant nobody chose.
 *
 * Existing debt lives in tests/baselines/code-length.txt and the list may only
 * shrink — a body that comes down to the limit must have its line deleted in
 * the same change that fixed it.
 *
 * The scanner measures named bodies only — closures and arrow functions are
 * skipped, an argument to a call site rather than a unit someone navigates to.
 * QUALITY-65 (assessment F33, 2026-12-14) measured that hole and chose to keep
 * it, named: 2 closures sat over the limit (modules/content/src/entries/
 * entry-write.php 78 lines, modules/content/src/content/content.php 56), a
 * hidden mass of 134 lines. The exception is pinned by
 * testTheRuleDocumentsNameTheCallbackException — the hole may stay open, it
 * may not drift back into invisibility.
 */
final class CodeLengthRuleTest extends TestCase
{
    private const BASELINE = 'tests/baselines/code-length.txt';
    private const ROOTS = ['core/', 'modules/', 'cli/'];

    public function testTheLimitComesFromTheRuleDocument(): void
    {
        $this->assertGreaterThan(0, $this->ruleLimit(), 'AGENTS.md must state the limit in the form "Max N lines per method"');
    }

    public function testTheRuleDocumentsNameTheCallbackException(): void
    {
        // QUALITY-65 (assessment F33), option 2: the gates measure named
        // bodies only and the anonymous-callback hole stays open — so the
        // exception must be named in the rule documents, in this exact
        // phrase. If the sentence is dropped anywhere, this test reddens:
        // the hole may stay, it may not become invisible again.
        foreach (['AGENTS.md', '.agents/rules/php.md'] as $doc) {
            $this->assertStringContainsString(
                'anonymous callbacks are not measured',
                (string) file_get_contents($this->repoRoot() . '/' . $doc),
                $doc . ' must name the callback exception (QUALITY-65)'
            );
        }
    }

    public function testNoBodyExceedsTheLimitUnlessItIsListed(): void
    {
        $limit = $this->ruleLimit();
        $baseline = $this->baseline();
        $measured = $this->measureBodies();

        $this->assertNotEmpty($baseline, 'the baseline is empty — with 44 measured debt entries that would make this test pass vacuously');

        $new = [];
        foreach ($measured as $key => $lines) {
            if ($lines > $limit && !isset($baseline[$key])) {
                $new[] = $key . ' — ' . $lines . ' lines (limit ' . $limit . ')';
            }
        }

        $this->assertSame(
            [],
            $new,
            "new bodies over the AGENTS.md limit — split them, or list the reason in " . self::BASELINE . " (a listing is a debt record, not an approval):\n"
                . implode("\n", $new)
        );
    }

    public function testTheBaselineCarriesNoStaleEntry(): void
    {
        $limit = $this->ruleLimit();
        $measured = $this->measureBodies();
        $stale = [];

        foreach ($this->baseline() as $key => $listedLines) {
            if (!isset($measured[$key])) {
                $stale[] = $key . ' — no longer exists; delete its line in ' . self::BASELINE;
            } elseif ($measured[$key] <= $limit) {
                $stale[] = $key . ' — now ' . $measured[$key] . ' lines, inside the limit; delete its line in ' . self::BASELINE;
            } elseif ($measured[$key] < $listedLines) {
                $stale[] = $key . ' — measured ' . $measured[$key] . ', listed ' . $listedLines . '; correct the number in ' . self::BASELINE;
            }
        }

        $this->assertSame([], $stale, "the baseline only shrinks — it does not:\n" . implode("\n", $stale));
    }

    /**
     * The limit as the rule document states it (AGENTS.md), not as a constant
     * duplicated here.
     */
    private function ruleLimit(): int
    {
        $agents = (string) file_get_contents($this->repoRoot() . '/AGENTS.md');

        if (!preg_match('/[Mm]ax(?:\s+\d+)?\s+(\d+)\s+lines per method/', $agents, $m)) {
            $this->fail('AGENTS.md no longer states the method-length limit as "Max N lines per method" — update this test to read wherever the rule now lives.');
        }

        return (int) $m[1];
    }

    /**
     * @return array<string,int> "<path>::<method>" => body lines
     */
    private function measureBodies(): array
    {
        $bodies = [];

        foreach (self::ROOTS as $root) {
            foreach ($this->trackedPhp($root) as $path) {
                foreach ($this->bodiesIn($this->repoRoot() . '/' . $path) as $name => $lines) {
                    $bodies[$path . '::' . $name] = $lines;
                }
            }
        }

        return $bodies;
    }

    /**
     * Named methods and functions of one file, keyed by name. Closures and
     * arrow functions are skipped — they are an argument to a call site, not a
     * unit someone navigates to by name.
     *
     * @return array<string,int>
     */
    private function bodiesIn(string $file): array
    {
        $tokens = token_get_all((string) file_get_contents($file));
        $lines = [];
        $last = 1;
        foreach ($tokens as $i => $token) {
            if (is_array($token)) {
                $last = $token[2];
            }
            $lines[$i] = $last;
        }

        $count = count($tokens);
        $found = [];

        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
                continue;
            }

            $name = null;
            $openParen = null;
            for ($k = $i + 1; $k < $count; $k++) {
                if (is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) {
                    continue;
                }
                if (is_array($tokens[$k]) && $tokens[$k][0] === T_STRING) {
                    $name = $tokens[$k][1];
                    continue;
                }
                if (!is_array($tokens[$k]) && $tokens[$k] === '(') {
                    $openParen = $k;
                }
                break;
            }
            if ($name === null || $openParen === null) {
                continue;
            }

            $open = null;
            for ($k = $openParen; $k < $count; $k++) {
                if (!is_array($tokens[$k]) && $tokens[$k] === '{') {
                    $open = $k;
                    break;
                }
                if (!is_array($tokens[$k]) && $tokens[$k] === ';') {
                    break; // abstract / interface method: no body to measure
                }
            }
            if ($open === null) {
                continue;
            }

            $depth = 0;
            for ($k = $open; $k < $count; $k++) {
                if (is_array($tokens[$k])) {
                    continue;
                }
                if ($tokens[$k] === '{') {
                    $depth++;
                } elseif ($tokens[$k] === '}') {
                    $depth--;
                    if ($depth === 0) {
                        $found[$name] = $lines[$k] - $lines[$open] + 1;
                        break;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @return array<string,int>
     */
    private function baseline(): array
    {
        $file = $this->repoRoot() . '/' . self::BASELINE;
        $this->assertFileExists($file, 'the ratchet needs its baseline file');

        $entries = [];
        foreach (preg_split('/\R/', (string) file_get_contents($file)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!preg_match('/^(.+::[A-Za-z0-9_]+)\s+(\d+)$/', $line, $m)) {
                $this->fail('unparsable baseline line in ' . self::BASELINE . ': "' . $line . '"');
            }
            $entries[$m[1]] = (int) $m[2];
        }

        return $entries;
    }

    /**
     * @return list<string>
     */
    private function trackedPhp(string $prefix): array
    {
        $root = $this->repoRoot();
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root . '/' . $prefix, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = ltrim(str_replace($root, '', $file->getPathname()), '/');
            }
        }
        sort($files);

        return $files;
    }

    private function repoRoot(): string
    {
        return BASE_PATH;
    }
}
