<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * The file-size ratchet (QUALITY-07) — the method rule seen at file scale.
 *
 * CodeLengthRuleTest keeps single bodies under the AGENTS.md limit — for PHP only
 * (its ROOTS are core/, modules/ and cli/ since QUALITY-99). The JS analogue arrived on 2026-12-10
 * (tests/panelFunctionLength.test.js, QUALITY-30) and measured app.js at 292
 * named functions, 85 of them over the 30-line rule, median 17: the average was
 * healthy, which is how a maximum went unmeasured for the whole life of the panel.
 * The file is still 9 790 lines (measured on `main` @ 68f9bf3c; it was 11 155 when
 * this test was written, and the waves that brought it down are recorded in
 * tests/baselines/file-length.txt). The house rule this protects is "small context
 * windows" — that is a statement about FILES,
 * not only functions, and until now nothing measured it: nothing failed when
 * someone added a 300-line subsystem to the inside of an existing monolith.
 *
 * The measure is total physical lines of the tracked file (blank lines and
 * comments included): a contributor navigating a file pays for all of it, and
 * a metric that excludes comments can be gamed by removing comments.
 *
 * Scope: the seven first-party roots AND the top-level sources the checkout
 * itself carries (`index.php`, `router.php` — a root-level scan is the only
 * way to cover them; a directory-only scope would miss the front door).
 * `cli/` joined on 2026-12-17 (QUALITY-99): the AGENTS.md ceiling states no
 * carve-out, and the command layer had grown out of the ratchet — 638 lines
 * measured in one command file, absent from both baselines.
 * `css/` joined the roots on 2026-12-12 (GODFILE-18): the frontend
 * stylesheets, split out of the top-level `style.css` that this test used to
 * name as its top-level example — the row is gone, the split files are
 * measured like every other source.
 *
 * The ceiling comes from AGENTS.md ("Max N lines per file"), the same no-drift
 * shape as the method test. Existing debt lives in
 * tests/baselines/file-length.txt and, as with every ratchet here, the list
 * bites in both directions: a file above the ceiling that is NOT listed fails;
 * a listed file that shrank below the ceiling, vanished, or whose number no
 * longer matches the measurement also fails, naming the line to fix.
 *
 * Vendored minified assets (*.min.js, *.min.css) are excluded: they are not
 * first-party code and nobody will split them — `panel/assets/lucide.min.js`
 * is an upstream artifact, and counting it would put an upstream release note
 * in charge of this suite.
 */
final class FileCohesionRuleTest extends TestCase
{
    private const BASELINE = 'tests/baselines/file-length.txt';
    // DES-06 moved the starter stylesheets into the default-design package:
    // the old css/ root is gone, and the extensions/ root scans what moved.
    private const ROOTS = ['core/', 'modules/', 'extensions/', 'api/', 'panel/', 'site/', 'cli/'];
    private const EXTENSIONS = ['php', 'js', 'css'];

    public function testTheCeilingComesFromTheRuleDocument(): void
    {
        $this->assertGreaterThan(0, $this->ruleCeiling(), 'AGENTS.md must state the file ceiling in the form "Max N lines per file"');
    }

    public function testNoFileExceedsTheCeilingUnlessItIsListed(): void
    {
        $ceiling = $this->ruleCeiling();
        $baseline = $this->baseline();
        $measured = $this->measureFiles();

        // The vacuity guard, reshaped 2026-12-12 (GODFILE-22 stage 4, issue
        // #193): app.js — the last debt entry — came inside the ceiling, so
        // the debt list ends empty for the first time. What must not pass
        // vacuously is the MEASUREMENT, not the list: an empty scan surface
        // (a broken glob, a missed root) would make this test pass with
        // nothing measured, so the guard now sits on the measured files.
        $this->assertNotEmpty(
            $measured,
            'the scan measured no files — a broken measureFiles() would make this test pass vacuously',
        );

        $new = [];
        foreach ($measured as $path => $lines) {
            if ($lines > $ceiling && !isset($baseline[$path])) {
                $new[] = $path . ' — ' . $lines . ' lines (ceiling ' . $ceiling . ')';
            }
        }

        $this->assertSame(
            [],
            $new,
            "new files over the AGENTS.md ceiling — split them, or list the debt in " . self::BASELINE . " (a listing is a debt record, not an approval):\n"
                . implode("\n", $new)
        );
    }

