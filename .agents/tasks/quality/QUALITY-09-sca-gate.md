# QUALITY-09: A dependency-audit gate in CI

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress (branch `chore/quality-09-sca-gate`, PR → `main`;
> closes with the merge — the "in CI" part is bounded by QUALITY-22, recorded below)
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c` —
> no `composer audit` or `npm audit` job in either workflow; `composer.json` requires only
> PHP + PHPUnit, `package.json` only Playwright + Jest
> **Source:** second architecture pass, 2026-12-07

The dependency surface is deliberately small — that is the point of the vanilla-first
stance — but "small" is not "none": `composer.lock` and `package-lock.json` are tracked, CI
installs from them, and a known-vulnerable dev dependency is still code that runs on every
PR (and, for the release pipeline, on the machine that builds the artifact). The 2026-11-28
security audit states explicitly that no SCA was run. This is the cheapest missing gate.

## What shipped (2026-12-09)

`bin/security-audit.sh` is the gate — policy in its header, flags measured against the
installed tooling — plus `tests/core/SecurityAuditGateTest.php` (9 tests) which covers the
gate's logic offline (PATH-injected stub audits) and audits the **real** lockfiles whenever
an advisory database is reachable. `package-lock.json` got the `npm audit fix` the gate
demands (13 lock entries: the critical `cross-spawn` command-injection and the high `ws`
pong-memory advisory; 18 moderate left as reported-not-fatal). Jest after the fix: 501 green.

## Subtasks

- [x] 1. **Add the commands** — `composer audit --locked` and `npm audit --audit-level=high`
      (exact flags checked against the installed Composer/npm versions, not assumed).
      — Composer 2.10.2 / npm 10.9.8. The one assumption that would have bitten is recorded:
      `--ignore-severity` is an **array** option — `--ignore-severity=low,medium` ignores
      *nothing* (measured on a scratch lockfile holding only medium advisories: comma form
      exit 1, repeated flags exit 0). The script uses the repeated form and
      `SecurityAuditGateTest::testTheComposerSeverityFloorStaysRepeatedFlagsNotACommaList`
      fails if it ever goes back.
- [x] 2. **Decide the policy**: fail on high/critical, report the rest; write the choice in
      the workflow header. A gate that fails on every low advisory gets disabled.
      — Policy is written in the script header (the script *is* the gate — see the CI note):
      high/critical fail; low/medium report; a composer advisory the database never rated is
      blocking, because "not rated" is not "rated low". Both directions are pinned by tests
      (high fails, moderate passes).
- [x] 3. **Prove non-vacuity** — on a scratch branch, pin a dependency version with a known
      advisory and watch the job fail; otherwise the step is a no-op nobody notices.
      — Real-tool measurements, both lockfile kinds:
      `guzzlehttp/guzzle:7.4.4` in a scratch tree → 3 high + 8 medium advisories, the policy
      command exits **1**; `cross-spawn@7.0.3` in a scratch npm tree → the critical advisory
      makes `npm audit --audit-level=high` exit **1**; `guzzlehttp/psr7:1.8.0` (medium only)
      exits 0 under the policy legs. In-repo, the same non-vacuity runs on every PHPUnit run
      through stub audits whose semantics copy those measurements: three mutations of the
      script (`FAIL=1` removed in the composer leg; severity flags comma-joined; the npm
      `--audit-level=high` floor dropped) each turned the new test file red, and dropping the
      npm floor also made the *real* lockfile audit red against the 18 moderate advisories —
      the "gate that cries wolf" the subtask warns about, measured.
- [x] 4. **Keep it offline-tolerant** — the Gitea runner cannot reach packagist (the CI image
      bakes `vendor/`); check whether the audit DB is reachable from that runner. If not,
      run the audit on a runner that has network or against a cached advisory snapshot, and
      say which in the header.
      — Answer: **on a machine with egress**, and the reason is in the script header. Evidence
      that the runner is not such a machine: QUALITY-22 pulled eight job logs that die on a
      TLS handshake to `github.com` before any test command exists, and `ci.yml`'s own vendor
      step comment says the job containers cannot reach `api.github.com`; both advisory
      sources need that same class of egress, so a CI audit step is a silent no-op. The
      reachability of the *advisory* endpoints specifically is measured by the test file
      itself, per run: `testTheRealLockfilesPassTheRealGate` probes packagist + npm registry
      with a 5 s timeout and skips with that reason — locally (egress) it runs and passes, so
      a CI run that reports one more skip than the local run is the direct measurement (local
      baseline for this branch: `Skipped: 4` of 2 075 tests — the PR's own PHPUnit job log
      shows whether it stayed 4, which is the answer for this runner either way).
      A cached advisory snapshot is the alternative if QUALITY-22's egress decision says no
      egress permanently; not built — nothing in the product needs an offline audit, the
      release host has a route.

## Definition of Done

- [x] The audit runs on every PR (or on a schedule if the runner cannot reach the advisory
      DB, with the limitation written down).
      — Bounded form, as the DoD's own parenthesis allows: the audit runs on **every PHPUnit
      run that has a route** (inside the existing PHPUnit job — no fifth job, no new failure
      mode for the four-job merge gate) and unconditionally **before every release**
      (`bin/build-release.sh` is a human act; the script header states the cron line for a
      cadence). The limitation, its evidence, and what would arm the full form are written in
      the script header, the testing section of `docs/developer-guide.md`, and here.
- [x] A known-vulnerable version fails the job (non-vacuity measured). — Subtask 3: guzzle
      7.4.4 (composer) and cross-spawn 7.0.3 (npm) each make the policy command exit 1, and
      three script mutations each turn the guard test red.
- [x] The policy (fail vs. report, severity floor) is recorded next to the job. — Recorded
      next to the commands, in `bin/security-audit.sh`, and in the developer guide's testing
      section (which now states why it is not a CI job).

## Notes

- Dev-only dependencies are in scope: Playwright and Jest execute during CI and on the
  release build host.
- This row does not replace review of the lockfile diff; it catches the known, not the new.
- The 18 remaining moderate npm advisories are transitive dev-tree noise (jest/playwright
  chain); `npm audit fix` does not clear them without a major bump. They are reported, not
  fatal, by policy — re-check at each release.
