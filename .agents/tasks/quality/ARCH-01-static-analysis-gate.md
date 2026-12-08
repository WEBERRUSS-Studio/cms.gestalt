# ARCH-01: Add a static-analysis gate (PHPStan or Psalm)

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `d17aaa00`
> **Source:** `.agents/notes/architecture-iteration-plan.md` § 4, Iteration 0
> **Related:** [QUALITY-06](QUALITY-06-ci-single-source.md), [QUALITY-09](QUALITY-09-sca-gate.md)

The architecture is enforced by tests, not by the type system. `composer.json` carries PHPUnit
only; CI runs `php -l`, PHPUnit, Jest and Playwright. The `ContentProvider` docblock in
`core/modules/content-provider.php` records the consequence in its own words: there is "no
static analyser configured", so a provider returning a non-conforming object is not a load-time
error but a runtime `Call to undefined method` at the seam.

That is acceptable while the suite is the only net. It stops being acceptable once third-party
modules exist: a contract that is only checked by the tests that happen to exercise it is not a
contract.

## Subtasks

- [ ] 1. Choose the tool (PHPStan is the lower-friction default for PHP 8.1+ without a
      framework) and a starting level. Level 6 at adoption time is a proposal, not a promise;
      the baseline decides.
- [ ] 2. Generate a baseline from the current tree; commit it. The baseline may only shrink —
      the `CodeLengthRuleTest` ratchet shape, applied to type errors.
- [ ] 3. Add the job to the canonical CI file (after QUALITY-06, or before if that lands later).
- [ ] 4. Prove non-vacuity: break one `ContentProvider` method signature in a test branch and
      show the analyser fails; restore it.
- [ ] 5. Name the exception policy: a permanent ignore list is not allowed; every suppression
      carries a reason and a removal row.

## Definition of Done

- [ ] CI runs the analyser on every PR and on `main`.
- [ ] The `ContentProvider` / `Provider*` covariance is checked statically, not only by
      `tests/core/modules/ContentProviderShapeTest.php`.
- [ ] The baseline is smaller after the first real fix than it was at adoption.
- [ ] A new layer package cannot ship a class that violates the contract without a red job.

## Notes

- Do not turn this into a style tool. The value is the layer seam, the manifest/provider
  contracts and the security boundaries — not whitespace.
- If the chosen tool cannot run in the Gitea runner's offline dependency posture (QUALITY-09),
  a local-only pre-push hook is not a gate; record that as a decision instead of pretending.
