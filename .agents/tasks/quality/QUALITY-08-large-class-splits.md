# QUALITY-08: Split the five largest classes along their existing seams

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress (split 1+2 of `extension-manager` on branch `refactor/quality-08-extension-backup`, PR → `main`; row stays open for the remaining classes)
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c` —
> `core/extensions/extension-manager.php` 1 346, `modules/content/src/entries/blueprint.php`
> 1 313, `core/security/auth.php` 1 288, `modules/content/src/entries/entry.php` 1 237,
> `core/update/updater.php` 1 158 lines
> **Source:** second architecture pass, 2026-12-07; Decision 0031 § 3

The boundary test proves that Core names no module — it does not make the classes small.
These five are the largest non-test files in the tree, and between them they carry most of
the 43 open entries in `tests/baselines/code-length.txt`. Decision 0031 § 3 already names
the `auth.php` seam ("mechanism stays, panel-user domain may become `modules/users/` later")
and records it as deferred; the other four have no such decision, only size.

## Subtasks

- [x] 1. **Start where no decision is deferred** — `extension-manager`, `blueprint`, `entry`,
      `updater`. For each, write down the existing seams (what the class already groups:
      discovery vs. lifecycle vs. settings; parse vs. validate vs. form schema) before
      cutting.
      — `extension-manager` seam table measured 2026-12-09 @ `fd7c28b1` (1 346 lines):
      **(a) deletion backup + tree ops** — four privates, one dependency (`extensionsDir`,
      only to derive `.backups/extensions`), one caller (`delete()`) → **cut, split 1**;
      **(b) activation-state persistence IO** — settings file read/write (C39 read-shape,
      C19 atomic write) + per-user state file IO; the POLICY on top (merge semantics,
      multi-user fallback, activation rules) changes for activation reasons, the IO for
      storage reasons → **IO cut, split 2; policy stays**; **(c) event wiring** —
      `dispatchEvent`/`filterEvent`/`loadManifestHooksForEvent`/`requireHookFile`/
      `loadHookFile`/`register`/`unregisterExtensionHooks` (~300 lines) — cohesive, but the
      register/unregister pair is called from the activation lifecycle; next split of this
      class, recorded not cut; **(d)** discovery/verification/drift + the public settings
      API stay as the manager's actual job. Seams for `blueprint`/`entry`/`updater` are
      written down when their split PR starts (the seam analysis must be read against the
      file as it then is — #86 already touches `blueprint`).
- [ ] 2. **Characterization tests first** where coverage is thin; the suite is the net, but
      a pure move still needs a test that pins the public behaviour before it moves.
      — For splits 1+2 the net was already owned by `ExtensionDeleteTest` (backup tree
      asserted at `:83`) and `ExtensionSettingsReadTest` (C39 behavior + static tripwire) —
      both ran UNCHANGED green across the moves except the static tripwire, which moved
      with the code it guards (`readSettings()` in `extension-state-store.php` now carries
      the C39 pattern, same strictness). New direct seam tests written red-first:
      `ExtensionBackupTest` (5), `ExtensionStateStoreTest` (4).
- [ ] 3. **One class per PR, pure moves** — no behaviour change, no rename of public
      methods, FQCNs unchanged where they are contract (Decision 0031 § 2). Each split
      shrinks the baseline by the entries it resolves.
      — This PR = one class (`extension-manager`), two cuts: `core/extensions/extension-backup.php`
      (new `ExtensionBackup`) and `core/extensions/extension-state-store.php` (new
      `ExtensionStateStore`); manager 1 346 → 1 156 lines, public API untouched, the private
      accessors keep their names so all call sites are unchanged. Two scan-follows-code
      updates with anti-dodge companions: `TempFileHardeningTest::TARGETS` swapped the
      manager for the state store AND a new test asserts the manager is no longer a temp
      writer (the swap reflects the code, not an escape). The reflection-constructed test
      instance (no constructor) forced the store to bind the CURRENT paths per call —
      recorded in the accessor's comment. `activate 99`/`deactivate 52` baseline entries
      unchanged (their bodies only lost one internal line each). Remaining: (c) event wiring
      + the other three classes — row stays open.
- [ ] 4. **`auth.php` follows 0031 § 3**: if the user domain is split into `modules/users/`,
      that is its own decision record plus a PR — not a drive-by in this row.

## Definition of Done

- [ ] Each split PR is a pure refactor; PHPUnit green; no public contract changed.
- [ ] `tests/baselines/code-length.txt` shrinks by the resolved entries (the ratchet's
      stale-entry direction proves the shrink is real).
- [ ] The four non-deferred classes are each below the largest acceptable size defined by
      QUALITY-07 (or the remaining debt is listed with a reason).

## Notes

- Do not split by line count. Split where the class already changes for different reasons;
  a mechanical 600/600 cut creates two classes that still need each other.
- `updater.php` is the highest-risk path (network + filesystem + code replacement); its
  split should be the last, after the behaviour is pinned by the existing update tests.
