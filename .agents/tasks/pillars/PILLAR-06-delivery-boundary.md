# PILLAR-06: Delivery — modules and extensions in the ZIP and in the public repo

> **Priority:** 🟠 P1 | **Status:** 🔵 Open — blocked by PILLAR-03
> **Created:** 2026-12-03 | **Evidence base:** `2e77516` | **Depends on:** PILLAR-02, PILLAR-03

Both new pillars are new **top-level directories**, and in this repository a top-level
directory that is not named in `bin/publish-paths.txt` does not exist for anyone else.
Measured at `2e77516`: the file carries **23 `release` lines** (`core`, `api`, `panel`,
`plugins`, `content`, `site/templates`, …) and the published branch carries 578 files. That
allowlist is the single place deciding what the ZIP contains and what `published` carries —
Decisions [0025](../../decisions/0025-release-ships-what-git-tracks.md) and
[0029](../../decisions/0029-public-source-history-is-a-filtered-branch.md).

---

## Subtasks

- [ ] 1. **Decide the two delivery states per layer, per PILLAR-01's naming:** is
      `modules/` `release` (ships, installable) and `public` (web-visible)? The two are
      different lines and the difference matters: a `public` line makes the path a scan
      target — `bin/publish-github.sh` applies `bin/publish-scan.txt` to public paths, so a
      module's example content that happens to contain a denied value (an internal host in a
      fixture) blocks the publish gate.
- [ ] 2. **Same branch, same rule as the layer itself:** PILLAR-02 and PILLAR-03 each add
      their own line; this task owns the aggregate and the checks, not the first line.
- [ ] 3. **The self-update path must not destroy an installation's own modules.**
      `core/update/updater.php` downloads and extracts an update ZIP (measured: it writes
      `update-<version>.zip` under a temp dir, verifies the hash and the `.sha256` sidecar).
      A release that contains `modules/` will replace module files on update — so an
      update must never delete a module or extension the installation itself added, and must
      never write state into one (Decision 0025 in one sentence: *an update never writes an
      installation's state*). Pin that with a test before shipping the directory in an update
      package at all.
- [ ] 4. **Manifest signing covers them too:** `bin/sign-manifest.php` /
      `bin/generate-update-keys.php` are part of the release pipeline
      (`bin/build-release.sh`, `bin/publish-release.sh`); a module shipped inside the package
      inherits that integrity, a module installed by ZIP upload inherits the plugin-install
      checks instead — state which path a module takes, and keep the two from diverging.
- [ ] 5. **Third-party notices:** a module that vendors a third-party library repeats the
      rule recorded in `.agents/memory/third-party-binaries-carry-their-license-text.md` —
      the text ships next to the artifact and is listed in `THIRD-PARTY-NOTICES.md`.

## Definition of Done

- [ ] `bin/publish-paths.txt` names both layers, and `tests/core/PublishPathsTest.php` plus
      `tests/core/ReleaseArtifactTest.php` are green.
- [ ] A built artifact is inspected, not assumed: `bin/build-release.sh` output listed, both
      directories present, file count recorded.
- [ ] `bin/publish-github.sh --gate . published` clean after the rebuild.
- [ ] The update-safety test from subtask 3 exists and is green: an added module survives an
      update, an installation's own module is not removed by one.
- [ ] `bin/check-public-paths.sh <base-url>` still exits 0: the protected set (pinned against
      both shipped configs by `tests/core/HtaccessSyntaxTest.php`) still answers, and each new
      `public` layer path answers as intended — files *inside* the directory, not just the
      directory itself (the measured failure mode: `/vendor/` answered 403 while
      `/vendor/composer/installed.json` answered 200).

## How to check

```bash
grep -cE '^release[[:space:]]' bin/publish-paths.txt      # before / after
bin/build-release.sh && <list the artifact>
bin/publish-github.sh --gate . published; echo "exit=$?"
```
