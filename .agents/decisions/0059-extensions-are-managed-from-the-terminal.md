# 0059 — Extensions are managed from the terminal

**Date:** 2026-12-13
**Status:** accepted
**Deciders:** maintainer (planning conversation 2026-12-12 — the eight answers below are
his) + agent (measurement, record)
**Related:** [0006](0006-no-plugin-marketplace.md) (no marketplace — the install format
stays ZIP; only the door moves),
[0031](0031-name-the-layers-core-modules-extensions.md) (the three pillars — mechanics
stay Core, the doors reduce),
[0039](0039-privilege-is-stated-and-tested-not-a-manifest-marker.md) (privilege is stated
and tested),
[0049](0049-every-pull-request-traces-back-to-a-forge-issue.md) (every PR traces to an
issue),
[0056](0056-mcp-is-an-editorial-interface.md) (MCP is an editorial interface; code is
explicitly outside its scope),
[0014](0014-test-suite-never-writes-versioned-content.md) (the test suite never writes
versioned content — the CLI tests build temp instances),
the product-is-the-operator-role decision (maintainer, 2026-12-13: the operator role is
the product; all first-party package code stays MIT and public — this record is the
extension half of that role's technical basis), the ops board
the extensions board (EXTUX-01…06, ops zone)

## Context

The product is run as a **managed service**: the operator owns the installation, the
customer gets a surface that cannot damage it. Every act lives on the layer that can
carry its failure:

| Layer | Actor | May | Cannot |
| --- | --- | --- | --- |
| Panel | customer / editor | content, extension settings | introduce code, install / toggle / remove extensions |
| CLI / harness | operator, agent | `ext:list`, `ext:install`, `ext:activate`, `ext:deactivate`, `ext:remove`, scaffold | — (responsibility lives here on purpose) |
| Server | infrastructure | everything | — |

This is the product's layer logic and matches Decision 0056: the MCP interface is an
editorial interface, and code is explicitly outside its scope. The CLI/harness is the
**deliberate layer** above the filesystem.

Measured baseline (re-measured 2026-12-13 at `6a9c0599`, after the plan's `ff857979`):

- The panel's ZIP upload is **the only admin→RCE door**: `api/extensions/upload.php`
  lets an admin session write arbitrary PHP into a served docroot. The trust boundary
  was stated ("upload means execution") but the door itself stood.
- The installer **refuses `module.json`** (`extension-installer.php`, the module-refusal
  branch): the extension pipeline installs extension packages only — the AGENTS.md line
  "one upload pipeline for both package kinds" is stale prose and gets corrected with
  this decision's implementation.
- Settings endpoints are **admin-gated** (`api/extensions/index.php`, `settings.php`).
- The installer **refuses collisions** ("Extension … is already installed") — measured:
  **no update path exists today**; an update is remove-then-install or a copy-over.
- `bin/backup.sh` covers **state, not code**: `.settings.json`, `*/config.json`,
  `*/runtime/config.json` — package code comes from the install source.
- The CLI carries only `make:extension` (scaffold) — no list, install, toggle or remove.
- **0.1.0 is the first release and is not published yet** — the removal breaks no
  compatibility promise; the breaking panel reduction is free before the first public
  release.

## Decision

The eight parts (E1–E8), as decided by the maintainer on 2026-12-12:

1. **E1 — Install and scaffold only via CLI/harness**, never the panel.
2. **E2 — Activate / deactivate / remove only via CLI.** If only the operator installs,
   the operator is the only one who toggles — and has a terminal. No second door to the
   same act.
3. **E3 — The panel keeps a read-only list plus per-extension settings.** Settings are
   configuration, not code — the same layer as content, not the code layer: a settings
   act can change an extension's behaviour, never introduce or execute code. That is
   exactly why the promise names introduce/execute/toggle/remove rather than "affect".
   The customer stays self-service for behaviour. Copy says "installed and managed at
   the server level".
4. **E4 — The install source stays local** (ZIP, or a directory at `extensions/<slug>`);
   `git clone` is the documented variant. Decision 0006 stands literally: the format
   stays ZIP, only the door moves. URL fetch is a later, separate decision.
5. **E5 — No password gate in the CLI.** Shell access *is* the gate; a password prompt
   would be theatre — and a new leak (shell history / `ps`).
6. **E6 — Explicit confirms instead:** `ext:install` shows the manifest plus the boundary
   sentence; `ext:activate` states that activation runs code; `ext:remove` asks for the
   slug retyped. The principle that the boundary is stated where the act happens survives
   as the CLI prompt.
7. **E7 — App-log install, remove, and the toggles** (replaces the context the endpoint's
   rate limit carried; the lifecycle logs warnings and failures already — successful
   activate/deactivate events join them).
8. **E8 — Re-anchor the trust statement** to `docs/developer-guide.md`, `AGENTS.md` and
   the CLI prompt texts (install and activate), pinned by `ExtensionTrustStatementTest`.

**The update policy** (the measured gap E4 names): ZIP packages update by `ext:remove`
then `ext:install`, or by the documented copy-over; git-installed packages update by
`git pull`. `ext:update` is a possible follow-up, not this step.

**Precision for the record — installation is not the execution boundary.** A directory
at `extensions/<slug>` is discovered by the scan on the next request, whether or not
`ext:install` ever ran. The install confirm is a deliberate double-check; the act that
executes code is `ext:activate` (the lifecycle bootstrap runs in the request). The
collision refusal on install stays: it is the only protection against a ZIP silently
replacing an installed extension.

**The precise, testable promise:**

> No panel act can introduce or execute code, and none can activate, deactivate or
> remove an installation's extensions.

Not: "customers cannot break anything" — content can break presentation (revisions and
soft delete are the answer); settings can misconfigure an extension (the operator/reset
is the answer). Not: "terminal users are more aware of danger" — unverifiable. The
verifiable facts: the act requires infrastructure access, is explicit, visible,
confirmed and logged.

## Consequences

- **Deleted doors:** the panel upload button/input, generator card, activate /
  deactivate / delete buttons and their action registrations; the API endpoints
  `upload.php`, `generate.php`, `activate.php`, `deactivate.php`, `delete.php` (and
  `user-state.php` after the orphan check confirms); their tests. All ratchets shrink
  (API gate scan, emission idioms, file length) — no exceptions needed.
- **The trust test re-anchors** from the panel upload dialog to the CLI prompt texts;
  "Upload means execution" becomes "Install means execution".
- **Docs** carry the new model: developer guide (CLI reference + the update policy —
  the measured gap), AGENTS.md (the stale one-upload-pipeline line corrected), the
  extension skill, the changelog.
- **Role recommendation (docs, not code):** in a managed service the customer should
  hold a scoped role, not `admin` — settings stay admin-gated.
- **Backup yields state, code comes from the install source** — the restore runbook is
  "state back + `ext:install` per package"; `ext:deactivate` is the standard incident
  command.
- **What deliberately does not happen in this step:** URL-fetch install, settings moved
  to the CLI, role-model changes.

## Alternatives (briefly)

- **Panel toggle kept:** rejected — a second door to the same act and a maintenance
  surface; if only the operator installs, the operator toggles.
- **URL fetch now:** rejected — scope break with 0006 (no marketplace, no remote
  catalogue); a later, separate decision if ever.
- **Password prompt in the CLI:** rejected — theatre (shell access is the gate) and a
  new leak vector (shell history, `ps`).
- **"Terminal users are more aware" as a rationale:** rejected — unverifiable. The
  record states the verifiable facts instead: infrastructure access, explicit, visible,
  confirmed, logged.