    public function testTheBaselineCarriesNoStaleEntry(): void
    {
        $ceiling = $this->ruleCeiling();
        $measured = $this->measureFiles();
        $stale = [];

        foreach ($this->baseline() as $path => $listedLines) {
            if (!isset($measured[$path])) {
                $stale[] = $path . ' — no longer exists; delete its line in ' . self::BASELINE;
            } elseif ($measured[$path] <= $ceiling) {
                $stale[] = $path . ' — now ' . $measured[$path] . ' lines, inside the ceiling; delete its line in ' . self::BASELINE;
            } elseif ($measured[$path] !== $listedLines) {
                $stale[] = $path . ' — measured ' . $measured[$path] . ', listed ' . $listedLines . '; correct the number in ' . self::BASELINE;
            }
        }

        $this->assertSame([], $stale, "the baseline only shrinks — it does not:\n" . implode("\n", $stale));
    }

    /**
     * The ceiling as the rule document states it (AGENTS.md), not a constant
     * duplicated here — the ruleLimit() shape of CodeLengthRuleTest.
     */
    private function ruleCeiling(): int
    {
        $agents = (string) file_get_contents($this->repoRoot() . '/AGENTS.md');

        if (!preg_match('/[Mm]ax\s+(\d+)\s+lines per file/', $agents, $m)) {
            $this->fail('AGENTS.md no longer states the file-size ceiling as "Max N lines per file" — update this test to read wherever the rule now lives.');
        }

        return (int) $m[1];
    }

    /**
     * @return array<string,int> "<path>" => physical lines
     */
    private function measureFiles(): array
    {
        $sizes = [];

        foreach ($this->trackedSources('') as $path) {
            $sizes[$path] = $this->physicalLines($path);
        }
        foreach (self::ROOTS as $root) {
            foreach ($this->trackedSources($root) as $path) {
                $sizes[$path] = $this->physicalLines($path);
            }
        }

        return $sizes;
    }

    private function physicalLines(string $path): int
    {
        $contents = (string) file_get_contents($this->repoRoot() . '/' . $path);
        // Physical lines: every "\n" plus a final line without one —
        // measured, file-service.php has no trailing newline and reads 689, not wc's 688.
        return substr_count($contents, "\n") + (str_ends_with($contents, "\n") ? 0 : 1);
    }

    /**
     * Tracked first-party sources under one root ('' = top level only, not
     * recursive); vendored minified assets are excluded (see the class docblock).
     *
     * @return list<string>
     */
    private function trackedSources(string $prefix): array
    {
        $root = $this->repoRoot();
        $files = [];
        $flags = \FilesystemIterator::SKIP_DOTS;
        if ($prefix === '') {
            $children = new \FilesystemIterator($root, $flags);
        } else {
            $children = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $prefix, $flags)
            );
        }

        foreach ($children as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            $name = $file->getFilename();
            if (str_contains($name, '.min.')) {
                continue;
            }
            if (in_array($file->getExtension(), self::EXTENSIONS, true)) {
                $files[] = str_replace('\\', '/', $path);
            }
        }

        return $files;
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
            if (!preg_match('/^(\S+)\s+(\d+)$/', $line, $m)) {
                $this->fail('unparsable baseline line in ' . self::BASELINE . ': "' . $line . '"');
            }
            $entries[$m[1]] = (int) $m[2];
        }

        return $entries;
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 2);
    }
}
