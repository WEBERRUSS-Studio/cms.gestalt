# ARCH-04: Treat the password gate as a privileged extension

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `d17aaa00`
> **Source:** `.agents/notes/architecture-iteration-plan.md` § 4, Iteration 4
> **Related:** [QUALITY-10](QUALITY-10-extension-trust-model.md)

`extensions/password` is the best proof that the extension layer works: a whole-site gate that
runs before routing, without a Core change. It is also the only extension whose failure mode is
"the site is open" or "the owner is locked out". That asymmetry deserves more than the normal
extension contract.

Measured facts the row must pin as a set (each is individually commented in
`extensions/password/index.php` and `lib/bootstrap.php`, not all are tested as one property):

1. **Armed** — with a password set, every frontend page answers 401 until the visitor passes;
2. **Inert when deactivated** — deactivation removes the gate, no half-armed state;
3. **Panel and API are never gated** — the lockout safety net;
4. **Lifecycle guard** — `Gate::enforce()` returns immediately inside
   `ExtensionManager::inLifecycleBootstrap()`, so arming the gate cannot answer 401 on the
   request that saves the activation state.

## Subtasks

- [ ] 1. Write the four properties as one named regression test file (or extend the existing
      password tests), so a change to any one of them fails loudly.
- [ ] 2. Add a static assertion that the gate is loaded only through the extension loader, never
      by a Core file or a panel bootstrap path.
- [ ] 3. State the privileged status where an operator sees it: the extension README and one
      line in the extension docs (QUALITY-10's trust section), naming the lockout recovery path.
- [ ] 4. Decide (record it) whether a privileged extension needs a review marker in the manifest
      (e.g. `privileged: true`) or whether the docs line is enough for a first-party package.

## Definition of Done

- [ ] The four properties are all covered by tests, not by comments.
- [ ] Removing the lifecycle guard or the panel/API exclusion makes a test fail.
- [ ] The privileged status is documented once, at the operator-facing place.
- [ ] No new sandbox or capability machinery is invented — the trust model stays
      "installed code runs with the admin's capabilities" (QUALITY-10).

## Notes

- This is not a request to move the gate into Core. The whole point is that Core did not need to
  change (Decision 0010's pattern). The row hardens the package, not the boundary.
- If the maintainer prefers to ship the gate as a module instead, that contradicts Decision 0031
  § 2 (no data model, no blueprint — the gate has neither) and needs its own decision.
