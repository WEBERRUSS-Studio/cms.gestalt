<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The PHP floor is promised in four places and measured here to be the same number.
 *
 * QUALITY-37 (2026-12-10), measured because the promise had never been checked:
 *
 *  - `composer.json`  → `"php": ">=8.2"`
 *  - `README.md`      → "PHP 8.2+ (strict types, PSR-12) — developed on 8.2, the CI
 *                       image is built from 8.4"
 *  - `phpstan.neon.dist` → `phpVersion: 80228` — the analyser is told the floor, not
 *                       the version its runner happens to have
 *  - `.github/workflows/ci.yml` → the public mirror's matrix `php: ['8.2', '8.4']`
 *
 * What is NOT checked here, and why: the canonical forge pipeline (`.gitea/workflows/ci.yml`)
 * runs one job on the `ci-php` runner label, whose image ships a single PHP (8.4). A
 * floor leg there needs a second image — `ci/ensure-ci-image.sh 8.2` builds
 * `gestalt/php-ci:8.2` from the same Dockerfile, and the runner label is host-side
 * configuration, so it is an operator act, not a repository change. That act is
 * recorded in the row with the measurement that makes it worth taking.
 *
 * The measurement behind this row (re-runnable, no daemon config needed):
 *
 *     tar --exclude=node_modules --exclude=.cache -cf - . \
 *       | docker run --rm -i php:8.2-cli sh -c 'mkdir -p /w && tar -xf - -C /w \
 *         && apt-get update -qq && apt-get install -y -qq git libicu-dev \
 *         && docker-php-ext-install -j4 intl && git config --global --add safe.directory "*" \
 *         && cd /w && php vendor/bin/phpunit'
 *
 * Measured 2026-12-10 on PHP 8.2.36: 2 237 tests, and the only failure was
 * `PreviewTest::testAnExistingWorldReadableKeyIsTightenedOnNextUse` — a test that
 * read the file mode from PHP's stat cache, which 8.2.36 does not invalidate on
 * chmod while 8.4.28 does (the product tightened the key correctly on both; a
 * third read after `clearstatcache()` proves it). Fixed in that row. `SecurityAuditGateTest`
 * fails in this harness on 8.2 **and** on 8.4 alike: the bare image has no composer,
 * which is the harness's missing tool, not the floor.
 *
 * PHP 8.2's security support ends 31 December 2026 (php.net supported-versions
 * table, read 2026-12-10) — 21 days after this measurement. Keeping the floor at
 * 8.2 and raising it to 8.3 (what the live site runs: 8.3.33, and what the
 * `ci-php-site` image is built for) are both defensible; the choice is the
 * owner's, and this test keeps whichever one is chosen from being stated twice
 * with two different numbers.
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

    public function testTheFloorIsNotWiderThanWhatIsMeasured(): void
    {
        // A floor below the oldest version anything executes is a promise nobody
        // checks. Measured 2026-12-10: the mirror matrix and the site-parity image
        // are the two runtimes the repository can name, and 8.2 is the oldest of
        // them — so the floor may not drop below it. (Raising it is the owner's
        // decision; this assertion only refuses a floor that no artifact tests.)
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
