<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Cache;
use gestalt\tests\Support\ScaleFixture;
use gestalt\tests\TestCase;

/**
 * The flat-file scale ceiling as one monitored threshold — QUALITY-03.
 *
 * `project.md` promises the system is "purpose-built for lean projects": small to
 * mid-sized sites, and a database can attach as an extension hook when data outgrows
 * flat files. Neither half was falsifiable: no test said "N entries still render within
 * X ms", so exceeding the ceiling landed on a live site instead of in CI
 * (.agents/audits/2026-12-05-architecture-assessment.md § 5, R3). This test is the
 * tripwire: when it fails, the promise no longer holds at the measured scale and the
 * database hook becomes due again — the failure message says exactly that.
 *
 * ## The fixture
 *
 * N = 300 — the top of the assessment's provisional assumption ("≤ few hundred
 * entries", § 2 constraint table). Generated at runtime into the suite's scratch
 * content root (tests/bootstrap.php points CONTENT_DIR at a fresh copy under
 * tests/tmp/): 300 collection entries, 300 page directories, and 240 revision files
 * (30 entries × 8 revisions — a realistic edit pattern: some entries are edited,
 * most are not). Decisions 0014/0016 apply: the test never writes versioned content
 * or the site config; the generated fixture lives and dies inside one test class,
 * and every cache key it touches is flushed afterwards. The fixture is generated
 * (measured: ~30 ms) rather than committed to tests/fixtures/ — 840 versioned files
 * would themselves be content the suite copies into every scratch tree.
 *
 * Since QUALITY-49 the generation and the path operations live in
 * tests/Support/ScaleFixture.php — one generation, two consumers: this gate and
 * bin/perf-report.php (the published face). The numbers the report publishes and
 * the bounds this test enforce are measured over the same shape, with the same
 * calls, under the same cold/warm protocol.
 *
 * ## The three O(n) paths (assessment § 5, R3)
 *
 * 1. Page-list render — the router's content-directory scan (core/router.php,
 *    'content_directories', 1 h cache), uncached and cached, plus one cached page
 *    render through the real slug.
 * 2. Global search — the api/search.php path: Search::results() over the fixture
 *    collection, cold (scan + parse + score) and warm (cached entries + score).
 * 3. Collection entry list — Collection::entries()->toArray(), cold and warm — with
 *    the revision walk (Revision::getHistory over 30 × 8 files) as the revision-cost
 *    leg of the same path.
 *
 * ## Baseline — measured 2026-12-06, N = 300
 *
 * Host: PHP 8.5.13 CLI (dev machine), median of 5 runs per path. Bounds are the
 * baseline times a CI-headroom factor (5–8×): the gate catches structural
 * regressions (a lost cache, a new per-entry file walk, quadratic growth) and
 * tolerates a slower, noisier CI runner. A bound that CI chronically approaches is
 * re-measured on the CI runner — the test is never deleted because it is loud.
 *
 * | Path                          | Baseline | Bound  | Factor |
 * | ----------------------------- | -------- | ------ | ------ |
 * | Page-list scan, uncached      |   0.97 ms|  8 ms  |   8×   |
 * | Page-list, cached             |   0.27 ms|  2 ms  |   7×   |
 * | Page render, cached           |   0.58 ms|  4 ms  |   7×   |
 * | Search, cold (scan+parse)     |  81.9 ms |400 ms  |   5×   |
 * | Search, warm (score only)     |   5.7 ms | 35 ms  |   6×   |
 * | Entry list, cold              |  79.9 ms |400 ms  |   5×   |
 * | Entry list, warm              |   4.1 ms | 25 ms  |   6×   |
 * | Revision history 30 × 8       |   2.0 ms | 15 ms  |   7×   |
 *
 * ## Re-measurement — 2026-12-11, FORMAT-04 hard cut
 *
 * The fixture moved from `===` blocks to frontmatter, and with it the parse
 * path the cold paths sit on. Measured directly at N = 300 (PHP 8.5.13 CLI,
 * 20 iterations each, same host as the baseline): frontmatter parse 0.75 ms
 * per 300 entries (0.0025 ms/entry) against the `===` regex path's 1.47 ms
 * (0.0049 ms/entry) — the YAML path is ~2× faster, so the cold-path baselines
 * move DOWN and the bounds hold as they are; none is raised. Suite run after
 * the cut: 8 tests, 22 assertions, green, ~1.1 s total. If a future bound
 * breaks, the database-hook promise is reopened by decision — the row above
 * is the record, not a threshold to nudge.
 *
 * ## Bound re-derivation — 2026-12-14, QUALITY-68 (assessment F35)
 *
 * The 5–8× headroom factors above were dev-host guesses about a machine that
 * never enforces anything. The bounds are now derived from the enforcing
 * machine: five CI runs of `bin/perf-report.php --json` + this test on the
 * GitHub-hosted runner (2026-12-14, logs on the QUALITY-68 sampling branch)
 * and the dev host the same day. The factor rule, stated once:
 *
 * **Each bound is the two-significant-figure value at or above twice the
 * median of the five CI-runner runs — the smallest factor that stayed green
 * across all five runs, with a regression that doubles any path pushing the
 * median past the bound. Runner noise (the five observed medians, worst case
 * included) stays under it.** The runner medians, maxima and the dev-host
 * same-day table travel in `docs/performance.md`.
 *
 * | Path                       | Runner median | Runner max | Bound (was) |
 * | -------------------------- | ------------- | ---------- | ----------- |
 * | Page-list scan, uncached   |     1.63 ms   |   3.21 ms  | 3.5 (8)     |
 * | Page-list, cached          |     1.45 ms   |   1.82 ms  | 3.0 (2)     |
 * | Page render, cached        |     0.48 ms   |   0.77 ms  | 1.0 (4)     |
 * | Search, cold               |   160.7 ms    | 184.2 ms   | 330 (400)   |
 * | Search, warm               |     7.51 ms   |  10.7 ms   | 16 (35)     |
 * | Entry list, cold           |   159.0 ms    | 189.3 ms   | 320 (400)   |
 * | Entry list, warm           |     5.70 ms   |   7.95 ms  | 12 (25)     |
 * | Revision history 30 × 8    |     2.49 ms   |   3.47 ms  | 5.0 (15)    |
 *
 * The page-list bound moved UP (2 → 3.0): the runner's cached scan is slower
 * than the dev host's, and a bound under the noise floor would trip on noise.
 * That is the rule working, not failing. A planted 3× regression on the
 * entry-list-warm path (usleep inside the fixture's listEntries) reddens the
 * warm bound locally — measured, then reverted.
 *
 * Structural gate: the cached page-list path must stay at least 2× faster than the
 * uncached path (measured best-of-5 ratio: 3.3×). This is what makes "disabling the
 * page-list cache" fail the test — without the cache, every frontend request pays
 * the scan again and the ratio collapses to ~1. The ratio is asserted on minima
 * (best case), which is the noise-resistant side of the comparison.
 *
 * The ratio test skips under coverage instrumentation (CI's PHPUnit Coverage job
 * runs with -d pcov.enabled=1): per-call instrumentation overhead compresses the
 * fast path disproportionately — measured 1.9× under PCOV on 2026-12-06 vs 3.3×
 * uninstrumented, below the 2× gate. Timing under instrumentation is noise, not
 * signal; the uninstrumented PHPUnit job remains the enforcing gate for every
 * assertion in this file, bounds included.
 *
 * Every bound assertion also asserts the measurement's correctness (300 search hits,
 * 300 list entries, 240 revisions, a 404 for the unresolved slug, a 200 for the
 * resolved page) — a bound measured over a broken fixture would gate nothing.
 */
