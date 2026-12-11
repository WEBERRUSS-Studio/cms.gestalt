# updates — Update channel & release platform

> **Created:** 2026-12-05 — the `update-kanal` work re-recorded after its legacy worktree
> was discarded by maintainer instruction; the branch itself survived fully pushed on the
> remote (`origin/update-kanal`), so no commit was lost.
> **Predecessor:** [v1.features 11 — Self-Update](../v1.features/11-self-update.md) · feature doc `.agents/features/self-update.md`
> **Status:** 1 🟡 In progress, 1 🔴 Open | code merged via PR #18 (`update-kanal`); platform end-to-end + key pinning remain human acts; UPDATE-02 recorded 2026-12-11 (MIT publication of the platform's own source)

| Task | Status | Notes |
| --- | --- | --- |
| [UPDATE-01 — Update channel](UPDATE-01-update-channel.md) | 🟡 In progress | Self-updater → release platform, signed releases from a tag, Updates-page channel display. **Code work merged 2026-12-05** (PR #18): merge of current main resolved (7 conflicts), decision renumbered 0027 → 0032, full suites green on the merged tree (PHPUnit 1 715 / Jest 393 / parity 708). Remaining, human acts: platform product + secrets, tag → signed-release end-to-end, pin `CMS_UPDATE_TRUSTED_KEYS` (ships empty by design; prerequisites note carries the platform-side contract). |
| [UPDATE-02 — releases.gestalt under MIT](UPDATE-02-releases-gestalt-mit-publication.md) | 🔴 Open | Publish the release platform's own source under MIT, from a filtered, gate-clean history (Decision 0029's machine in the sister repo) — recorded 2026-12-11 on the operator's instruction. Work happens in `releases.gestalt` under its workflow (decision record, dependency license inventory, history leak scan, allowlist, LICENSE + notices); this row records the outcome. Published ≠ live (go-live stays its T-406) and ≠ UPDATE-01's platform prerequisites (product creation, anonymous download for public products). |
