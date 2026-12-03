# PILLAR-05: The boundary as a test, not a rule

> **Priority:** 🟠 P1 | **Status:** 🔵 Open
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

- [ ] 1. **One-way dependency rule, as data.** `tests/core/CoreBoundaryTest.php` reads the
      layer directories and asserts: nothing under `core/` references a name under
      `modules/` or `extensions/`; no module references another module; an extension does not
      reference a module's internals. Implementation approach that fits the house style:
      scan the tracked files with `token_get_all()` for `gestalt\…` class references and map
      each class to its layer by its file path — string scanning alone would miss the alias
      pattern in `api/bootstrap.php` and produce false confidence.
- [ ] 2. **Allow-list with an expiry, not a permanent exception list.** The current tree
      violates the future rule (that is what PILLAR-04 fixes). Ship the test with a committed
      list of known violations and assert the list **shrinks**: a new violation fails, a
      fixed one fails until it is removed from the list. This makes the refactor measurable
      and prevents "temporarily" becoming permanent.
- [ ] 3. **Hook-name discipline.** `core/events/hook-names.php` is the registry and its
      pattern is `{domain}.{action}`; the test asserts every hook string used in
      `modules/`/`extensions/` either resolves to a `HookNames` constant or is registered by
      the extension that defines it. An unregistered hook string is how an extension becomes
      an invisible coupling.
- [ ] 4. **Wired into CI** — the test lives in the normal suite, so the `PHPUnit` job enforces
      it; no separate job, no new config.

## Definition of Done

- [ ] `tests/core/CoreBoundaryTest.php` green, and proven to fail: one deliberately-added
      forbidden reference is shown failing in the branch, then removed.
- [ ] Violation allow-list committed, with each entry naming the task that will remove it.
- [ ] Every layer rule that PILLAR-01 decided is represented by at least one assertion —
      a rule with no assertion is listed in the test file as a `TODO` with the reason.
- [ ] `php vendor/bin/phpunit` green; no new CI job needed.

## How to check

```bash
php vendor/bin/phpunit --filter=CoreBoundary
# prove it bites: call password_gate_api_run() (plugins/password/api.php:35) from any core/ file,
# rerun the filter, expect red — then remove the call
```