final class ScaleTripwireTest extends TestCase
{
    private const RUNS = 5;
    private const BASELINE_DATE = '2026-12-06';

    // Public so bin/perf-report.php (QUALITY-49) reports the medians against
    // the gate's own bounds — one source, no drift between gate and report.
    // QUALITY-68 (2026-12-14): re-derived from five CI-runner runs — the
    // factor rule and the measurement tables are in the header above and in
    // docs/performance.md.
    public const BOUND_PAGE_SCAN_UNCACHED_MS = 3.5;
    public const BOUND_PAGE_LIST_CACHED_MS = 3.0;
    public const BOUND_PAGE_RENDER_CACHED_MS = 1.0;
    public const BOUND_SEARCH_COLD_MS = 330.0;
    public const BOUND_SEARCH_WARM_MS = 16.0;
    public const BOUND_ENTRY_LIST_COLD_MS = 320.0;
    public const BOUND_ENTRY_LIST_WARM_MS = 12.0;
    public const BOUND_REVISION_HISTORY_MS = 5.0;

    private const BASELINE_PAGE_SCAN_UNCACHED_MS = 0.97;
    private const BASELINE_PAGE_LIST_CACHED_MS = 0.27;
    private const BASELINE_PAGE_RENDER_CACHED_MS = 0.58;
    private const BASELINE_SEARCH_COLD_MS = 81.9;
    private const BASELINE_SEARCH_WARM_MS = 5.7;
    private const BASELINE_ENTRY_LIST_COLD_MS = 79.9;
    private const BASELINE_ENTRY_LIST_WARM_MS = 4.1;
    private const BASELINE_REVISION_HISTORY_MS = 2.0;

