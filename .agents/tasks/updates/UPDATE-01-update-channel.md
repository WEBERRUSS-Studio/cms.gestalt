# UPDATE-01 — Update channel: route the self-updater to the release platform

> **Status:** 🟡 In progress — the code work is merged (PR #18, merge commit `ac48f3be` + `afc29196`); the platform end-to-end (tag → signed release on `releases.weberruss.studio`) and the key pinning remain human acts. Recorded 2026-12-05, re-capturing work that survived only as a pushed branch; resumed and finished the same day.
> **Branch:** `update-kanal` — merged with current `origin/main` (dbe2381f); decision renumbered 0027 → **0032** (0032 verified free at resume time; main carried 0027-figcraft…0031)
> **Predecessor:** [v1.features task 11 — Self-Update](../v1.features/11-self-update.md) · feature doc `.agents/features/self-update.md`
> **Main at recording:** `79bb9c05`

## What this task is

Ten commits (plus two merges of the then-current main) move the self-update mechanism from
"update from an uploaded zip" to "update channel backed by the release platform":

| Commit | Subject |
| --- | --- |
| `e2938d6d` | feat(update): route the self-updater to the release platform |
| `a30d0306` | test(update): prove the verification chain against a platform that really signs |
| `cfbda2b5` | feat(panel): the Updates page says which channel it asked and what came back |
| `da2e0371` | feat(release): publish a signed release to the platform from a tag |
| `d3469d04` | test(update): pin what the update source is allowed to be, and record the release roles |
| `46c81a6e` | fix(version): a comma-separated compound constraint recursed until the process died |
| `00446a55` | fix(tests): `array $x = null` printed a PHP 8.4 notice that broke six unrelated tests |
| `283b169e` | docs(agents): a notice printed before the first test poisons every header and session test |
| `4f7c1bfc`, `e5ba9375` | merges of `origin/main` into the branch |

## State at disposal (measured 2026-12-05)

- The legacy worktree (`~/.herdr/worktrees/cms.gestalt/update-kanal`) was
  **discarded** by maintainer instruction. Before disposal, a recovery tar of its 186
  uncommitted entries was taken: `/tmp/update-kanal-dirty-backup.tar.gz` (8.2 MB —
  ephemeral `/tmp`; every committed state is on the remote anyway).
- Those 186 entries were an **in-progress merge of `origin/main` into the branch**, not
  unique work: 106 staged adds (mostly main-side content arriving through the merge),
  74 unstaged modifications, 3 unmerged conflicts, 1 rename, 1 deletion, 1 MM.
- The three conflicts (UU) were `.agents/decisions/README.md`,
  `.agents/rules/release-process.md` and `changelog.md` — all three moved on further on
  main after the branch point (the pillars work touched changelog and release-process).
- Branch-only artifacts (not on main):
  - `.agents/notes/update-channel-platform-prerequisites.md`
  - `.agents/decisions/0027-update-channel-is-the-release-platform.md` — numbered 0027 on
    the branch and mid-rename to `0032-…` when the worktree was discarded, because main
    assigned 0027–0031 while the branch aged. **Renumber to the next free number at
    resume time** (0032 was free as of 2026-12-05; verify then).
  - `.agents/rules/plugins.md` was staged for deletion (plugins-system residue).

## How to resume

1. Fresh worktree from `origin/update-kanal` (one task = one worktree; boot with the
   vendor/node_modules symlinks per AGENTS.md § Task worktrees).
2. Merge current `origin/main` into it. Expect conflicts in the three files above,
   wherever the pillars work touched `changelog.md` and the release-process rules.
3. Land the branch-only artifacts: renumber the update-channel decision to the next free
   number, restore the prerequisites note, decide whether the `plugins.md` deletion holds.
4. Finish against the current core: the three layers (decision 0031), the boundary test
   (PILLAR-05) and the extensions layer landed after this branch point. The update source
   pinning and the signed-release publishing must respect the delivery boundary —
   PILLAR-06 owns what ships.
5. Full PHPUnit suite green, then PR to main. The merge is the maintainer's act (decision 0004).

## Acceptance

- [x] Branch up to date with main; full PHPUnit suite green — **measured on the merged tree: PHPUnit 1 715 tests / 5 056 assertions / 4 skipped (pre-existing ZipArchive+sodium), Jest 29 suites / 393 tests, i18n parity 708/708**
- [x] Update source pinned; verification chain proven against a platform that really signs (`d3469d04`, `a30d0306`) — `UpdateChannelHttpTest` (9 tests) runs against a fixture platform on `php -S` that issues real signed URLs and real signatures; the live platform answers 404 because the product does not exist yet (documented in the changelog entry, not covered up)
- [x] Updates page shows which channel it asked and what came back (`cfbda2b5`) — `tests/panelUpdateChannel.test.js` (10 cases) green
- [ ] A tag produces a signed release on the platform, end to end (`da2e0371`) — **open, human act**: needs the platform product, `RELEASE_PLATFORM_TOKEN`, `UPDATE_SIGNING_KEY`/`UPDATE_SIGNING_KEY_ID` secrets and the key pinning (`CMS_UPDATE_TRUSTED_KEYS` ships empty by design). The prerequisites note `.agents/notes/update-channel-platform-prerequisites.md` carries the platform-side contract.
- [x] Decision renumbered to the next free number; prerequisites note restored on main — 0027 → **0032** (file renamed via `git mv`, header + renumber note, all nine references re-pointed; main's 0027-figcraft references untouched); the note is on the branch and lands with the merge. The staged `plugins.md` deletion holds — it is plugins-system residue, retired with PILLAR-03.

## Resume completed 2026-12-05

The resume path above was executed as recorded: fresh worktree from `origin/update-kanal`,
merge of current `origin/main` (twice — the second merge picked up the UPDATE-01 record
itself, PR #27), seven conflicts resolved, decision renumbered, full suites green on the
merged tree. Conflict resolutions, each by the side whose mechanism survives:

- `core/update/updater.php` — branch side: the manifest machinery is retired by decision
  0032; main's audit-finding-6 hardening of it dies with the mechanism, and the new path's
  guarantees (pinned key map, hex-SHA-256 signature, unpinned-key refusal) are pinned by
  `ArtifactVerifierTest`/`UpdateChannelHttpTest` instead. Main's `isUserOwnedFile` change
  (`modules/*/runtime/*`, PILLAR-06) auto-merged outside the conflict and is kept — the
  auto-merged `UpdaterUserOwnedTest` passes against the refactored updater.
- `tests/core/update/UpdateTrustChainTest.php` — branch rewrite: main's +53 lines test the
  manifest path this branch deletes; the branch version asserts the retired mechanisms'
  absence (7 tests).
- `changelog.md` — main's condensed structure kept (git history is the technical record);
  the branch's update-channel entry inserted as first bullet under `### Changed`,
  renumbered to 0032; the entry's verification totals refreshed to the post-merge
  measurements.
- `.agents/rules/release-process.md` — main's English version kept (the `.agents/**` language
  rule) plus main's "Check the defence" step; the branch's update-channel content integrated
  translated to English: publish-to-platform step (7), signing keys, roles table, channel
  policy; the tag step gained the branch's release-instruction sentence.
- `panel/translations/{de,en}.json` — branch's 12 `update.*` keys + main's
  `error.failed_load_extensions` (the branch's `error.failed_load_plugins` is the pre-rename
  key PILLAR-03 retired); parity measured 708/708.
- `.agents/decisions/README.md` — main's rows 0027-figcraft…0031 kept; the update-channel
  row added as 0032.
