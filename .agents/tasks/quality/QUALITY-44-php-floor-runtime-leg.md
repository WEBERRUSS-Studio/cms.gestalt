# QUALITY-44: The PHP 8.2 floor gets a runtime leg — or a new floor by 2026-12-31

> **Priority:** 🔴 P0 | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 — `composer.json` requires
> `php >=8.2`; the merging CI gate runs PHP 8.4 only (`.gitea/workflows/ci.yml`); PHP 8.2's
> security support ends **2026-12-31** (recorded in the QUALITY-37 row and in
> `PhpFloorTest`'s docblock)
> **Source:** third multi-role pass, product/operator lens
> (`.agents/notes/revision-plan-2026-12-11.md` § 6); residual of QUALITY-37 (✅ Merged — its
> runtime leg was recorded as an operator act, and no open row carries it as work)

The floor is one number in four places and `PhpFloorTest` keeps them from drifting — but the
gate that merges runs 8.4, so "8.2 works" is a container measurement from 2026-12-10
(QUALITY-37: one test failed on 8.2.36, the product was right), not a continuously executed CI
leg. Two clocks run against the current text: PHP 8.2 leaves security support on 2026-12-31,
and every day the floor stays unexecuted, a dependency-free product can silently acquire an
8.3+ idiom (8.4 runs it, 8.2 dies at parse time on a user's host).

Non-goals: no floor change by stealth — the floor moves in all four pinned places in one PR
with `PhpFloorTest` as the ratchet, or it stays and is executed.

## Subtasks

- [ ] 1. **Build the 8.2 CI leg** (operator act, recorded in QUALITY-37 since 2026-12-10):
      `docker build -f ci/php-ci.Dockerfile --build-arg PHP_VERSION=8.2 -t gestalt/php-ci:8.2 .`
      on the runner host, bind a runner label, add the 8.2 job to both CI definitions
      (parity-pinned). Exit proof: a green 8.2 run on a PR head, not a local container.
- [ ] 2. **Decide the floor against the EOL date**, in writing, before 2026-12-31: keep 8.2
      with the executed leg from subtask 1, or raise the floor (8.3 or 8.4) in `composer.json`,
      `README.md`, `phpstan.neon.dist` and both CI matrices in one PR — `PhpFloorTest` goes
      red on any place left behind. The decision records the support horizon being bought
      (a floor should name the date its next EOL forces the same question again).
- [ ] 3. **Update the records that quote a runtime:** `AGENTS.md` Quick Reference names four
      measured runtimes (container 8.5.13, CI 8.4, site-parity 8.3, live site 8.3.33 @
      2026-12-10) — re-measure with `php -v` at decision time; a version quoted that nobody
      runs is QUALITY-37's named defect class.
- [ ] 4. **Mutation proof:** bump one of the four pinned places alone in a scratch tree —
      `PhpFloorTest` must fail naming it (the gate exists; this row only re-proves it after
      the floor move).

## Definition of Done

- [ ] CI executes the declared floor on every PR head (job name recorded), green.
- [ ] The floor decision (keep 8.2 executed, or raise) is written in this row with its date
      and the next EOL it implies — before 2026-12-31.
- [ ] `PhpFloorTest` green; no record states a PHP version nobody measured.