    private static ?ScaleFixture $fixture = null;

    /** @var array<string, mixed>|null */
    private static ?array $savedConfig = null;

    public static function setUpBeforeClass(): void
    {
        // DES-06: the fixture pages render through the starter design, which
        // lives in the default-design package and resolves only under the
        // fresh-install trust shape (the suite shares one process-wide app
        // config; an earlier test's write can have dropped the list).
        $property = new \ReflectionProperty(\gestalt\Application::class, 'config');
        self::$savedConfig = (array) $property->getValue(app());
        $config = self::$savedConfig;
        $config['extensions']['verified'] = ['default-design'];
        $property->setValue(app(), $config);
        \gestalt\ExtensionManager::instance()->discover();

        self::$fixture = new ScaleFixture(
            CONTENT_COLLECTIONS_DIR,
            CONTENT_REVISIONS_DIR,
            CONTENT_DIR,
        );
        self::$fixture->generate();
    }

    public static function tearDownAfterClass(): void
    {
        self::$fixture?->remove();
        self::$fixture = null;
        if (self::$savedConfig !== null) {
            (new \ReflectionProperty(\gestalt\Application::class, 'config'))->setValue(app(), self::$savedConfig);
            \gestalt\ExtensionManager::instance()->discover();
            self::$savedConfig = null;
        }
        Cache::instance()->flush();
    }

    // ========================
    // Path 1 — page-list render (router scan, cached and uncached)
    // ========================

    public function testPageListScanUncachedStaysWithinScaleBound(): void
    {
        $stats = ScaleFixture::measure(function (): void {
            Cache::instance()->forget('content_directories');
            $response = ScaleFixture::route('/scalepage-does-not-exist');
            if ($response->getStatusCode() !== 404) {
                throw new \RuntimeException('unresolved slug must answer 404, got ' . $response->getStatusCode());
            }
        }, self::RUNS);

        $this->assertWithinBound(
            'page-list scan (uncached)',
            $stats['median'],
            self::BOUND_PAGE_SCAN_UNCACHED_MS,
            self::BASELINE_PAGE_SCAN_UNCACHED_MS
        );
    }

