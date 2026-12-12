# Changelog — mcp

All notable changes to this extension are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/), this project adheres to [Semantic Versioning](https://semver.org/).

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
