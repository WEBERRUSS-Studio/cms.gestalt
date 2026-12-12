# MCP Editorial Interface

The Model Context Protocol endpoint (Decision 0056): a token-authenticated
JSON-RPC surface for editorial tools — reading content, analysis, and
draft-writing under the editor's own panel identity. Inert when deactivated
(the switch contract: deactivated = no route answers).

## Install

Copy or ZIP-upload `extensions/mcp/`, then activate it on the extensions
panel page. The endpoint lives at `extensions/mcp/api.php` (a real file —
no rewrite involved).

## Protocol

Streamable HTTP, revision `2026-07-28` pinned (stateless: no initialize
handshake, the version travels per request). Method subset: `server/discover`,
`tools/list`, `tools/call`. Required headers: `MCP-Protocol-Version` (refused
by name when absent or wrong), `Mcp-Method` (must match the body method),
`Mcp-Name` for `tools/call` (must match the called tool).

## Authentication

API token carrying the `mcp.read` permission (draft-writing adds
`mcp.draft.write`); the effective permission is the token scope intersected
with the bound user's panel role. MCP tokens must carry a finite expiry —
creation and rotation refuse an indefinite one, and the endpoint refuses
tokens the store already holds that lack it (the legacy-store gate).

## Tools

The read tool group (MCP-03, catalog §4) — eight read-only tools over the
content module's services:

| Tool | Domain permission | Reads |
| --- | --- | --- |
| `list_collections` | `collection.view` | collections + blueprint field summaries |
| `list_entries` | `entry.view` | a collection's entries, paginated |
| `get_entry` | `entry.view` | one entry: fields, body, revision head |
| `list_pages` | `page.view` | the site's pages, paginated |
| `get_page` | `page.view` | one page: fields + body |
| `get_globals` | `entry.view` | every globals collection's field values |
| `list_media` | `file.view` | uploads as metadata — never binaries |
| `read_blueprint` | `collection.view` | a collection's blueprint, full definitions |

Lists paginate as `{ page, per_page, total, total_pages, has_more }`
(default 50, max 100). The locale is an explicit parameter; the house
fallback names the locale that answered — never a silent substitution.
A target not found answers as a tool result (`isError`); permission
refusals stay HTTP-layer (403, catalog §7).

The analysis tool group (MCP-04, catalog §5) — six read-only reports whose
results an agent draws conclusions from; the server computes counts and
lists and writes nothing:

| Tool | Domain permission | Reports |
| --- | --- | --- |
| `report_missing_fields` | `entry.view` | entries missing required fields |
| `report_missing_alt_texts` | `file.view` | media images without alt text |
| `report_locale_gaps` | `entry.view` | entries missing a configured locale |
| `report_stale_entries` | `entry.view` | entries untouched past a threshold |
| `report_duplicates` | `entry.view` | duplicate titles, slug collisions |
| `collection_overview` | `entry.view` | counts by status and locale |

Every report states its own scope in the result (collection, locale,
threshold) and its pagination discloses truncation — a report that sampled
says so. No report accepts a write-back parameter or an apply step: the
hand-off from analysis to drafting is MCP-05's tools, called by the agent
under `mcp.draft.write`, never chained server-side.

## Status

The endpoint gates and refuses per the normed contract
(`docs/mcp-tool-catalog.md` §7); the read tool group (MCP-03) and the
analysis tool group (MCP-04) are implemented. Draft-write tools are
MCP-05's — a new tool group enters through a new decision (catalog §9).
