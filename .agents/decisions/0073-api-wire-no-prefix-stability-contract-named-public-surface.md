# 0073 — The API wire: no version prefix, a written stability contract, and a named public-surface allow-list

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** agent (API-01, measurement, record) against the approved board
row; the product lens opened the question, this record decides it

**Related:** Decision 0056 (the MCP token seam: user-bound, permission-scoped,
expiring, revocable — rights intersected with the bound user's role), the
editorial/panel wire tests (`tests/api/`, `tests/apiWireContract.test.js`),
and the extension boundary of Decision 0031 §5 (packages are code, not
HTTP callers).

## Context

Measured 2026-12-14: 77 endpoint files under `api/`, no version segment,
`gestalt_min_version` exists for package manifests only, and the panel pins
the wire by tests — honest while the panel is the only consumer. The API-token
seam and the MCP door are how third parties arrive, and the first external
consumer makes every wire change breaking. The board asks three questions:
version posture, the consumption rule, and deprecation mechanics.

## Decision

1. **Version posture: no `/v1` prefix — a written stability contract instead.**
   Prefixing 77 endpoints now renames everything for no protection: the
   prefix promises a parallel version world the product has no plan to run.
   The contract, stated where integrators read (developer guide):
   **the JSON wire of an endpoint is stable within a major release line;
   a breaking wire change is a major-version act; deprecations get at
   least one full changelog cycle with the panel moving first.** The
   contract starts at `0.1.0`.
2. **The consumption rule: a named allow-list is the public surface.**
   External integrations build against exactly these read endpoints (18 of
   the 77 files):
   `collections` index+show, `entries` index+show, `pages` index+show,
   `search`, `blueprints` index+show+docs, `files` index+folders+usage+thumbnail,
   `revisions` index+show, `locales` index+translations.
   Token holders may reach other endpoints whenever the permission
   intersection (0056) allows — nothing here widens or narrows a gate —
   but anything outside the list is **panel surface**: it keeps the
   stability contract, it carries no integration support, and the panel
   may reshape it a major ahead.
   Ops and auth endpoints (`tokens/*`, `update/*`, `users/*` mutations,
   `login`, `logout`, `csrf-token`, `activity`, `cache`, `rate-limit-stats`)
   are named **not public surface at all** — integration work there is a
   sign the integration wants a different product.
3. **Extensions consume code, not the wire.** The extension API seam stays
   where it lives today — the modules' PHP service classes and core — and
   a package calling the HTTP API of its own installation is outside the
   boundary (same-origin loops buy no permission model the process didn't
   already have).
4. **Deprecation mechanics made official** (the de-facto rule, written):
   a deprecated wire shape is announced in `changelog.md` with its removal
   version, the panel and the MCP catalog move in the announcement release,
   and removal lands no earlier than the next major. The wire tests ride
   every leg — the deprecated shape stays pinned until it is removed.

## Consequences

- No migration row: the `/v1` leg the board held open is not taken, so the
  named follow-up stays unbegun by design.
- The MCP tool catalog gains one pointer at the contract — MCP answers
  through the same wire, so its scope answers (0056) and this surface
  answer are the two halves one integrator reads.
- The allow-list is a short list on purpose: growing it is a decision act,
  not a documentation habit.

## Alternatives (briefly)

- **`/v1` now**: 77 renames plus the panel's fetch layer, for a promise
  (parallel versions) the release plan (one public artifact line) rejects;
  rejected — the contract carries the same weight at zero surface cost.
- **"All endpoints are public surface"**: makes every panel reshaping a
  breaking act and the 18-read/77-file ratio an accident rather than a
  position; rejected.
