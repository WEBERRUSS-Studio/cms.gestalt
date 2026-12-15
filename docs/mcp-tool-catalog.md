# The MCP tool catalog — the normed v1 contract

> **Status:** shipped — `extensions/mcp/api.php` serves the endpoint; the
> token-scope seam (MCP-02) is proven and MCP-01…07 all merged. Normed
> 2026-12-12 by [Decision 0056](../.agents/decisions/0056-mcp-is-an-editorial-interface.md)
> — the contract they implement against. **As of the 0.1.0 release line
> (measured 2026-12-15):** every tool below ships; the drift gate
> (`tests/extensions/mcp/McpCatalogueDriftTest.php`) pairs these names
> and the write tools' response shapes against the implementation —
> prose describing a product that is not there is a bug, in either
> direction.
>
> A reader without the planning session can state the scope, the two
> permissions, the transport subset and the absent-tools list from this
> document alone. That is the test this file was written for.

## 1. What MCP is here

An **editorial interface** for editors working through an AI agent, under
their own panel identity. It helps find, read, draft, revise and analyse
content. It is not a site-building interface: publishing stays a human act
in the panel, and structure (templates, blueprints, collections, site
configuration) is out of reach by design.

Four scope answers (maintainer, 2026-12-11 — Decision 0056). The wire these
answers travel on — stability contract, public-surface allow-list,
deprecation mechanics — is Decision
[0073](../.agents/decisions/0073-api-wire-no-prefix-stability-contract-named-public-surface.md),
carried in integrator's words in
[`developer-guide.md`](developer-guide.md).

1. **Access:** HTTP endpoint, token per user (the `ApiToken` seam:
   user-bound, permission-scoped, expiring, revocable), rights intersected
   with the bound user's panel role. No shared admin token, no anonymous
   surface.
2. **Writes:** drafts only. A write aimed at a published target is refused
   by name.
3. **Scope:** content (entries, pages, globals, translations, collections
   read-only) plus media **metadata** (alt text, title, description).
4. **Analysis:** read-only primitives; the server runs no LLM and writes no
   verdicts into content.

## 2. Permissions

| Name | Grants | Tools |
| --- | --- | --- |
| `mcp.read` | read + analysis | §4, §5 |
| `mcp.draft.write` | draft writes | §6 |

**Both halves are required:** the token must carry the permission *and* the
bound user's role must grant it (the existing `hasPermission`
intersection). A token that grants more than its user holds must not exist
(MCP-02 norms the seam: expiry mandatory, the gate, the rate-limit bucket).

**There is no publish permission name in this catalog at all.** Publishing
is not a tool, not a scope, not a refusal path — it is the panel's job.

## 3. Transport

Streamable HTTP, **protocol version 2026-07-28** (the current MCP revision,
measured 2026-12-12 at modelcontextprotocol.io — the revision that made MCP
stateless: no `initialize` handshake, version per request, `server/discover`
mandatory).

- **Endpoint:** `extensions/mcp/api.php` — one real file, no rewrite
  involved (the webhooks precedent). Single POST endpoint; GET/DELETE →
  `405`.
- **Method subset:** `server/discover`, `tools/list`, `tools/call`. Every
  other method → `404` + JSON-RPC `-32601`. No prompts, resources, sampling,
  roots, subscriptions in v1.
- **Version handling:** every POST carries `MCP-Protocol-Version:
  2026-07-28` (matching the body's
  `io.modelcontextprotocol/protocolVersion`); an unsupported or unknown
  version → `400` + `UnsupportedProtocolVersionError` listing the supported
  versions (`["2026-07-28"]`). Legacy handshake-era clients are refused by
  name; dual-era support is a later decision if client friction asks.
- **Required headers:** `MCP-Protocol-Version`, `Mcp-Method`, and `Mcp-Name`
  on `tools/call` — missing or mismatched → `400` + `-32020`
  (`HeaderMismatch`). `Origin` is validated (invalid → `403`). A missing
  `MCP-Protocol-Version` header is refused (the server does not implement
  pre-2025-06-18 clients).
- **Responses:** single JSON object per request (no SSE streams in v1).
  `Accept: application/json, text/event-stream` from the client is served
  with JSON.
- **Deactivated = inert:** the endpoint checks the extension's active state
  at request time (the `ExtensionStateStore` read seam; MCP-02 wires the
  exact gate) — deactivated → `404`. The switch is the contract (Decision
  0019).

## 4. Read/context tools (`mcp.read`)

List shapes carry the house pagination: `limit` (default 50, **max 100** —
the measured house convention: `api/search.php` caps at 100, `api/entries`
defaults to 100) + `page`, answered as
`{ page, per_page, total, total_pages, has_more }`. Every list is bounded —
no unbounded scan exists on this surface (the tripwire doctrine, Decision
0055).

| Tool | Input | Output (result payload) |
| --- | --- | --- |
| `list_collections` | `{ locale? }` | `{ collections: [{ name, title, blueprint: { fields: [{ name, type, label, required }] } }] }` |
| `list_entries` | `{ collection, locale?, status? ("draft"\|"published"), search?, limit?, page? }` | `{ entries: [{ slug, status, locale, updatedAt, title }], pagination }` |
| `get_entry` | `{ collection, slug, locale? }` | `{ slug, status, locale, title, fields, body, revisionHead: { number, date } }` |
| `list_pages` | `{ locale?, limit?, page? }` | `{ pages: [{ slug, title, locale, updatedAt }], pagination }` |
| `get_page` | `{ slug, locale? }` | `{ slug, title, locale, fields, body }` |
| `get_globals` | `{ locale? }` | `{ globals: { …card fields… } }` |
| `list_media` | `{ limit?, page? }` | `{ media: [{ file, title?, alt?, description?, width?, height?, size?, modified? }], pagination }` — metadata only, never binaries |
| `read_blueprint` | `{ collection }` | `{ collection, blueprint: { fields: [ …full definitions… ] } }` — read-only |

