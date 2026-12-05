# QUALITY-03: Pin the flat-file scale ceiling as one test

> **Priority:** 🟠 P1 | **Status:** 🔵 Open
> **Created:** 2026-12-06 | **Evidence base:** `project.md` ("small to mid-sized"), `core/router.php:191-203` (1 h page-list cache), search/revisions/entry lists are O(n) filesystem walks
> **Source:** `.agents/audits/2026-12-05-architecture-assessment.md` § 5, R3

`project.md` promises the system is "purpose-built for lean projects" and that a database can
attach as an extension hook when data outgrows flat files. Neither half is falsifiable today:
no test says "N entries still render within X ms", so the failure mode of exceeding the ceiling
lands on a live site instead of in CI. A scale claim without a tripwire is a claim that fails
silently.

## Subtasks

- [ ] 1. **Pick N and the bounds with the maintainer**, grounded in a measurement, not a guess:
      generate a fixture of N entries (N from the constraint table's provisional assumption —
      small-to-mid, ≤ a few hundred), measure current render-, search- and list-times, and set
      the thresholds slightly above the measured baseline so the test gates regressions rather
      than declaring today's state failing.
- [ ] 2. **One PHPUnit test, fixtures in `tests/fixtures/`** — decision 0014/0016 apply: the test
      never writes versioned content or the site config; it runs against a temp content root.
- [ ] 3. **Measure the three O(n) paths** the assessment named: page-list render (cached and
      uncached), global search (`api/search.php` path), and a collection entry list with a
      realistic revision count.
- [ ] 4. **Record the result** where the next person looks: the threshold becomes the documented
      ceiling, and the test's failure message names the promised escape hatch (database as
      extension hook) — the test failing **is** the trigger to re-open that promise.

## Definition of Done

- [ ] The test exists, runs in CI, and its thresholds are measured-then-set (baseline in the
      test file's docblock, with the date and N).
- [ ] `project.md`'s "small to mid-sized" claim carries a pointer to the test.
- [ ] A deliberate regression (e.g. disabling the page-list cache) makes the test fail —
      non-vacuity proven, same discipline as the 2026-11-28 audit fixes.

## Notes

- This is the falsification instrument for the assessment's provisional scale assumption (§ 2):
  when the measured ceiling is known, "when does a database become due" stops being a matter of
  taste.
- Do not build the database hook as part of this task — the tripwire first, the hook only if and
  when a real ceiling is hit.
