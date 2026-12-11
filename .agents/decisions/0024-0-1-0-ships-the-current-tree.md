# 0024. `0.1.0` ships the current tree; the v1.3 board is not part of it

**Date:** 2026-11-26
**Status:** accepted
**Deciders:** user
**Task:** Release preparation (cms.gestalt), follow-up of Decision 0023
**Related:** [0023](0023-first-public-release-is-0-1-0.md)

## Context

Decision 0023 made `0.1.0` the first public release, which turns "what is still missing"
from a non-question ("no number means anything publicly") into a scope question. The tree
currently carries two work boards named after numbers that were never released —
`.agents/tasks/v1.2/` (Produktionsreife, ~98 %) and `.agents/tasks/v1.3/` (Developer Platform,
~35 %, open rows include TASK-01 field-type registry, TASK-02 events/hooks, TASK-07 webhooks,
TASK-08 unified locale detection). Left unstated, the first public release would drift into
"whichever board happens to finish first".

## Decision

1. **`0.1.0` is the tree as it stands.** Its content is what `main` carries when the publish
   act runs — the release rule's steps 1–5 (`.agents/rules/release-process.md`) plus nothing
   else. No board row gates it.
2. **The v1.3 board ships as `0.2.0+`.** The Developer Platform rows are feature work; under
   normal semver that is `+0.1.0`, not the first release. They stay open on their own board.
3. **Board directories keep their `v1.x` names.** They are internal work labels, not release
   promises, and renaming them would rewrite every task reference in skills, notes and audits
   for a cosmetic gain. Each board README carries a note stating that its number was never a
   published version and where its rows go instead.

## Consequences

- **`0.1.0` is publishable today** in the sense that no scope item is pending inside the
  project's own bookkeeping. What can still stop the publish act is verification, not backlog:
  the artifact has to prove it installs and runs, and the manifest has to satisfy the updater's
  own checks (Decision 0007's signature requirement included).
- **A row the maintainer later decides belongs in `0.1.0` is a scope change**, and under this
  record it is visible as one — it has to move into the release, not quietly into `main`.
- **The two board names keep disagreeing with the version line** (`v1.2`, `v1.3` beside a `0.1.0`
  release). Accepted as the cheaper state; the note in each README is what keeps it from being
  misread as a release claim.
