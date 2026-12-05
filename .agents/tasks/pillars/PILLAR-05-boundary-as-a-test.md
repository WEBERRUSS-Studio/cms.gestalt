# PILLAR-05: The boundary as a test, not a rule

> **Priority:** 🟠 P1 | **Status:** ✅ Done — the boundary is a test in the normal suite; red-first proven in commit order; the allow-list ships empty (measured) and is unit-proven in both directions | **Branch:** `pillars/PILLAR-05`
> **Created:** 2026-12-03 | **Evidence base:** `2e77516` | **Depends on:** PILLAR-01 (needs the layer names); lands with PILLAR-02/03/04

A rule file says the Core must not know a module. Rule files are advisory: they are read by
an agent that happens to read them, and every violation since then has been found by a human
or by an audit, not by CI. `project.md` names the exact risk — *"the risk of unmanaged AI
growth is addressed by strict architectural boundaries."* A boundary that is not executable
is not a boundary.

The repository already has the pattern for exactly this kind of test:
`tests/core/HtaccessSyntaxTest.php` pins the probed path set against **both** shipped server
configs so the two cannot drift apart, and `tests/core/PublishPathsTest.php` pins the delivery
allowlist. This task adds the same idea for layer dependencies.

---

## Subtasks

- [x] 1. **One-way dependency rule, as data.** `tests/core/CoreBoundaryTest.php` reads the
      layer directories and asserts: nothing under `core/` references a name under
      `modules/` or `extensions/`; no module references another module; an extension does not
      reference a module's internals. Implementation approach that fits the house style:
      scan the tracked files with `token_get_all()` for `gestalt\…` class references and map
      each class to its layer by its file path — string scanning alone would miss the alias
      pattern in `api/bootstrap.php` and produce false confidence.
- [x] 2. **Allow-list with an expiry, not a permanent exception list.** The current tree
      violates the future rule (that is what PILLAR-04 fixes). Ship the test with a committed
      list of known violations and assert the list **shrinks**: a new violation fails, a
      fixed one fails until it is removed from the list. This makes the refactor measurable
      and prevents "temporarily" becoming permanent.
- [x] 3. **Hook-name discipline.** `core/events/hook-names.php` is the registry and its
      pattern is `{domain}.{action}`; the test asserts every hook string used in
      `modules/`/`extensions/` either resolves to a `HookNames` constant or is registered by
      the extension that defines it. An unregistered hook string is how an extension becomes
      an invisible coupling.
- [x] 4. **Wired into CI** — the test lives in the normal suite, so the `PHPUnit` job enforces
      it; no separate job, no new config.

## Definition of Done

- [x] `tests/core/CoreBoundaryTest.php` green, and proven to fail: one deliberately-added
      forbidden reference is shown failing in the branch, then removed.
- [x] Violation allow-list committed, with each entry naming the task that will remove it.
- [x] Every layer rule that PILLAR-01 decided is represented by at least one assertion —
      a rule with no assertion is listed in the test file as a `TODO` with the reason.
- [x] `php vendor/bin/phpunit` green; no new CI job needed.

## How to check

```bash
php vendor/bin/phpunit --filter=CoreBoundary
```

The original probe ("call `password_gate_api_run()` from any core/ file") cited
`plugins/password/api.php:35` — stale since the `plugins/` → `extensions/` rename
(the live path is `extensions/password/api.php`), and a function call is below the
token level the rule is enforced at. The landed proof is the class level: commit
`886adea4` adds `core/boundary-probe.php` referencing `PasswordGate\Gate`
(`extensions/password/lib/gate.php`) — the test fails with
`core/boundary-probe.php -> PasswordGate\Gate (extension:password)`; commit
`6bd4bdad` removes the file and the class-reference failures disappear, leaving
only the measured hook violation the test was built to surface.

## Landed (2026-12-05, branch `pillars/PILLAR-05`)

- `tests/core/CoreBoundaryTest.php` — six rules as token-level assertions (core→layer
  class references with use-alias/namespace resolution, string-level class and path
  naming, module→module, extension→module, hook discipline, domain-artifact/kind
  swaps), the allow-list expiry mechanism unit-proven with synthetic data, and
  scanner self-tests so a broken resolver fails instead of passing vacuously.
- **The allow-list ships empty — measured, not assumed.** At the token level the
  tree violates rules 1–4 and 6 nowhere today; the list exists so PILLAR-04's moves
  are measurable (every Core file that keeps referencing a moved class lands as an
  entry naming PILLAR-04). `testAllowListEntriesNameTheirRemovingTask` verifies each
  entry's `removedBy` names a board row that exists.
- **Hook discipline caught a real violation on its first run:** `hello-world`
  listened for `page.rendered`, a string no dispatch point ever carried — the demo
  never fired outside its own test, which dispatched the string itself. Fixed in
  `5c13a66d`: the listener is now a `page.html` filter (`HookNames::PAGE_HTML`),
  manifest 1.2.0, changelog + README in the same commit.
- Rules without assertions (process rules, bare-word slug strings) are listed in the
  test file's docblock with the reason, per the DoD.
- Full suite: 1674 tests / 4905 assertions / 4 skipped (baseline 1661/4884/4 —
  the 13 new tests are this file; the skips are the host-missing-ZIPArchive pair).
