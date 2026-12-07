# QUALITY-09: A dependency-audit gate in CI

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c` —
> no `composer audit` or `npm audit` job in either workflow; `composer.json` requires only
> PHP + PHPUnit, `package.json` only Playwright + Jest
> **Source:** second architecture pass, 2026-12-07

The dependency surface is deliberately small — that is the point of the vanilla-first
stance — but "small" is not "none": `composer.lock` and `package-lock.json` are tracked, CI
installs from them, and a known-vulnerable dev dependency is still code that runs on every
PR (and, for the release pipeline, on the machine that builds the artifact). The 2026-11-28
security audit states explicitly that no SCA was run. This is the cheapest missing gate.

## Subtasks

- [ ] 1. **Add the commands** — `composer audit --locked` and `npm audit --audit-level=high`
      (exact flags checked against the installed Composer/npm versions, not assumed).
- [ ] 2. **Decide the policy**: fail on high/critical, report the rest; write the choice in
      the workflow header. A gate that fails on every low advisory gets disabled.
- [ ] 3. **Prove non-vacuity** — on a scratch branch, pin a dependency version with a known
      advisory and watch the job fail; otherwise the step is a no-op nobody notices.
- [ ] 4. **Keep it offline-tolerant** — the Gitea runner cannot reach packagist (the CI image
      bakes `vendor/`); check whether the audit DB is reachable from that runner. If not,
      run the audit on a runner that has network or against a cached advisory snapshot, and
      say which in the header.

## Definition of Done

- [ ] The audit runs on every PR (or on a schedule if the runner cannot reach the advisory
      DB, with the limitation written down).
- [ ] A known-vulnerable version fails the job (non-vacuity measured).
- [ ] The policy (fail vs. report, severity floor) is recorded next to the job.

## Notes

- Dev-only dependencies are in scope: Playwright and Jest execute during CI and on the
  release build host.
- This row does not replace review of the lockfile diff; it catches the known, not the new.
