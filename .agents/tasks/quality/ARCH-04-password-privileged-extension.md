# ARCH-04: Treat the password gate as a privileged extension

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress (branch `feat/arch-04-privileged-password-gate`, PR → `main`)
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

- [x] 1. Write the four properties as one named regression test file (or extend the existing
      password tests), so a change to any one of them fails loudly.
      — `tests/extensions/password/PasswordGatePrivilegeContractTest`: four properties, one
      file, real-process instances (the `PasswordGatePublicPathsTest` harness shape —
      `enforce()` ends requests with `exit()`, so in-process cannot host them; the repo's
      own `extensions/` and runtime state untouched). Properties 1–2 also measured live on
      the worktree route: armed frontend **401** with challenge HTML; the unlocked leg
      covered in-process (`markAuthenticated`, the way `login.php` stamps the session);
      deactivated **200** open — and no half-armed state (enabled-without-password is open
      too).
- [x] 2. Add a static assertion that the gate is loaded only through the extension loader, never
      by a Core file or a panel bootstrap path.
      — Same file, test 3: a reference scan over every tracked PHP file under `core/`,
      `api/`, `panel/` plus `index.php` (target-set guard refuses a vacuous scan); neither
      `PasswordGate` nor `extensions/password` may appear — property 3 is structural, those
      entry points are safe exactly because they never load the gate. Measured clean (zero
      hits); mutation-proven: a planted `require_once …/extensions/password/index.php` in
      an `api/zz-probe.php` turned the test red naming the file (reverted).
- [x] 3. State the privileged status where an operator sees it: the extension README and one
      line in the extension docs (QUALITY-10's trust section), naming the lockout recovery path.
      — README section "Privileged — and what that costs" (names the recovery path:
      `/panel/` — never loaded by the gate — or clear `extensions/password/runtime/`);
      the developer guide's Extensions rules carry the matching bullet. QUALITY-10's trust
      section itself is still on open PR #82 — when it lands this bullet sits next to it;
      recorded so the merge sees it, not a hidden drift.
- [x] 4. Decide (record it) whether a privileged extension needs a review marker in the manifest
      (e.g. `privileged: true`) or whether the docs line is enough for a first-party package.
      — Recorded as Decision
      [0039](../../decisions/0039-privilege-is-stated-and-tested-not-a-manifest-marker.md):
      **no manifest key.** Nothing in the architecture would read one — installed code runs
      with the admin's capabilities either way (Decision 0010) — so the key cannot gate the
      gate; the field's own usefulness test (delete it, does anything measurable change?)
      fails it. Privilege is carried by the named test set + the operator statement
      instead. Rejected alternative recorded, not hidden.

## Definition of Done

- [x] The four properties are all covered by tests, not by comments.
      — Four tests named per property, plus the structural scan.
- [x] Removing the lifecycle guard or the panel/API exclusion makes a test fail.
      — Guard removed in `gate.php` → property 4 red (the challenge answered inside the
      lifecycle load — the 0.1.3 shape), reverted; a planted `api/` require → scan red,
      reverted. Both mutations measured.
- [x] The privileged status is documented once, at the operator-facing place.
      — README + one guide bullet, recovery path named in both.
- [x] No new sandbox or capability machinery is invented — the trust model stays
      "installed code runs with the admin's capabilities" (QUALITY-10).
      — Change set: tests + docs + records only; zero production files touched.

### Incidental measurement on the way

- The gate is **deactivated on the dev host today** (main checkout `extensions/.settings.json`
  says `activated: false`, last activated 2026-09-29) — the AGENTS.md sentence about
  `$DEV_URL/index.php` answering 401 was true when measured 2026-10-21 and is stale now.
  Live proof of the armed leg therefore ran on the **worktree route** with the gate armed
  there (activation state and runtime config are gitignored instance state — copying them
  in is the documented read-mostly pattern; the worktree's copies were removed afterwards).

## Notes

- This is not a request to move the gate into Core. The whole point is that Core did not need to
  change (Decision 0010's pattern). The row hardens the package, not the boundary.
- If the maintainer prefers to ship the gate as a module instead, that contradicts Decision 0031
  § 2 (no data model, no blueprint — the gate has neither) and needs its own decision.
