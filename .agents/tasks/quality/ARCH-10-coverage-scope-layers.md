# ARCH-10: Coverage scope covers the layers

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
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

- [ ] 1. Decide the scope: which layers carry the migrated domain into the report (`modules/` at
      minimum; `extensions/` and `api/` per the decision).
- [ ] 2. Widen `phpunit.xml.dist` accordingly; keep the three current exclusions only with a
      recorded reason.
- [ ] 3. Non-vacuity: a deliberately uncovered module line changes the reported number (the
      Iteration 0 exit proof).
- [ ] 4. The Jest 70 % threshold is either met or declared unmeasured in CI — one sentence, true
      of the code, in both CI files (QUALITY-06's single source).

## Definition of Done

- [ ] The coverage report includes the layers that carry the migrated domain, as decided.
- [ ] A `core/`-only number is no longer reported as project coverage.
- [ ] Both CI files carry the same scope — drift fails the QUALITY-06 gate once it lands.

## Notes

- Measurement gate — belongs with the other Iteration 0 guardrails so later coverage claims have
  one scope (plan § 8).
