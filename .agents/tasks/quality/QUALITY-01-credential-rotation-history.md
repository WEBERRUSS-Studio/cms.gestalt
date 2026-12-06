# QUALITY-01: Rotate the panel admin credential; decide the git-history question

> **Priority:** 🔴 P0 | **Status:** 🟡 Partial — history purged (decision 0033, 2026-12-06); the filter + gate fixes merged (PR #43, `main` `b9117c7c`); rotation owner-accepted residual and still the blocker: the clone-URL credential in the published history is the live forge token, and rotating it is the owner's act
> **Created:** 2026-12-06 | **Evidence base:** `.agents/audits/2026-11-28-security-audit-full-tree.md`, finding 2
> **Source:** `.agents/audits/2026-12-05-architecture-assessment.md` § 5, R2

`site/config.php` was a tracked file until `e757d34`; its blobs carry real admin password hashes
(two `$2y$10$…`, three `$argon2id$…`) and commit `61b0c54` titled "change default admin credentials
to admin:admin123". The present tree is clean — `.gitignore` covers `site/config.php` — but
**untracked ≠ rotated**: every clone, backup and CI cache that ever existed holds a verifiable hash
plus a candidate password for full site control.

This is the only one-way door the architecture assessment named. It ranks first for that reason,
not for its size.

## Subtasks

- [ ] 1. **Rotate the credential on every host** that ever checked this repo out (dev host,
      containers, any deploy target). Verify: the live panel rejects the pre-rotation password.
      **Owner risk acceptance (2026-12-06):** the repository was never public — exposure stayed
      inside the private forge and its clones; the owner deprioritized rotation. Residual: hashes
      held by pre-purge clones, backups and CI caches stay valid until rotated.
- [x] 2. **Decide the history question** — this is a maintainer decision, record it as a decision
      file (`.agents/decisions/`) either way:
      - **Purge:** `git filter-repo --path site/config.php --invert-paths`, everyone re-clones,
        the public filtered branch (Decision [0029](../../decisions/0029-public-source-history-is-a-filtered-branch.md))
        is rebuilt from the rewritten history. Cost: every clone is invalidated; the `published`
        branch rebuild is already pending for PILLAR-06 — do both in one act if possible.
      - **Declare dead:** pre-`e757d34` history is declared non-public and old clones are stopped
        from being served. Cheaper; relies on the rotation (subtask 1) having made the hashes worthless.
      **Decided — Purge, executed 2026-12-06** (decision
      [0033](../../decisions/0033-purge-credential-history.md)): `filter-repo --invert-paths
      --path site/config.php` plus message redaction of credential-shaped subjects; all 18 heads
      force-pushed, `main` `2af13221` → `b6c0bb1c`; verified on a fresh clone (0 config.php
      commits in all history). `published` carried 0 config.php commits (the 0029 filter already
      excluded the path). Residual: 41 pull refs pin pre-purge objects server-side until deleted
      and garbage-collected on the forge host.
- [x] 3. **Verify the publish gates still hold** after whichever path was chosen — verified
      2026-12-06, and the answer is **no, not yet**. `bin/publish-github.sh --gate . published`
      exits 1 with 17 problems: the 16 `plugins/*` paths PILLAR-06 already names, **and** a denied
      value the purge did not reach. The history leak scan re-run for it: the URL-credential shape
      `://user:pass@` sits in 6 paths of `main`'s history and in `README.md`'s history on the
      published branch, where it reads `LAN-HOST:3022/…`. The host rule
      (`LAN-HOST → LAN-HOST`) neutralised the address and the credential rode along — and that
      credential is the live `GIT_REMOTE_TOKEN` (established by hash comparison, never printed).
      Landed on the filter side: `bin/publish-scan.txt` now strips the measured account's
      credential segment in every revision, blobs and messages alike, and denies the shape so the
      next one stops the publish. Measured on a real rebuild in a scratch clone: **0** credential
      shapes left in blobs or messages, the URL keeps its shape, and the gate's new finding names
      the pattern and the length without naming the value or a hash of it. **Merged 2026-12-06**
      (PR #43, `main` `b9117c7c`). A deny rule stops a value from entering a *future* rebuild; it
      cannot change a branch that was already built — re-measured from `main` after the merge, the
      gate still refuses the stale `published` on the same 17 counts.
      **Measured 2026-12-06, from `main` `4b057401`: a full rebuild comes out clean.** Built in a
      scratch clone with the shipped filter (`bin/publish-github.sh --source <clone> --ref main`):
      the gate on `--all` **and** on the built branch both report 642 paths / 6 568 objects /
      121 067 406 bytes with **0** problems, 675 commits and 507 files at the tip, and the tree
      boots (`/` 200, `/panel/` 200, document head present). So all 17 counts were stale-branch
      artifacts, not standing blockers: the 16 `plugins/*` paths sit in **no scope** of
      `bin/publish-paths.txt`, so a rebuild drops them by the allowlist default, and the replace
      rule strips the credential. **The rebuild does not wait on the rotation** — it is the act
      that removes the credential from the branch destined to become public; rotating the token
      is the separate act that makes the exposure moot.

## Definition of Done

- [ ] The live panel rejects the pre-rotation password (measured, not assumed).
- [x] The history decision exists as a numbered decision file, not as a chat message. —
      [0033](../../decisions/0033-purge-credential-history.md), 2026-12-06.
- [ ] `bin/check-public-paths.sh` and the publish gate are green on the resulting state. —
      not green **on the branch that exists**, and the reason is measured rather than assumed:
      `published` (`2bf3ee16`) was built before the current filter, so it still carries the 16
      `plugins/*` paths and the credential. A rebuild from current `main` is measured to come out
      **clean** (0 problems, subtask 3), so what stands between this and green is one act that is
      not the agent's: rebuild `published` from `main` and push it (the maintainer's, PILLAR-06).
      The rotation is independent of it and does not gate it.

## Notes

- The rotation (subtask 1) is independent of the history decision and should not wait for it.
- Do not fold this into PILLAR-06's published-branch rebuild automatically — the rebuild is
  blocked on the maintainer anyway; sequencing is the maintainer's call.
- **Purge executed 2026-12-06** — decision 0033 carries the mechanics, the verification numbers
  and the residuals (pull refs, safety bundle in `/tmp`, re-clone requirement). The commit title
  quoted in this file's header describes the pre-purge history; in the rewritten history that
  subject is redacted.
- **The gate's enforcement is per-machine, not per-push-by-anyone** (stated until a gate job
  exists): the `pre-push` hook exits 0 for `origin`, so pushes to the private forge are never
  gated, and neither `.gitea/workflows/ci.yml` nor `release.yml` runs `--gate`. Adding a gate job
  is a maintainer decision — the filter rules and deny patterns cannot live in a public CI.
