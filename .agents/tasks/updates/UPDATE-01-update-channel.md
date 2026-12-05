# UPDATE-01 — Update channel: route the self-updater to the release platform

> **Status:** 🔵 Open — recorded 2026-12-05, re-capturing work that survived only as a pushed branch
> **Branch:** `update-kanal` — local branch and `origin/update-kanal` both at `e5ba9375`; fully pushed, no commit exists only locally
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

- [ ] Branch up to date with main; full PHPUnit suite green
- [ ] Update source pinned; verification chain proven against a platform that really signs (`d3469d04`, `a30d0306`)
- [ ] Updates page shows which channel it asked and what came back (`cfbda2b5`)
- [ ] A tag produces a signed release on the platform, end to end (`da2e0371`)
- [ ] Decision renumbered to the next free number; prerequisites note restored on main
