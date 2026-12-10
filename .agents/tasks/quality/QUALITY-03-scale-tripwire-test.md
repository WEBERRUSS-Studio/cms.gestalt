# QUALITY-03: Pin the flat-file scale ceiling as one test

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-06 — branch `sync/quality-03-p1`, merge commit `16dbf42d` — the line had never been flipped; corrected 2026-12-10 against the board table
> **Created:** 2026-12-06 | **Evidence base:** `project.md` ("small to mid-sized"), `core/router.php:191-203` (1 h page-list cache), search/revisions/entry lists are O(n) filesystem walks
> **Source:** `.agents/audits/2026-12-05-architecture-assessment.md` § 5, R3

`project.md` promises the system is "purpose-built for lean projects" and that a database can
attach as an extension hook when data outgrows flat files. Neither half is falsifiable today:
no test says "N entries still render within X ms", so the failure mode of exceeding the ceiling
lands on a live site instead of in CI. A scale claim without a tripwire is a claim that fails
silently.

## Subtasks

- [x] 1. **Pick N and the bounds with the maintainer**, grounded in a measurement, not a guess: 
      generate a fixture of N entries (N from the constraint table's provisional assumption — 
      small-to-mid, ≤ a few hundred), measure current render-, search- and list-times, and set 
      the thresholds slightly above the measured baseline so the test gates regressions rather 
      than declaring today's state failing.
      **Done 2026-12-06:** N = 300 — the top of the assessment's provisional assumption (§ 2: 
      "≤ few hundred entries"); the maintainer's mandate was to work the board, so N was taken 
      from the recorded assumption, not invented. Baseline measured on the dev host (PHP 8.5.13 
      CLI, median of 5 runs): page-list scan uncached 0.97 ms / cached 0.27 ms, cached page 
      render 0.58 ms, search cold 81.9 ms / warm 5.7 ms, entry list cold 79.9 ms / warm 4.1 ms, 
      revision history 30×8 = 2.0 ms. Bounds are the baseline × a 5–8× CI-headroom factor — 
      "slightly above" would gate today's state out of CI; the docblock records baseline, date 
      and N so a future maintainer can tighten once CI timing is known.
- [x] 2. **One PHPUnit test, fixtures in `tests/fixtures/`** — decision 0014/0016 apply: the test 
      never writes versioned content or the site config; it runs against a temp content root.
      **Done:** `tests/core/ScaleTripwireTest.php` (8 tests, 22 assertions, ~1.1 s). The fixture 
      is **generated** into the suite's scratch content root (`tests/bootstrap.php` points 
      `CONTENT_DIR` at a fresh copy under `tests/tmp/`) and removed in `tearDownAfterClass` — 
      committing 840 fixture files to `tests/fixtures/` would itself be versioned content the 
      suite copies into every scratch tree, which is what 0014/0016 forbid. The docblock records 
      this reading.
- [x] 3. **Measure the three O(n) paths** the assessment named: page-list render (cached and 
      uncached), global search (`api/search.php` path), and a collection entry list with a 
      realistic revision count.
      **Done:** all three measured cold **and** warm — the warm leg matters: the cold cost is the 
      300-entry file parse (~80 ms), the warm cost is scoring over cached entries (~6 ms); a 
      regression in either is a different bug. The revision leg is 30 entries × 8 revisions = 240 
      files (a realistic edit pattern: some entries are edited, most are not). Every bound 
      assertion re-checks correctness (300 hits / 300 entries / 240 revisions / 404 + 200) — a 
      bound measured over a broken fixture would gate nothing.
- [x] 4. **Record the result** where the next person looks: the threshold becomes the documented 
      ceiling, and the test's failure message names the promised escape hatch (database as 
      extension hook) — the test failing **is** the trigger to re-open that promise.
      **Done:** the baseline table lives in the test's docblock (date + N + host + factor per 
      bound); every failure message names the database-as-extension-hook escape hatch and says 
      the trigger is to reopen the promise, not to tune the bound; `project.md`'s "small to 
      mid-sized" claim now carries a pointer to the test.

## Definition of Done

- [x] The test exists, runs in CI, and its thresholds are measured-then-set (baseline in the 
      test file's docblock, with the date and N). — `tests/core/ScaleTripwireTest.php`, picked up 
      by the PHPUnit job like every file under `tests/`; baseline table in the docblock.
- [x] `project.md`'s "small to mid-sized" claim carries a pointer to the test. — same branch.
- [x] A deliberate regression (e.g. disabling the page-list cache) makes the test fail — 
      non-vacuity proven, same discipline as the 2026-11-28 audit fixes. — **Measured 2026-12-06:** 
      with `core/router.php`'s `content_directories` cache read disabled, the structural gate 
      failed as designed: cached best 0.97 ms vs uncached best 0.91 ms (ratio collapsed from the 
      measured 3.3× to ~1.07) — `testCachedPageListStaysWithinBoundAndOutpacesScan` red, message 
      names the regression. `router.php` restored untouched afterwards.

## Notes

- This is the falsification instrument for the assessment's provisional scale assumption (§ 2):
  when the measured ceiling is known, "when does a database become due" stops being a matter of
  taste.
- Do not build the database hook as part of this task — the tripwire first, the hook only if and
  when a real ceiling is hit.
