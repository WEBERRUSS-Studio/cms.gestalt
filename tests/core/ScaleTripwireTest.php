<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Cache;
use gestalt\tests\Support\ScaleFixture;

// The composer classmap in the shared vendor/ resolves this Support class to
// the MAIN checkout when this suite runs from a worktree (symlinked vendor) —
// a stale shape then silently swallows constructor additions. Require the
// worktree's own file first, as bin/perf-report.php does: one harness, the
// file that is actually under test.
require_once dirname(__DIR__) . '/Support/ScaleFixture.php';
use gestalt\tests\TestCase;

/**
 * The flat-file scale ceiling as one monitored threshold — QUALITY-03.
 *
 * `project.md` promises the system is "purpose-built for lean projects": small to
 * mid-sized sites, and a database can attach as an extension hook when data outgrows
 * flat files. Neither half was falsifiable: no test said "N entries still render within
 * X ms", so exceeding the ceiling landed on a live site instead of in CI
 * (the 2026-12-05 architecture assessment § 5, R3, carried in the ops zone). This test is the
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
 * most are not). The isolation rules apply: the test never writes versioned content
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
  * never enforces anything. The bounds were re-derived from the enforcing
  * machine: five CI runs of `bin/perf-report.php --json` + this test on the
  * GitHub-hosted runner (2026-12-14, logs on the QUALITY-68 sampling branch)
  * and the dev host the same day. Both tables travel in `docs/performance.md`.
  *
  * ## The noise floor — 2026-12-14, first post-merge runs (issue #380's CI)
  *
  * The first run after that re-derivation merged reddened two bounds on a slow
  * GitHub-hosted runner: search-warm 16.4 ms against a 16 ms bound, page-render
  * 1.04 ms against 1.0 ms. The first re-derivation's rule (2× the median of five
  * runs) sat right under that tail — five samples never showed a runner 2.2× slow
  * — so it was restated as 2.5× the median (PR #383). That covered search-warm,
  * but the same slow runner's rerun then reached 1.24 ms on page-render against
  * the new 1.2 ms bound: the fastest path is the noisiest, because a shared
  * runner's fixed scheduling noise (~ms) is proportionally dominant at 0.48 ms
  * and invisible at 160 ms. Runner variance is therefore not uniform — it scales
  * inversely with path speed — and no single multiplicative factor covers both a
  * 0.48 ms path and a 160 ms path.
  *
  * The rule, restated once more and honest about what it buys:
  *
  * **Each bound is the two-significant-figure value at or above the greater of
  * 2.5× the median of the CI-runner runs, or the median plus a 2.0 ms absolute
  * noise floor.** The factor (2.5×) covers the slower paths' variance (the slowest
  * observed runner reached ~2.2× the healthy median). The absolute floor (2.0 ms)
  * covers the fixed scheduling noise that dominates the fastest paths — page-render's
  * bound is set by the floor (0.48 + 2.0 = 2.5), not the factor. Runner noise stays
  * under the bound on every path. Regression sensitivity is what the rule leaves:
  * a path must grow past its bound to redden — >2.5× on the slower paths, >5× on
  * the fastest. That is the scale this tripwire was built for (the silent 5×
  * slowdowns of § 5, R3, and the planted 3×), not the first re-derivation's
  * falsified "doubles a path".
  *
  * | Path                       | Runner median | Runner max | Bound (Q68) |
  * | -------------------------- | ------------- | ---------- | ----------- |
  * | Page-list scan, uncached   |     1.63 ms   |   3.21 ms  | 4.1 (3.5)   |
  * | Page-list, cached          |     1.45 ms   |   1.82 ms  | 3.7 (3.0)   |
  * | Page render, cached        |     0.48 ms   |   0.77 ms  | 2.5 (1.0)   |
  * | Search, cold               |   160.7 ms    | 184.2 ms   | 410 (330)   |
  * | Search, warm               |     7.51 ms   |  10.7 ms   | 19 (16)     |
  * | Entry list, cold           |   159.0 ms    | 189.3 ms   | 400 (320)   |
  * | Entry list, warm           |     5.70 ms   |   7.95 ms  | 15 (12)     |
  * | Revision history 30 × 8    |     2.49 ms   |   3.47 ms  | 6.3 (5.0)   |
  *
  * The slow runner reddened the first re-derivation (search-warm 16.4, page-render
  * 1.04) and its rerun reached 1.24 on page-render; all sit under the current
  * bounds (19, 2.5). The 2.0 ms floor moves only page-render — every other path's
  * 2.5× factor already exceeds its median plus 2.0 ms. A planted 3× regression on
  * the entry-list-warm path (usleep inside the fixture's listEntries) reddens the
  * warm bound locally — measured, then reverted. A fully noise-invariant gate would
  * compare each path against a reference measured in the same run (the ratio
  * cancels runner speed); noted as the refinement to reach for if the floor bites
  * again.
 *
 * Structural gate: the cached page-list path must stay at least 2× faster than the
 * uncached path (measured best-of-5 ratio: 3.3×). This is what makes "disabling the
 * page-list cache" fail the test — without the cache, every frontend request pays
 * the scan again and the ratio collapses to ~1. The ratio is asserted on minima
 * (best case), which is the noise-resistant side of the comparison.
 *
 * The whole file skips under coverage instrumentation (CI's PHPUnit Coverage job
 * runs with -d pcov.enabled=1; a local Xdebug run sets xdebug.mode). Timing under
 * instrumentation is noise, not signal, in both directions measured: per-call
 * overhead compresses the fast path disproportionately — the cached/uncached ratio
 * fell to 1.9× under PCOV on 2026-12-06 vs 3.3× uninstrumented, below the 2× gate
 * — and inflates the warm bounds past them (search-warm 24.7 ms against a 19 ms
 * bound under PCOV, PR #386's Coverage job). The uninstrumented PHPUnit job is
 * the enforcing gate for every assertion in this file, bounds included.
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
    public const BOUND_PAGE_SCAN_UNCACHED_MS = 4.1;
    public const BOUND_PAGE_LIST_CACHED_MS = 3.7;
    public const BOUND_PAGE_RENDER_CACHED_MS = 2.5;
    public const BOUND_SEARCH_COLD_MS = 410.0;
    public const BOUND_SEARCH_WARM_MS = 19.0;
    public const BOUND_ENTRY_LIST_COLD_MS = 400.0;
    public const BOUND_ENTRY_LIST_WARM_MS = 15.0;
    public const BOUND_REVISION_HISTORY_MS = 6.3;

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

    protected function setUp(): void
    {
        parent::setUp();
        if (self::coverageInstrumented()) {
            $this->markTestSkipped(
                'Timing under coverage instrumentation is noise, not signal — the whole file '
                . 'skips when pcov/xdebug coverage is active (CI Coverage job: -d pcov.enabled=1). '
                . 'The uninstrumented PHPUnit job enforces every bound in this file.'
            );
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$fixture?->remove();
        self::$fixture = null;
        self::$bigFixture?->remove();
        self::$bigFixture = null;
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

    // ========================
    // Path 3 — collection entry list + revision walk
    // ========================

    /**
     * The second bound — N = 3 000 (QUALITY-74, assessment N9).
     *
     * Decision 0055's “the failing bound is the trigger to reopen the
     * database-hook promise” could not fire at the real boundary: nothing
     * measured beyond 300, and at a few thousand entries the collection
     * list-cache blob crossed the 1 MB store ceiling and the cache SILENTLY
     * stopped existing (a plain `return false`, ignored by the caller) —
     * every request parsed every file. Measured at N=3 000 with the old
     * full-fields blob: ~1.2 MB, refused. With the fields the reconstruction
     * never read dropped: ~0.45 MB, stored (both numbers in the failure
     * message and in docs/performance.md).
     *
     * Cheap assertions only: the structural fit (the blob the store must
     * accept, the warm read really warm) and the two warm-path bounds — the
     * cold legs cost seconds at this N and are measured for the docs
     * (bin/perf-report.php --entries=3000), not asserted here. Bounds follow
     * the house rule restated above (2.5× the median + 2.0 ms floor), from
     * this dev host's medians — re-derive from the enforcing runner on the
     * first CI samples, as QUALITY-68 did for the first bound.
     */
    public const SECOND_BOUND_ENTRIES = 3000;
    public const BOUND_SECOND_ENTRY_LIST_WARM_MS = 160.0;
    public const BOUND_SECOND_SEARCH_WARM_MS = 300.0;
    public const SECOND_BOUND_STORE_CEILING_BYTES = 1_000_000;

    private static ?ScaleFixture $bigFixture = null;

    public function testSecondBoundThreeThousandListCacheStillFitsAndWorks(): void
    {
        $fixture = new ScaleFixture(
            CONTENT_COLLECTIONS_DIR,
            CONTENT_REVISIONS_DIR,
            CONTENT_DIR,
            self::SECOND_BOUND_ENTRIES,
            0,
            0,
        );
        self::$bigFixture = $fixture;
        $fixture->generate();

        Cache::instance()->flush();
        $collection = \gestalt\Collection::findByName($fixture->collectionName);
        $this->assertNotNull($collection, 'the second-bound fixture collection must resolve');

        $count = $collection->entries()->count();
        $this->assertSame(
            self::SECOND_BOUND_ENTRIES,
            $count,
            'the second-bound listing must contain every fixture entry'
        );

        // The structural half: the blob the collection cache stores must fit
        // the 1 MB ceiling — fit is what keeps the cache ALIVE at this scale.
        $serialize = new \ReflectionMethod($collection, 'serializeEntries');
        $blob = (string) json_encode($serialize->invoke($collection, $collection->entries()->toArray()));
        $this->assertLessThan(
            self::SECOND_BOUND_STORE_CEILING_BYTES,
            strlen($blob),
            sprintf(
                'the collection list-cache blob at N=%d is %d bytes — over the 1 MB store ceiling, so the list '
                . 'cache silently stops existing at this scale and every request parses every file. The '
                . 'database-hook promise (Decision 0055) is due, or the blob format regressed.',
                self::SECOND_BOUND_ENTRIES,
                strlen($blob)
            )
        );

        // The warm read is really warm (the store accepted and returned the
        // blob — an ignored `set() false` here is exactly the old silent cliff).
        $ck = new \ReflectionMethod($collection, 'ck');
        $cacheKey = $ck->invoke($collection, 'entries');
        $this->assertIsArray(
            Cache::instance()->get($cacheKey),
            'the list cache must be warm at N=3 000 — a cold “warm” path is the silent-ceiling failure'
        );

        $stats = ScaleFixture::measure(static function () use ($fixture): void {
            if ($fixture->listEntries() !== self::SECOND_BOUND_ENTRIES) {
                throw new \RuntimeException('warm entry list count mismatch');
            }
        }, 3);
        $this->assertLessThanOrEqual(
            self::BOUND_SECOND_ENTRY_LIST_WARM_MS,
            $stats['median'],
            sprintf(
                'second bound exceeded: entry list (warm) took %.1f ms at N=%d (bound %.0f ms) — the warm '
                . 'path falling to the cold path\'s cost means the list cache stopped working at scale.',
                $stats['median'],
                self::SECOND_BOUND_ENTRIES,
                self::BOUND_SECOND_ENTRY_LIST_WARM_MS
            )
        );

        $stats = ScaleFixture::measure(static function () use ($fixture): void {
            if ($fixture->search(self::SECOND_BOUND_ENTRIES) !== self::SECOND_BOUND_ENTRIES) {
                throw new \RuntimeException('warm search hit count mismatch');
            }
        }, 3);
        $this->assertLessThanOrEqual(
            self::BOUND_SECOND_SEARCH_WARM_MS,
            $stats['median'],
            sprintf(
                'second bound exceeded: search (warm) took %.1f ms at N=%d (bound %.0f ms).',
                $stats['median'],
                self::SECOND_BOUND_ENTRIES,
                self::BOUND_SECOND_SEARCH_WARM_MS
            )
        );

        $fixture->remove();
        self::$bigFixture = null;
        Cache::instance()->flush();
    }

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
        // The bound is not always a whole number (1.2, 4.1, 6.3 …); %.0f would
        // report it as "1"/"4"/"6" in a message that says "do not tune this
        // bound", so print the real value.
        $bound = rtrim(rtrim(number_format($boundMs, 2, '.', ''), '0'), '.');
        $this->assertLessThanOrEqual(
            $boundMs,
            $ms,
            sprintf(
                'Scale ceiling exceeded: %s took %.2f ms at N=%d (bound %s ms; baseline %.1f ms, measured %s '
                . 'on PHP %s, median of %d runs). The flat-file promise "small to mid-sized" (project.md) no '
                . 'longer holds at this scale — the promised escape hatch is a database as an extension hook. '
                . 'A failing tripwire is the trigger to reopen that promise, not to tune this bound.',
                $path,
                $ms,
                ScaleFixture::N_ENTRIES,
                $bound,
                $baselineMs,
                self::BASELINE_DATE,
                PHP_VERSION,
                self::RUNS
            )
        );
    }
}
