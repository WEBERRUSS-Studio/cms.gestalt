# 0056 — MCP is an editorial interface; the catalog is normed before any endpoint

**Date:** 2026-12-12
**Status:** accepted
**Deciders:** maintainer (the four scope answers, planning conversation
2026-12-11) + agent (measurement, placement decision, spec, record)
**Related:** [0019](0019-every-plugin-is-documented-and-portable.md) (every
extension is documented; its switch is the contract),
[0031](0031-name-the-layers-core-modules-extensions.md) (the three pillars —
Core knows shapes, never names),
[0055](0055-the-storage-seam-stays-open-for-a-database-driver.md) (the
tripwire doctrine the pagination caps derive from), `roadmap.md` (the MCP
bullet), `docs/mcp-tool-catalog.md` (the normed contract every MCP row
implements), the ops board `.agents/tasks/mcp/` (MCP-01…07)

## Context

The roadmap carried a standing condition: MCP "needs a decision record before
it is built". The maintainer decided the shape on 2026-12-11 — four scope
answers, recorded in the planning conversation and in the board plan:

1. **Access:** HTTP endpoint, token per user (the existing `ApiToken` seam —
   user-bound, permission-scoped, expiring, revocable), rights intersected
   with the bound user's panel role. No shared admin token, no sessionless
   anonymous surface.
2. **Writes:** drafts only. Publishing, unpublishing, deleting/trashing and
   overwriting a published entry stay human acts in the panel; a write aimed
   at a published target is refused by name.
3. **Scope:** content (entries, pages, globals, translations, collections
   read-only) plus media **metadata** (alt text, title, description). No
   template creation or editing, no blueprint/collection structure changes,
   no site config, no user/token administration, no file upload/delete/rename.
4. **Analysis:** read-only tools; the agent draws conclusions from the
   primitives, the server runs no LLM and writes no analysis verdicts into
   content.

The alternatives the decision weighed: **stdio-local** (a subprocess per
editor — rejected: no per-user token seam, no panel identity, no audit),
**read-only-only** (rejected: the editorial companion that cannot draft is
half the decided scope), **full-write** (rejected: publishing through an
agent removes the human review surface the revision flow is).

Measured on `main` @ `e9afeeab` (2026-12-12) for the two questions the plan
delegated to this record:

- **Placement — the gate mechanics.** `extensions/` is served (the shipped
  configs deny only `extensions/*/runtime/`, measured in `.htaccess` and
  `nginx.conf`); a first-party extension already owns a management endpoint —
  `extensions/webhooks/api.php`, a real file ("no rewrite involved") that
  requires `api/bootstrap.php`, gates with `Auth::requirePermission` + CSRF +
  `RateLimiter`, and is "inert when deactivated". The endpoint is not listed
  in any `public_paths` — the Password Gate refuses it during a lockdown,
  which the webhooks header records as correct. The Core boundary test passes
  either way: the endpoint is one real `.php` file.
- **The protocol revision.** The current MCP specification revision is
  **2026-07-28** (modelcontextprotocol.io, read 2026-12-12). It made MCP
  stateless: the `initialize`/`notifications/initialized` handshake is gone,
  every request carries its version in `_meta` plus the
  `MCP-Protocol-Version` header, and `server/discover` is the mandatory
  discovery RPC. The plan's literal subset ("`initialize` + `tools/list` +
  `tools/call`") describes the handshake era; the revision it names as
  current does not have `initialize`.

## Decision

**MCP is an editorial interface** — the four scope answers above, and nothing
wider. The v1 contract is normed in `docs/mcp-tool-catalog.md`; this record
settles what the plan delegated:

1. **Placement: the first-party extension `extensions/mcp/` owns the
   endpoint** (`extensions/mcp/api.php`), on the measured webhooks precedent.
   Reasons: the switch contract (Decision 0019 — deactivated = inert) is an
   extension property a module does not have; MCP is a companion interface,
   not a product domain (Decision 0031 — the extensions layer carries
   cross-cutting behaviour); the endpoint shape is measured and proven in
   this tree. The alternative (a thin `api/mcp.php` transport over a module
   service) is recorded and rejected: it buys nothing the extension shape
   does not, and costs the deactivation contract.
2. **Transport: Streamable HTTP, protocol version 2026-07-28 pinned** (the
   current revision, measured). Method subset: `server/discover`,
   `tools/list`, `tools/call` — the plan's minimal-surface intent, adapted to
   the stateless revision (`server/discover` replaces `initialize`'s
   discovery role). Single JSON responses; no SSE streams, prompts,
   resources, sampling or roots in v1. Unsupported versions and legacy
   handshake-era clients are refused by name
   (`UnsupportedProtocolVersionError`, supported: `2026-07-28`); dual-era
   support is a later decision if client friction asks for it.
3. **Permission names: `mcp.read` and `mcp.draft.write`** — token scope ∩
   the bound user's role, both required (the existing `hasPermission`
   intersection). There is **no publish permission name in the MCP catalog
   at all**; MCP-02 norms the seam (expiry mandatory, the gate, the
   rate-limit bucket).
4. **The draft-write invariant is a testable rule:** *an MCP write never
   changes published content in place — the resulting state is always draft,
   or the call is refused on a published target by name.* The MCP-07 battery
   asserts it against every draft-write tool.
5. **The absent-tools list is normative:** publish/unpublish, delete/trash/
   restore, blueprint or collection creation/editing, template/`site/` file
   access, file upload/move/delete, user and token administration, site
   configuration, extension management — absent from `tools/list`, refused
   if called. A tool that a later version wants enters through a new
   decision, not a widened catalog.

## Consequences

- Nothing ships as MCP until the token-scope seam (MCP-02) is proven and the
  endpoint exists behind it — the roadmap condition stands; the record and
  the catalog are the first step, and they are this one.
- The endpoint is inert when the extension is deactivated (the switch
  contract); MCP-02 wires the exact state check.
- The audit shape is normed in the catalog (actor, tool, target, result —
  never bodies or token material); MCP-05 carries the mechanism.
- `roadmap.md`, `README.md` and `project.md` point at this record and the
  catalog; the landing page's "MCP-ready" claims are corrected under MCP-07's
  docs subtask (site-owner copy — not silently rewritten here).
- The ops board rows MCP-02…07 implement against the catalog; the catalog is
  the contract, this record the decision.
