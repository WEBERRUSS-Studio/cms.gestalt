# 0069 — Password rotation kills stale credentials: sessions compare, tokens are dropped

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** agent (SEC-07, measurement, record) against the approved board
row; the row pre-stated the recommended mechanism and the admin-reset answer,
this record decides the halves it left open (null stamps, drop-vs-compare)

**Related:** the password-expiry mechanism that already writes and reads
`password_changed_at` (the field this record rides — substance inline, no
published number), the config-address rule of Decision 0016 (the compare
reads the installation's own config), and the stateless API-token half of the
same auth door.

## Context

Measured 2026-12-14 (assessment finding F11, board row SEC-07): changing a
password regenerates **only the caller's** session id. Every other live
session of that user and every API token bound to that user keeps working —
the stolen credential survives the incident response the rotation is supposed
to BE. Measured while planning the fix: `api/users/update.php` writes a new
password hash without stamping `password_changed_at`, so the admin-reset path
leaves even the compare blind.

The token/session store is flat files: there is no session-id list to revoke
against, no token lineage table. The mechanism must be something the existing
shape answers.

## Alternatives (briefly)

- **Session-id registry** (track every session id, delete the user's at
  rotation): rejected — a new stateful store to keep consistent (crash, two
  installs, cleanup), for one question that two timestamps answer.
- **Tokens carry the same compare** (token issued-before-stamp is dead):
  rejected by its consequence — dead tokens stay LISTED, the panel shows
  credentials that answer 401, and every token verify grows a user-config
  read. The list should be the truth.
- **Drop sessions and tokens both by rewrite**: impossible for sessions
  (nothing to rewrite — flat stores, session files live in the OS session
  path keyed by browser).

## Decision

1. **D1 — One compare, at one door.** `AuthSession::check()` — the door every
   authenticated API request already passes — requires the session to carry
   the user's **current** `password_changed_at`: a session stamped **before**
   the current stamp ends (logout, 401); the actor's own session carries the
   new stamp and survives. Not per-endpoint: one gate, gate-visible.
2. **D2 — A null stamp on either side is the legacy seam.** Sessions issued
   before the field existed, and configs whose user never changed a password,
   carry nulls; login has always written the field at login, so a fresh
   session is never null-by-accident. Legacy null sessions age out through
   the absolute 24 h session timeout — the seam is bounded, not open.
3. **D3 — Tokens die by removal.** At every password rotation (self-change or
   admin reset) the user's API tokens are **removed from the store**, and the
   rotation's answer **names them**. The panel's token list stays the truth;
   "revoked" never means "listed but 401".
4. **D4 — An admin resetting another user's password kills that user's
   credentials.** Sessions die at the next request through D1, tokens through
   D3; the acting admin's own session survives (their password did not
   change). The reset reads as a reset — which is why the update path now
   stamps `password_changed_at` (measured: it did not).

## Consequences

- The compare rides one function; every endpoint inherits it for free — and
  so does every future one.
- Password rotation now has a visible, named consequence in its own answer
  (the token names), which the row demanded and the panel can surface.
- A user rotating their own password breaks their own integrations on
  purpose: that is what incident response looks like in a flat-file store;
  re-minting a token is the documented path back.
- Pins: second-session 401 at the wire (spawned child), stale-stamp session
  death at the door, null-stamp seam alive, tokens dropped and named by both
  rotation paths, and the update path stamps now. E2E: two browser contexts,
  one rotation, the other answers 401.
