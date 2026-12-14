# 0074 — Editing claims: advisory presence that changes what an editor sees, never what a save does

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** agent (EDT-01, measurement, record) against the approved board
row; the editorial lens found the reactive-only concurrency story, this
record decides the semantics

**Related:** Decision 0063 (the per-field three-way merge — the authority on
collision; this record changes nothing about it), Decision 0021 §
config-as-trust (the TTL is a config value), and the `.md.lock` litter
lesson recorded on the content-lock seam (sidecars must die on their own).

## Context

Measured 2026-12-14: the panel's only collision surface is the save itself —
`withContentWriteLock` serializes the write and the 0063 merge then explains
what collided (409, field marking, three answers). Nobody can see or claim
"X is editing" **before** typing; two editors learn about each other exactly
when one of them loses work-in-progress to a conflict dialog. Craft and
Statamic both carry presence; this is the client-pressure gap F16 names.

## Decision

1. **A claim is advisory presence, not a lock.** An editing session claims
   the document it has open (entries by id, pages by slug) with a heartbeat.
   Claims answer one question — *who else is in this document right now* —
   and they **never block or alter a save**: the 0063 merge stays the
   collision authority, the conflict dialog stays the fallback it is. The
   two halves are one story: presence before typing, merge at save.
2. **Lifecycle.** Claim on editor open; heartbeat while the editor is open
   (30 s cadence — one round trip, the answer is the claim list itself);
   release on editor close or navigation, best-effort on tab close. A
   missing heartbeat is the only expiry rule: a claim dies at TTL
   (default 90 s = three missed heartbeats; config `editClaim.ttl`), and a
   dead claim is deleted when anyone next touches the document's claims.
   No sweeper daemon, no cron — claims leave no litter (the `.md.lock`
   lesson, applied at the design level: the store is one JSON file under
   `.cache/`, never a sidecar in the content tree).
3. **Who sees what.** A claim carries user name, first-seen time and last
   heartbeat. Claim visibility follows the editor door: anyone whose
   permissions can open the document's editor can read its claims —
   nothing about claims is public surface (0073's allow-list does not gain
   an entry; an anonymous visitor sees nothing).
4. **Takeover is allowed twice.** After TTL the claim is gone and the next
   editor simply edits; while a live claim of **another** user exists, the
   panel offers an explicit **"take over"** that breaks it (logged as an
   info event: who broke whose claim, on which document). There is no
   refusal path — presence informs, it does not gate.
5. **Named non-goals** (the board's, restated as the record's): no
   checkout/checkout-out, no "locked out" state, no cross-device or
   cross-tab presence beyond these claims, no realtime push channel —
   polling the claim list is the whole transport.

## Consequences

- The claim round trip is one small POST per editor per 30 s; the response
  carries the claim list, so the banner and the heartbeat share one
  request. Editors already poll the claim list when they open.
- The privacy line is an operation, not a new role: claim visibility rides
  the existing editor gate — an editor who may open the doc may see who
  else has it open; that is the same information Craft/Statamic show and
  this product's own audit trail already carries.
- E2E can measure the promise: B sees A's claim within one heartbeat;
  after A's tab closes the claim is gone within TTL (the config value
  makes the TTL testable without touching the default (the E2E instance
  ships the value 15 s in its seed).

## Alternatives (briefly)

- **Blocking soft lock (checkout model):** rejected by the board before
  this record and by the arithmetic — it turns the 0063 merge into a
  second-class path and makes a stale claim (crashed tab) a door that
  keeps the honest editor out.
- **Websocket/realtime presence:** rejected — the product has no push
  transport, and a 30 s poll of one JSON file buys the same visible answer
  at a fraction of the moving parts.
- **Per-document sidecars (the `.md.lock` shape):** rejected at the
  design level — per-file sidecars are the litter pattern the content-lock
  seam already had to learn; one pruned file under `.cache/` cannot
  outlive its claims.
