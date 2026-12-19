# The apply flow (QUALITY-63, Decision-free — a method-shape record)

The most destructive subsystem (self-update with backup/rollback/migrations)
gets its flow written out once, one paragraph per seam. Bodies moved verbatim
from the 228-line `applyUpdate` (assessment F31); the net that proves it is
`UpdaterApplySideBehaviourTest`, unchanged — its zip-carrying scenarios run
where the PHP build has the zip extension (CI), and the division of labour
with the zipless host build is pinned inside the test itself.

**`UpdateApplier::applyUpdate`** — the orchestrator only. It asks the guard
(`selfUpdateBlockedReason`) whether a self-update may run at all, remembers
the version code BEFORE the swap (the migration chain needs the origin, and
after the swap the old number is gone), then walks the seams in order and
answers the first refusal any of them returns.

**`UpdateApplier::preflight`** — everything that must be true before a byte
moves: the SemVer gate (before the path derivation, which throws on a
malformed version — the answer must stay a refusal), the package itself
(delegated to `UpdateStaging::verifyPackage`), the base directory the swap
may write inside, the PHP version gate, **the backup, created before any
change**, and the staging directory. Either the error to answer or every
path the next seams need.

**`UpdateStaging::verifyPackage`** — the apply-side package checks up to
extraction: SemVer shape, the downloaded file's presence, the TOCTOU sidecar
(`.sha256` beside the zip, compared with `hash_equals` — REQUIRED since
SEC-13: the download step writes it deliberately, so its absence means the
bytes were never certified, and that refuses like a mismatch), and the
ZIP-extension gate. A refusal is an answer, never an exception.

**`UpdateStaging::createStagingDir`** — one directory per run
(`staging-<version>-<16 hex from a CSPRNG>` under the updates dir — SEC-13:
the clock-shaped name was guessable and the old creation reused a pre-existing
path; `mkdir` checked, not silenced), the only place Phase 1 writes.

**`UpdateStaging::stagePackage`** — Phase 1 proper: extract non-destructively.
Per entry, the original's order decides: traversal/null-byte refusal, absolute
path refusal, user-owned **skip** (collected and logged, and deliberately not
containment-checked), then the base-containment refusal. A security refusal
clears staging and flags `rollback` (the backup goes back); an open failure
or an empty extraction only clears staging — the difference is the original's
and is pinned per scenario.

**`UpdateApplier::swapStagedFiles`** — Phase 2: every staged file moves onto
its target with `rename()`, falling back to copy/unlink when the two
directories cross filesystems; returns how many landed and whether the walk
stopped early.

**`UpdateApplier::rollbackSwap`** — the failure arm of Phase 3: error log
naming version/applied/total, staging cleared, backup restored, fixed
message. Nothing half-applied survives this arm.

**`UpdateApplier::finishApplied`** — the success tail: cache flush, the
update log (via the closure seam), the consumed package deleted, then
Phase 4 — `Migrator::run(from, to)`, idempotent and recorded in
`content/.migrations.json`, so a repeated or partially applied update never
runs a step twice — and the `UPDATE_APPLIED` event. The answer carries the
file count, the migration message when there is one, the backup path, and
the migration report.

**`UpdateStaging::refusePackage` / `entryViolation` / `outsideBaseDir` /
`writeStaged` / `cleanupStaging`** — the entry-level pieces of Phase 1, one
judgement each; `cleanupStaging` walks the staged tree because the archive's
directory shape was kept while staging.
