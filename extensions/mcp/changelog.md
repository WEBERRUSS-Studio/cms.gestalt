# Changelog — mcp

All notable changes to this extension are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/), this project adheres to [Semantic Versioning](https://semver.org/).

## [0.6.0] - 2026-12-15

### Added
- The audit retention posture (OPR-11): the config home carries
  `audit_retention_days` (default 90; 0 keeps everything) and
  `audit_retention_max` (newest-N cap; 0 = no cap), applied by the named
  operator act `cli/gestalt mcp:audit-prune`. The recorder stays
  append-only; the act is the explicit filtering act — the one writer
  that rewrites the file. The boundary note sits in
  `docs/data-protection.md`.

## [0.5.0] - 2026-12-12

### Added
- The panel audit read surface (MCP-06): `extensions/mcp/panel-audit.php`
  answers the catalog §8 records newest first, filterable by actor and
  tool (case-insensitive substrings), paginated under the house cap
  (default 50, ceiling 100) — the review record a human holds before
  publishing an agent's draft. The gate is `user.manage`; the switch
  contract holds (deactivated = inert, 404); the endpoint is read-only
  (every other method, 405).
- `mcp_audit_records()` — the store's read seam: the append-order
  history, skipping a line that is not a record (a hand-edit or a
  truncated write must not take the review surface down). The reader
  shapes and orders; it never widens the §8 shape.

## [0.4.0] - 2026-12-12

### Added
- The draft-write toolgroup (MCP-05, catalog §6): `create_entry_draft`,
  `update_entry_draft`, `create_page_draft`, `update_page_draft`,
  `set_translation_draft`, `set_media_metadata` — six tools behind
  `mcp.draft.write`, each gated by the domain permission the bound user's
  role holds through the same intersection as the panel. The invariant,
  enforced at the seam: an MCP write never changes published content in
  place — the resulting state is always draft, or the call is refused on a
  published target by name. Every write rides the content module's own
  save seams and validates against the target blueprint exactly as the
  panel path does (the panel's status codes and error shapes ride along);
  a write reports the revision it created (criterion 3).
- The audit mechanism (catalog §8): every `tools/call` is recorded —
  actor (the token's user id), tool, target (names and ids only), result,
  timestamp — in `content/mcp_audit.jsonl` (append-only, mode 0600,
  gitignored like the token store). Never bodies, never field values,
  never token material.
- The media-metadata store: `content/.media-meta.json` — the one piece of
  new storage this row adds, forced by measurement (no store existed;
  MCP-03 named it "absent"). `set_media_metadata` never touches the upload
  bytes; `report_missing_alt_texts` now reads the store (an image with a
  stored alt is no longer missing; the scope names present/absent).
- A locale-targeted write loads the variant directly, through the clone
  seam's filename grammar: the module's locale view resolves listings to
  the base entry (pinned — MCP-03's read test), so a variant lookup
  through the listing would answer the base and a variant-targeted write
  would overwrite it.

### Changed
- `report_missing_alt_texts` reads the media-metadata store when it exists
  (the scope answers `present`; until the first write it stays `absent` —
  MCP-04's named reading).
- `tools/list` for a write-scoped token lists the write toolgroup (the
  surface filter's other side; MCP-03's pin updated with the row).

## [0.3.0] - 2026-12-12

### Added
- The analysis tool group (MCP-04, catalog §5): `report_missing_fields`,
  `report_missing_alt_texts`, `report_locale_gaps`,
  `report_stale_entries`, `report_duplicates`, `collection_overview` —
  six deterministic, read-only reports whose results an agent draws
  conclusions from; the server writes nothing and applies no fix. Every
  report states its own scope in the result (collection, locale,
  threshold) and its pagination discloses truncation. No report accepts a
  write-back parameter (criterion 4 — the analysis-to-drafting hand-off is
  MCP-05's, called by the agent, never chained server-side).
- `report_missing_alt_texts` reports every image as missing alt while no
  media-metadata store exists (measured, MCP-03) — the scope names the
  absent store rather than the report claiming one. Title/alt values ride
  MCP-05's store when it lands.
- The tool registries split by file (`tools.php` read §4, `analysis.php`
  analysis §5) behind one `mcp_registry()` — the 600-line house ceiling
  binds every first-party file.

## [0.2.0] - 2026-12-12

### Added
- The read tool group (MCP-03, catalog §4): `list_collections`,
  `list_entries`, `get_entry`, `list_pages`, `get_page`, `get_globals`,
  `list_media`, `read_blueprint` — eight read-only tools over the content
  module's services, answering the panel read paths' field shapes. Lists
  paginate under the house bounds (default 50, max 100); the locale is an
  explicit parameter and the house fallback names the locale that answered.
- The per-tool gate chain: `tools/list` filters by the caller's surface
  permission (`mcp.read`); `tools/call` checks the tool's surface
  permission, then its domain permission (the bound user's role read
  permission, same intersection), before the handler runs. A
  draft-write-only token sees no read tools and is refused by name.
- The role map grants the MCP names (the scoped decision MCP-03 named):
  `mcp.read` to every content-read role (redakteur, autor, mitarbeiter),
  `mcp.draft.write` to the create/edit rungs (redakteur, autor). The names
  gate the endpoint surface only — domain checks decide content access.

### Changed
- The surface gate widened from `mcp.read` alone to "at least one MCP
  permission" — a write-scoped token now reaches `tools/list` (and sees no
  read tools) instead of being refused at the door.

## [0.1.0] - 2026-12-12

### Added
- First release (MCP-02): the endpoint skeleton with the full gate chain,
  in catalog order — POST-only, switch contract (deactivated = inert, 404),
  protocol version by name (`2026-07-28`, refused with the supported list),
  Origin guard, permission gate (`mcp.read`, token scope ∩ role), the
  namespace's own finite-expiry rule at the surface (legacy-store gate,
  403), the endpoint's rate-limit bucket (`mcp:call`, 429), and the
  method/name header matching. `server/discover` answers the capability
  document; `tools/list` the honest empty registry; `tools/call` refuses
  unknown tools (-32602). The tool registry arrives with MCP-03.
