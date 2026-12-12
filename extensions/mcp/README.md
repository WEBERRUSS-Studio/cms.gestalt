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

## Status

The endpoint gates and refuses per the normed contract
(`docs/mcp-tool-catalog.md` §7); the read tool group is implemented.
Analysis tools are MCP-04's; draft-write tools MCP-05's — a new tool
group enters through a new decision (catalog §9).
