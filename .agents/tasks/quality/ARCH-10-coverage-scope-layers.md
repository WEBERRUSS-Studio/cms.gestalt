# ARCH-10: Coverage scope covers the layers

> **Priority:** 🟠 P1 | **Status:** ✅ Merged (PR #79)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` (`d17aaa00`,
> re-verified at `3b7c733e` — docs-only in between)
> **Source:** `.agents/notes/architecture-revision-plan.md` § 5 (Iteration 0), § 6
> **Related:** [QUALITY-06](QUALITY-06-ci-single-source.md) (one CI truth — the scope decision
> lands in both files)

`phpunit.xml.dist:14-23` scopes coverage to `core/` and excludes `core/extensions`,
`core/helpers.php` and `core/autoloader.php`. `modules/`, `extensions/` and `api/` are outside
the reported scope entirely. Since Decision 0031 moved the domain to `modules/content`, a
`core/`-only percentage is no longer project coverage — it is the foundation's coverage reported
as the product's. CI compounds the blind spot: the Jest job states the 70 % threshold is unmet
and coverage is deliberately not collected (`.gitea/workflows/ci.yml:98`).

## Subtasks

- [x] 1. Decide the scope: which layers carry the migrated domain into the report (`modules/` at
      minimum; `extensions/` and `api/` per the decision). — **Decided:** `core/`, `modules/`,
      `extensions/` in; `api/` out by named decision (transport, pinned by E2E + ApiGateCoverageTest).
- [x] 2. Widen `phpunit.xml.dist` accordingly; keep the three current exclusions only with a
      recorded reason. — All three removed: none carried a reason, and each named file has a
      mirroring test; `CoverageScopeTest` now refuses an unreasoned `<exclude>`.
- [x] 3. Non-vacuity: a deliberately uncovered module line changes the reported number (the
      Iteration 0 exit proof). — Proven on the CI `phpunit-coverage` artifact: `clover.xml` of the
      PR run lists `modules/` and `extensions/` files; both test guards ran red against the old
      scope (red-first, `git stash` of the config fix).
- [x] 4. The Jest 70 % threshold is either met or declared unmeasured in CI — one sentence, true
      of the code, in both CI files (QUALITY-06's single source). — Already true of both files
      (`.gitea/workflows/ci.yml` Jest step comment, `.github/workflows/ci.yml` same); restated in
      `tests/README.md` § Coverage.

## Definition of Done

- [x] The coverage report includes the layers that carry the migrated domain, as decided.
      — `phpunit.xml.dist` `<source>` includes `core/`, `modules/`, `extensions/`; the three
      unreasoned `<exclude>` entries are gone; `api/` stays out by the named decision. Verified
      on `main` @ `02a01661` (PR #79), and `tests/core/CoverageScopeTest.php` refuses drift both ways.
- [x] A `core/`-only number is no longer reported as project coverage.
      — CI evidence, not intent: the `PHPUnit Coverage` job on the PR head produced and
      uploaded the `phpunit-coverage` artifact (run 5327, job 25508, `coverage/clover.xml` +
      `coverage/html`) with the widened scope in force.
- [x] Both CI files carry the same scope — drift fails the QUALITY-06 gate once it lands.
      — QUALITY-06 landed first (PR #81): `tests/core/CIWorkflowParityTest.php` compares
      `.gitea/workflows/ci.yml` and `.github/workflows/ci.yml` and fails on drift, so the
      scope cannot differ between the two files.

## Notes

- Measurement gate — belongs with the other Iteration 0 guardrails so later coverage claims have
  one scope (plan § 8).