    public function testCachedPageListStaysWithinBoundAndOutpacesScan(): void
    {
        if (self::coverageInstrumented()) {
            $this->markTestSkipped(
                'The cached/uncached timing ratio is not meaningful under coverage instrumentation: '
                . 'PCOV per-call overhead compresses the fast path (1.9× measured under PCOV on '
                . '2026-12-06 vs 3.3× uninstrumented, below the 2× gate). The uninstrumented '
                . 'PHPUnit job enforces this gate.'
            );
        }

        // Warm the list cache once, outside every timed region.
        ScaleFixture::route('/scalepage-does-not-exist');

        $cached = ScaleFixture::measure(function (): void {
            $response = ScaleFixture::route('/scalepage-does-not-exist');
            if ($response->getStatusCode() !== 404) {
                throw new \RuntimeException('unresolved slug must answer 404, got ' . $response->getStatusCode());
            }
        }, self::RUNS);

        $this->assertWithinBound(
            'page-list (cached)',
            $cached['median'],
            self::BOUND_PAGE_LIST_CACHED_MS,
            self::BASELINE_PAGE_LIST_CACHED_MS
        );

        // Structural gate — the cache must pay for itself. Measured best-of-5 ratio
        // 3.3× (2026-12-06); disabling the router's content-directory cache collapses
        // it to ~1 and this assertion is the non-vacuity proof the DoD asks for.
        $uncached = ScaleFixture::measure(function (): void {
            Cache::instance()->forget('content_directories');
            ScaleFixture::route('/scalepage-does-not-exist');
        }, self::RUNS);

        $this->assertLessThan(
            $uncached['min'] / 2,
            $cached['min'],
            sprintf(
                'The page-list cache stopped paying for itself: cached best %.2f ms vs uncached best %.2f ms '
                . '(cached must stay below uncached/2; measured ratio 3.3× on %s). If the router cache was '
                . 'disabled or regressed, every frontend request pays the content-directory scan again.',
                $cached['min'],
                $uncached['min'],
                self::BASELINE_DATE
            )
        );
    }

    public function testCachedPageRenderStaysWithinScaleBound(): void
    {
        // The list cache must be warm for this to measure a cached render.
        ScaleFixture::route('/scalepage-042');

        $stats = ScaleFixture::measure(function (): void {
            $response = ScaleFixture::route('/scalepage-042');
            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException('fixture page must render, got ' . $response->getStatusCode());
            }
        }, self::RUNS);