- **Two `published` lineages exist and they have diverged** (measured 2026-12-06): the local
  branch `2bf3ee16` (578 commits) and `origin/published` `5da51f2f` (572) share only 150 —
  neither is the other's rebuild. Whoever rebuilds should rebuild once from current `main` and
  replace both, not reconcile them.
- The token behind the clone URL is the same class of finding as the panel password, and it is
  **still live**: rotating it is the owner's act and the rebuild waits on it.
- A deny rule and a rebuild are different acts. Merged on `main` (PR #43) the deny catches the
  shape in any **future** filtered build and the replace strips it in every revision of that build;
  the already-built `published` branch keeps its content until it is rebuilt. Measured on `main`
  `b9117c7c`: 17 problems, exit 1, unchanged. Read that number as "not rebuilt yet", never as
  "the rule does not fire" — the rule's own proof is the scratch rebuild (0 shapes) and the
  `PublishScanTest` fixtures.
- **The rebuild is measured, not promised.** `bin/publish-github.sh --source <clone> --ref main
  --branch published-scratch` in a throwaway clone from `main` `4b057401`: exit 0, gate clean on
  `--all` and on the built branch (642 paths, 6 568 objects, 121 067 406 bytes), 675 commits, 507
  files at the tip, boots at `/` and `/panel/`. Two facts that follow. The allowlist is what
  removes `plugins/*` — they are in no scope, so the rebuild never carries them. And the script
  writes its hand-over ref (`refs/heads/publish-src-<pid>`) into `--source`, so pass an **absolute**
  path: with `--source .` the follow-up fetch fails with "Couldn't find remote ref" and the build
  dies before it lands anything (measured 2026-12-06).
