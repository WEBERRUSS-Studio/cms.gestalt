# PILLAR-06: Delivery — modules and extensions in the ZIP and in the public repo

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress — remaining item is the maintainer's published-branch rebuild
> **Created:** 2026-12-03 | **Evidence base:** `2e77516`, re-measured 2026-12-05 | **Depends on:** PILLAR-02, PILLAR-03

Both new pillars are new **top-level directories**, and in this repository a top-level
directory that is not named in `bin/publish-paths.txt` does not exist for anyone else.
Measured at `2e77516`: the file carries **23 `release` lines** (`core`, `api`, `panel`,
`plugins`, `content`, `site/templates`, …) and the published branch carries 578 files. That
allowlist is the single place deciding what the ZIP contains and what `published` carries —
Decisions [0025](../../decisions/0025-release-ships-what-git-tracks.md) and
0029 (the latter superseded at the cutover — the public history is one history now,
see QUALITY-50).

---

## Subtasks

- [x] 1. **Decide the two delivery states per layer, per PILLAR-01's naming:** — **decided and
      landed:** both layers carry a single `release` line (PR #19 `extensions`, PR #22 `modules`).
      No separate `public` line: the file's own rule is that `published` carries every
      `release` + `public` path, so a `release` line already puts the layer in the public source
      repo. A `public`-only line would make the path a scan target without shipping it — wrong
      for both layers, which installations need.
- [x] 2. **Same branch, same rule as the layer itself** — done by the layer PRs themselves
      (#19, #22); this task owns the aggregate and the checks, and the aggregate now reads:
      `PublishPathsTest` + `ReleaseArtifactTest` green (12 tests, measured 2026-12-05).
- [x] 3. **The self-update path must not destroy an installation's own modules.** — pinned
      2026-12-05, test-first: `UpdaterUserOwnedTest` gained `modules/*/runtime/*` as protected
      state (red on the unfixed tree, green after the one-line pattern addition to
      `isUserOwnedFile()`), and the release direction pins `modules/shop/module.json` +
      `modules/shop/content/_config.yml` as updatable. The *deletion* direction holds by
      construction: `applyUpdate()` is overlay-based (stage → atomic rename per file) and has
      no deletion primitive for files outside the package. An end-to-end apply test is not
      possible without injecting a base path into `applyUpdate()` — the self-update guard
      (`selfUpdateBlockedReason()`) resolves against `BASE_PATH` and this suite runs in a git
      checkout, so it can never pass here; recorded as follow-up, not guessed around.
- [x] 4. **Manifest signing covers them too:** a module inside the release ZIP inherits the
      package-level signature (`bin/sign-manifest.php` signs the artifact; hash + `.sha256`
      sidecar verified at download and re-checked at apply — TOCTOU guard, `updater.php:649`);
      a module installed by ZIP upload inherits the installer checks (kind-specific manifest
      validation, PILLAR-03). The two paths do not diverge because neither inspects layer
      internals — both verify the package, not the directories inside it.
- [x] 5. **Third-party notices:** no shipped module or extension vendors a third-party library
      (measured 2026-12-05: `modules/shop` = manifest + blueprint, `extensions/*` = PHP only).
      The rule stays recorded in `.agents/memory/third-party-binaries-carry-their-license-text.md`
      for when one does.

## Definition of Done

- [x] `bin/publish-paths.txt` names both layers, and `tests/core/PublishPathsTest.php` plus
      `tests/core/ReleaseArtifactTest.php` are green (12 tests, 2026-12-05).
- [x] A built artifact is inspected, not assumed: `bin/build-release.sh /tmp/dist-pillar06` →
      `gestalt-0.1.0.zip` (868K, SHA-256 `8e8cf298…28ad82`), extracted and listed: **246 files**,
      `modules/` present (2 files: shop manifest + blueprint), `extensions/` present (22 files,
      3 packages), **zero** `runtime/` files and zero `.settings.json` — the 2026-11-26 defect
      class is absent from this artifact.
- [ ] `bin/publish-github.sh --gate . published` clean after the rebuild — **blocked on a
      human act, measured 2026-12-05:** the local `published` branch (`2bf3ee16`) predates the
      `plugins/` → `extensions/` rename, so its history still carries 16 `plugins/*` paths that
      the current allowlist classifies as private — the gate refuses them, by design. The fix is
      a rebuild from current `main` (the filter drops those blobs, since `plugins` is named
      nowhere), and publishing is the maintainer's act (the script never pushes; the `published`
      branch is also checked out in a separate worktree). Until then the gate's refusal on the
      stale branch is the expected state, not a regression of this task.
- [x] The update-safety test from subtask 3 exists and is green: an added module survives an
      update (overlay — no deletion primitive), and installation state in `modules/*/runtime/*`
      is never written by one.
- [x] `bin/check-public-paths.sh <base-url>` still exits 0: measured against the dev host
      2026-12-05 — **18 protected paths refused**, exit 0.

## How to check

```bash
grep -cE '^release[[:space:]]' bin/publish-paths.txt      # before / after
bin/build-release.sh && <list the artifact>
bin/publish-github.sh --gate . published; echo "exit=$?"
```