## 5. Analysis tools (`mcp.read`)

Read-only reports. The agent draws conclusions from these primitives; the
server writes nothing.

| Tool | Input | Output |
| --- | --- | --- |
| `report_missing_fields` | `{ collection, locale?, limit?, page? }` | `{ missing: [{ slug, title, fields: [names] }], pagination }` |
| `report_missing_alt_texts` | `{ limit?, page? }` | `{ missing: [{ file, title?, alt? }], pagination }` |
| `report_locale_gaps` | `{ collection, defaultLocale?, limit?, page? }` | `{ gaps: [{ slug, presentLocales, missingLocales }], pagination }` |
| `report_stale_entries` | `{ collection, days, limit?, page? }` | `{ stale: [{ slug, title, updatedAt, ageDays }], pagination }` |
| `report_duplicates` | `{ collection }` | `{ duplicates: [{ field: "title"\|"slug", value, slugs: [...] }] }` |
| `collection_overview` | `{ collection }` | `{ collection, counts: { byStatus: { draft, published }, byLocale: { … }, total } }` |

## 6. Draft-write tools (`mcp.draft.write`)

Every write lands through the content module's existing save seams — tools
never write files directly. **The invariant (testable rule):** *an MCP write
never changes published content in place — the resulting state is always
draft, or the call is refused on a published target by name.*

| Tool | Input | Output |
| --- | --- | --- |
| `create_entry_draft` | `{ collection, fields, body?, locale? }` | `{ entry: { slug, status: "draft", … } }` |
| `update_entry_draft` | `{ collection, slug, fields?, body?, locale? }` | `{ entry: { … } }` — published target → refusal |
| `create_page_draft` | `{ slug?, title, fields?, body?, locale? }` | `{ page: { slug, status: null, title, locale } }` — pages declare no publish state (measured: no status in the model, the panel or the frontend), so the status is null, not a fiction |
| `update_page_draft` | `{ slug, title?, fields?, body?, locale? }` | `{ page: { … } }` — published target → refusal |
| `set_translation_draft` | `{ collection, slug, locale, fields?, body? }` | `{ entry: { locale, status: "draft", … } }` — a locale variant as draft |
| `set_media_metadata` | `{ file, title?, alt?, description? }` | `{ media: { file, title, alt, description } }` — metadata has no publish state |

The page-draft shape, decided (MCP-08): Decision 0056's intent is that
this catalogue describes the shipped surface — so the catalogue moved to
the code, not the code to the catalogue. The old row promised
`status: "draft"`; a page declares no publish state (measured), and a
fiction would be worse than the null. The code had already named this
as the one line the measurement bent (MCP-05); this row is the
correction.

## 7. Refusal shapes (normative)

| Refusal | Level | Shape |
| --- | --- | --- |
| Invalid / expired / revoked token | HTTP | `401` JSON error — **before any tool runs** |
| Valid token, missing permission | HTTP | `403` JSON error — before any tool runs |
| MCP token without finite expiry | HTTP | `403` JSON error — the token carries an `mcp.*` scope but no finite expiry; create/rotate refuse this at the source, the endpoint refuses tokens the store already holds (Decision 0056) |
| Unsupported protocol version | HTTP `400` | JSON-RPC `UnsupportedProtocolVersionError`, `supported: ["2026-07-28"]` |
| Missing/mismatched required header | HTTP `400` | JSON-RPC `-32020` `HeaderMismatch` |
| Invalid `Origin` | HTTP `403` | JSON-RPC error without `id` |
| Unknown method | HTTP `404` | JSON-RPC `-32601` `Method not found` |
| Tool absent from the catalog | JSON-RPC | error `-32602` `Unknown tool: <name>` |
| Published target (write) | tool result | `isError: true`, named message ("…publish in the panel") |
| Target not found | tool result | `isError: true`, named message |
| Rate limit | HTTP | `429` (the house shape) |
| Extension deactivated | HTTP | `404` (inert) |

Protocol, auth and permission refusals happen at the HTTP layer (the token
is verified before dispatch); domain refusals (published target, not found)
are tool results. The distinction is what MCP-07's battery asserts.

## 8. Audit shape

Every `tools/call` is audit-logged (the mechanism is MCP-05's; the shape is
normed here): **actor** (the token's `user_id`), **tool**, **target**
(names and ids — collection, slug, file), **result** (success or the
refusal name), **timestamp**. Never content bodies, never field values,
never token material.

## 9. The absent-tools list (normative)

Absent from `tools/list`, refused if called (`-32602`):

- publish / unpublish
- delete / trash / restore
- blueprint or collection creation/editing
- template / `site/` file access
- file upload / move / delete
- user and token administration
- site configuration
- extension management

A tool that a later version wants enters through a **new decision**, not a
widened catalog (Decision 0056). MCP-07's battery carries this list verbatim
and asserts the absence — of the tools and of the permission names behind
them.
