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
hand-off from analysis to drafting is the draft-write toolgroup's tools,
called by the agent under `mcp.draft.write`, never chained server-side.

## The draft-write tool group (MCP-05, catalog §6)

Six tools behind `mcp.draft.write`, each gated by the domain permission the
bound user's role must hold through the same intersection as the panel —
MCP is not a weaker gate:

| Tool | Domain permission | Acts on |
| --- | --- | --- |
| `create_entry_draft` | `entry.create` | a new entry, born draft |
| `update_entry_draft` | `entry.edit` | a draft entry's fields/body |
| `create_page_draft` | `page.create` | a new page |
| `update_page_draft` | `page.edit` | a page's title/fields/body |
| `set_translation_draft` | `entry.create` | a locale variant, born draft |
| `set_media_metadata` | `file.edit` | a media file's title/alt/description |

The invariant, enforced at the seam: **an MCP write never changes published
content in place** — the resulting state is always draft, or the call is
refused on a published target by name (a tool result, `isError`, catalog
§7). Every write lands through the content module's own save seams and
validates against the target blueprint exactly as the panel path does —
invalid field data is refused with the panel's errors, never coerced or
partially saved. A write reports the revision it created, so a human
reviewer sees the agent's pass in the panel's revision history.

Media metadata has a home: `content/.media-meta.json` (the token store's
confidential, gitignored neighbour) — `set_media_metadata` never touches
the upload bytes, and `report_missing_alt_texts` reads the store.

Every `tools/call` is audit-logged (catalog §8): actor, tool, target
(names and ids only), result, timestamp — in `content/mcp_audit.jsonl`.
Never content bodies, never field values, never token material.

Pages declare no publish state (measured: no status in the model, the
panel or the frontend) — the page tools report `status: null` rather than
a fiction, and a page has no published target to refuse.

## The panel surface (MCP-06)

The audit has a human reader: `extensions/mcp/panel-audit.php` answers the
records newest first, filterable by actor and tool, paginated under the
house cap — the same record a reviewer needs before publishing an agent's
draft. The gate is `user.manage` (MCP access administration is user
management); the switch contract holds (deactivated = inert, 404); the
endpoint is read-only (every other method, 405). The panel's token modal
carries the matching gesture: an "MCP working token" preset fills the
normed scope and a finite expiry, so the namespace's expiry refusal stays
un-reachable by UI flow.

## Status

The endpoint gates and refuses per the normed contract
(`docs/mcp-tool-catalog.md` §7); the read tool group (MCP-03), the
analysis tool group (MCP-04) and the draft-write toolgroup (MCP-05) are
implemented. The absent-tools list (catalog §9) is unchanged: publish,
delete/trash/restore, file upload/delete and structure changes stay human
acts in the panel — a new tool group enters through a new decision.
