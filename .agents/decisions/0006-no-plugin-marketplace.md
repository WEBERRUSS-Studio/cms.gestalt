# 0006 — No plugin marketplace

- **Status:** Accepted
- **Date:** 2026-09-09
- **Deciders:** user

## Context

The release-readiness audit (`.agents/audits/pending/release-readiness-audit-2026-09-09.md`, §4) classified an open plugin marketplace as "a second product with its own team" (curation, abuse/malware handling, DMCA, plugin support, marketplace infrastructure) — beyond the maintenance budget of this project. The marketplace itself is also in a half-finished state today: two config keys with divergent defaults (`marketplace_enabled` default `true` vs. `plugin_platform_url` missing/empty), no signed plugin pipeline in place.

## Decision

**cms.gestalt operates no plugin marketplace** — neither a public one nor a self-hosted one — for maintenance reasons. This is a product decision, not a code removal:

1. Supported installation paths are: (a) plugins shipped with the release (e.g. `plugins/hello-world/`), (b) manual ZIP upload in the admin panel, (c) manual copy into `plugins/`.
2. The existing marketplace endpoints (`api/plugins/marketplace.php`, `marketplace-show.php`, `core/plugins/plugin-platform.php`) stay in the codebase but are **not enabled, not operated, and not maintained as a feature**. They must remain disabled by default (`marketplace_enabled: false`, no `plugin_platform_url`) — see follow-up tasks below.
3. Documentation (README, AGENTS.md, feature docs, roadmap) describes the marketplace as *not offered*; plugin discovery is local (`plugins/` directory scan) only.

## Consequences

- Maintenance effort stays at the audited level (~2–3 h/month) — no curation, no marketplace infrastructure, no abuse handling.
- Follow-up tasks (code, separate work items):
  - Default `marketplace_enabled` to `false` and converge the config keys to one pair (`marketplace.url`, `marketplace.enabled`) — audit PLG-2.
  - Panel UI: hide or clearly disable the marketplace section when the config is off (audit OPS context).
- Reconsidering this decision requires a new ADR that supersedes this one.

## Alternatives (briefly)

- **Self-hosted marketplace on `gestalt.page`** — rejected: infrastructure (domains, certs, storage, monitoring) and support load not justified at current usage; audit §4.
- **Public community marketplace** — rejected: curation/moderation is a second product; trust chain (ed25519 plugin signing) not in place yet.
