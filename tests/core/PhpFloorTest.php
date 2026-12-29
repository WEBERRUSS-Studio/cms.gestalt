<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The PHP floor is promised in four places and measured here to be the same number.
 *
 * The floor is 8.3, raised from 8.2 on 2026-12-11 — QUALITY-45's decision, recorded
 * in the task row and the changelog. The two clocks that forced it: PHP 8.2's security
 * support ends 31 December 2026 (php.net supported-versions table, read 2026-12-11 —
 * 19 days out at the decision), and every day the floor is not executed, a
 * dependency-free product can silently acquire an 8.3+ idiom. 8.3 is what the live
 * site runs (8.3.33, measured 2026-12-10) and what the site-parity image is built
 * for; the floor raised to it needs no code change because the suite was already
 * 8.2-clean (the 8.2 matrix leg was green on every PR head before the raise).
 * The support horizon bought: 8.3's security support runs to 31 December 2027 —
 * the same question is due again before that date, and by then the live site is
 * expected to have moved on (the floor follows the live site, not the newest branch).
 *
 * The four places:
 *
 *  - `composer.json`  → `"php": ">=8.3"`
 *  - `README.md`      → "PHP 8.3+ (strict types, PSR-12) — the CI matrix executes
 *                       8.3 (the floor) and 8.4"
 *  - `phpstan.neon.dist` → `phpVersion: 80300` — the analyser is told the floor, not
 *                       the version its runner happens to have
 *  - `.github/workflows/ci.yml` → the matrix `php: ['8.3', '8.4']` — the floor leg
 *                       runs on every PR head and on main; no custom image is needed
 *                       (GitHub-hosted runners install the matrix version), which is
 *                       why the Gitea-era `ci/ensure-ci-image.sh` act this test used
 *                       to name is gone from the critical path
 *
 * What is NOT checked here, and why: whether the suite passes on the floor runtime —
 * that is the matrix leg's job, and the PR head's run is the evidence. The
 * re-runnable container harness (tar the tree into `php:8.3-cli`, install git + intl,
 * run the suite) stays available for a runtime the matrix does not name — e.g. the
 * agent container's 8.5. The measurement that justified keeping the code floor-ready
 * through the raise: 2026-12-10 on PHP 8.2.36, 2,237 tests with one failure
 * (`PreviewTest` stat-cache read, fixed in QUALITY-37's row) — recorded here because
 * it is the evidence that a floor move needs no code change, not a current promise.
 */
final class PhpFloorTest extends TestCase
{
    /** The floor as `composer.json` states it: major.minor. */
    private function composerFloor(): array
    {
        $composer = json_decode((string) file_get_contents(BASE_PATH . '/composer.json'), true);
        $this->assertIsArray($composer, 'composer.json must be readable JSON');
        $constraint = (string) ($composer['require']['php'] ?? '');
        $this->assertMatchesRegularExpression(
            '/^>=\s*\d+\.\d+$/',
            $constraint,
            "composer.json's php constraint must state a floor (\">=8.N\"), found: {$constraint}"
        );
        preg_match('/>=(\d+)\.(\d+)/', $constraint, $m);

        return [(int) $m[1], (int) $m[2]];
    }

    public function testTheAnalyserIsToldTheFloorThePackagePromises(): void
    {
        [$major, $minor] = $this->composerFloor();
        $neon = (string) file_get_contents(BASE_PATH . '/phpstan.neon.dist');

        $this->assertMatchesRegularExpression(
            '/phpVersion:\s*\d{5}/',
            $neon,
            'phpstan.neon.dist must state phpVersion — without it the analyser assumes its own '
                . 'runtime, and the floor stops being checked anywhere'
        );
        preg_match('/phpVersion:\s*(\d{5})/', $neon, $m);
        $version = (int) $m[1];
        $analysedMajor = intdiv($version, 10000);
        $analysedMinor = intdiv($version % 10000, 100);

        $this->assertSame(
            [$major, $minor],
            [$analysedMajor, $analysedMinor],
            "composer promises PHP {$major}.{$minor} but phpstan.neon.dist analyses against "
                . "{$analysedMajor}.{$analysedMinor} (phpVersion: {$version}) — one of the two is "
                . 'wrong, and the analyser is the one that can see an API the floor does not have'
        );
    }

    public function testThePublicMirrorActuallyRunsTheFloor(): void
    {
        [$major, $minor] = $this->composerFloor();
        $workflow = (string) file_get_contents(BASE_PATH . '/.github/workflows/ci.yml');

        $this->assertMatchesRegularExpression(
            '/php:\s*\[[^\]]*\]/',
            $workflow,
            'the mirror CI must carry a php matrix — it is the only place the floor is executed'
        );
        preg_match('/php:\s*\[([^\]]*)\]/', $workflow, $m);
        preg_match_all('/[\'"](\d+\.\d+)[\'"]/', $m[1], $versions);

        $this->assertContains(
            "{$major}.{$minor}",
            $versions[1],
            'the mirror matrix runs ' . implode(', ', $versions[1]) . " — it does not include the "
                . "floor composer promises ({$major}.{$minor}), so nothing executes the floor"
        );
    }

    public function testTheReadmePromisesTheSameFloorEverywhereItStatesOne(): void
    {
        // Every stated floor, not "somewhere in the file contains the right one":
        // measured 2026-12-10, a `containsString` version of this assertion passed
        // while the README had been changed to promise 8.3+ in one of its two
        // places — the other one kept it green. A promise stated twice is one
        // promise, so both statements have to agree.
        [$major, $minor] = $this->composerFloor();
        $readme = (string) file_get_contents(BASE_PATH . '/README.md');
        preg_match_all('/PHP (\d+)\.(\d+)\+/', $readme, $hits, PREG_SET_ORDER);

        $this->assertNotSame(
            [],
            $hits,
            "README states no PHP floor at all — composer requires {$major}.{$minor}+"
        );
        foreach ($hits as $hit) {
            $this->assertSame(
                [$major, $minor],
                [(int) $hit[1], (int) $hit[2]],
                "README promises PHP {$hit[1]}.{$hit[2]}+ in one place and composer requires "
                    . "{$major}.{$minor}+ — the product statement and the install check must be "
                    . 'the same number'
            );
        }
    }

    public function testTheLandingCopyPromisesTheComposerFloor(): void
    {
        [$major, $minor] = $this->composerFloor();
        $paths = [
            'extensions/default-design/templates/landing.php',
            'content/00.landing/index.md',
        ];

        foreach ($paths as $path) {
            $copy = (string) file_get_contents(BASE_PATH . '/' . $path);
            preg_match_all('/PHP (\d+)\.(\d+)\+/', $copy, $hits, PREG_SET_ORDER);

            $this->assertNotSame(
                [],
                $hits,
                "{$path} states no PHP floor — composer requires {$major}.{$minor}+"
            );
            foreach ($hits as $hit) {
                $this->assertSame(
                    [$major, $minor],
                    [(int) $hit[1], (int) $hit[2]],
                    "{$path} promises PHP {$hit[1]}.{$hit[2]}+ while composer requires {$major}.{$minor}+"
                );
            }
        }
    }

    public function testTheFloorIsNotWiderThanWhatIsMeasured(): void
    {
        // A floor below the oldest version anything executes is a promise nobody
        // checks. Measured 2026-12-11: the matrix (8.3, 8.4) and the site-parity
        // image (8.3) are the runtimes the repository can name, and 8.3 is the
        // oldest of them — so the floor may not drop below it. (The 2026-12-11
        // raise 8.2→8.3 was QUALITY-45's decision, recorded in the task row; this
        // assertion only refuses a floor that no artifact tests.)
        [$major, $minor] = $this->composerFloor();
        $workflow = (string) file_get_contents(BASE_PATH . '/.github/workflows/ci.yml');
        preg_match_all('/[\'"](\d+)\.(\d+)[\'"]/', $workflow, $versions, PREG_SET_ORDER);

        $runtimes = array_map(static fn (array $m): array => [(int) $m[1], (int) $m[2]], $versions);
        $this->assertNotSame(
            [],
            $runtimes,
            'no PHP version is named anywhere in the mirror workflow — the matrix regex above '
                . 'would have failed first, but say so plainly if it ever changes shape'
        );
        foreach ($runtimes as [$wmaj, $wmin]) {
            $this->assertTrue(
                [$major, $minor] <= [$wmaj, $wmin],
                "the floor {$major}.{$minor} is older than every runtime the mirror names "
                    . "($wmaj.$wmin) — nothing would execute it"
            );
        }
    }
}
