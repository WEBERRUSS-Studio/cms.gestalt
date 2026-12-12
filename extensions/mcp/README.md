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

## Status

The endpoint skeleton gates and refuses per the normed contract
(`docs/mcp-tool-catalog.md` §7). The tool registry itself arrives with the
catalog implementation (MCP-03); until then `tools/list` answers the empty
registry and `tools/call` refuses unknown tools — no fabricated tools.
