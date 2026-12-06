# QUALITY-01: Rotate the panel admin credential; decide the git-history question

> **Priority:** 🔴 P0 | **Status:** 🟡 Partial — history purged (decision 0033, 2026-12-06); rotation owner-accepted residual; publish-gate check pending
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
- [ ] 3. **Verify the publish gates still hold** after whichever path was chosen:
      `bin/publish-github.sh --gate` and a re-run of the history leak scan for the rotated values.

## Definition of Done

- [ ] The live panel rejects the pre-rotation password (measured, not assumed).
- [x] The history decision exists as a numbered decision file, not as a chat message. —
      [0033](../../decisions/0033-purge-credential-history.md), 2026-12-06.
- [ ] `bin/check-public-paths.sh` and the publish gate are green on the resulting state.

## Notes

- The rotation (subtask 1) is independent of the history decision and should not wait for it.
- Do not fold this into PILLAR-06's published-branch rebuild automatically — the rebuild is
  blocked on the maintainer anyway; sequencing is the maintainer's call.
- **Purge executed 2026-12-06** — decision 0033 carries the mechanics, the verification numbers
  and the residuals (pull refs, safety bundle in `/tmp`, re-clone requirement). The commit title
  quoted in this file's header describes the pre-purge history; in the rewritten history that
  subject is redacted.