        $this->assertWithinBound(
            'page render (cached list)',
            $stats['median'],
            self::BOUND_PAGE_RENDER_CACHED_MS,
            self::BASELINE_PAGE_RENDER_CACHED_MS
        );
    }

    // ========================
    // Path 2 — global search (the api/search.php path)
    // ========================

    public function testSearchColdOverThreeHundredEntriesStaysWithinScaleBound(): void
    {
        $hits = 0;
        $stats = ScaleFixture::measure(function () use (&$hits): void {
            Cache::instance()->flush();
            $hits = self::$fixture->search(ScaleFixture::N_ENTRIES);
        }, self::RUNS);

        $this->assertSame(
            ScaleFixture::N_ENTRIES,
            $hits,
            'the cold search must actually hit every fixture entry — a bound measured over zero hits gates nothing'
        );
        $this->assertWithinBound(
            'search (cold: scan + parse + score)',
            $stats['median'],
            self::BOUND_SEARCH_COLD_MS,
            self::BASELINE_SEARCH_COLD_MS
        );
    }

    public function testSearchWarmOverThreeHundredEntriesStaysWithinScaleBound(): void
    {
        Cache::instance()->flush();
        self::$fixture->search(ScaleFixture::N_ENTRIES); // warm the entry cache, outside the timed region

        $hits = 0;
        $stats = ScaleFixture::measure(function () use (&$hits): void {
            $hits = self::$fixture->search(ScaleFixture::N_ENTRIES);
        }, self::RUNS);

        $this->assertSame(
            ScaleFixture::N_ENTRIES,
            $hits,
            'the warm search must actually hit every fixture entry'
        );
        $this->assertWithinBound(
            'search (warm: cached entries + score)',
            $stats['median'],
            self::BOUND_SEARCH_WARM_MS,
            self::BASELINE_SEARCH_WARM_MS
        );
    }

    // ========================
    // Path 3 — collection entry list + revision walk
    // ========================

    public function testEntryListColdOverThreeHundredEntriesStaysWithinScaleBound(): void
    {
        $count = 0;
        $stats = ScaleFixture::measure(function () use (&$count): void {
            Cache::instance()->flush();
            $count = self::$fixture->listEntries();
        }, self::RUNS);

        $this->assertSame(
            ScaleFixture::N_ENTRIES,
            $count,
            'the cold entry list must actually contain every fixture entry'
        );
        $this->assertWithinBound(
            'entry list (cold)',
            $stats['median'],
            self::BOUND_ENTRY_LIST_COLD_MS,
            self::BASELINE_ENTRY_LIST_COLD_MS
        );
    }

    public function testEntryListWarmOverThreeHundredEntriesStaysWithinScaleBound(): void
    {
        Cache::instance()->flush();
        self::$fixture->listEntries(); // warm the entry cache, outside the timed region

        $count = 0;
        $stats = ScaleFixture::measure(function () use (&$count): void {
            $count = self::$fixture->listEntries();
        }, self::RUNS);

        $this->assertSame(
            ScaleFixture::N_ENTRIES,
            $count,
            'the warm entry list must actually contain every fixture entry'
        );
        $this->assertWithinBound(
            'entry list (warm)',
            $stats['median'],
            self::BOUND_ENTRY_LIST_WARM_MS,
            self::BASELINE_ENTRY_LIST_WARM_MS
        );
    }

    public function testRevisionHistoryWalkStaysWithinScaleBound(): void
    {
        $revisions = 0;
        $stats = ScaleFixture::measure(function () use (&$revisions): void {
            $revisions = self::$fixture->revisionWalk();
        }, self::RUNS);

        $this->assertSame(
            ScaleFixture::REV_ENTRIES * ScaleFixture::REVS_PER_ENTRY,
            $revisions,
            'the revision walk must find every fixture revision file'
        );
        $this->assertWithinBound(
            'revision history (30 entries × 8 revisions)',
            $stats['median'],
            self::BOUND_REVISION_HISTORY_MS,
            self::BASELINE_REVISION_HISTORY_MS
        );
    }

    // ========================
    // Helpers
    // ========================

    /**
     * True when this PHPUnit run collects coverage: the CI Coverage job passes
     * -d pcov.enabled=1, and a local Xdebug coverage run sets xdebug.mode.
     * Timing assertions compare instrumented runs and are noise under either.
     */
    private static function coverageInstrumented(): bool
    {
        if (ini_get('pcov.enabled')) {
            return true;
        }

        return str_contains(strtolower((string) ini_get('xdebug.mode')), 'coverage');
    }

    private function assertWithinBound(string $path, float $ms, float $boundMs, float $baselineMs): void
    {
        $this->assertLessThanOrEqual(
            $boundMs,
            $ms,
            sprintf(
                'Scale ceiling exceeded: %s took %.1f ms at N=%d (bound %.0f ms; baseline %.1f ms, measured %s '
                . 'on PHP %s, median of %d runs). The flat-file promise "small to mid-sized" (project.md) no '
                . 'longer holds at this scale — the promised escape hatch is a database as an extension hook. '
                . 'A failing tripwire is the trigger to reopen that promise, not to tune this bound.',
                $path,
                $ms,
                ScaleFixture::N_ENTRIES,
                $boundMs,
                $baselineMs,
                self::BASELINE_DATE,
                PHP_VERSION,
                self::RUNS
            )
        );
    }
}
