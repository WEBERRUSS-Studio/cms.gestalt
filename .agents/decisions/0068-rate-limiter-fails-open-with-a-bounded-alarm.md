# 0068 — The rate limiter fails open on store failure, with a bounded alarm

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** agent (SEC-04, measurement, record) against the approved board row,
whose recommendation this record adopts; the operator holds the veto

**Related:** the per-address attribution rule the limiter keys on (an internal
record — the client behind a declared proxy, read right to left out of
`X-Forwarded-For`), the 2026-12 store relocation that moved the counters under
the refused cache root and made the failure surface one directory, and the MCP
audit's log posture (actor/outcome, never bodies — the alarm line follows it).

## Context

Measured 2026-12-14 (security board row SEC-04): when the counter file cannot
be opened or locked, `RateLimiter::attempt()` returns *allow*. The stats
counter `fail_open` moves and an `error_log` line prints — but the line is
**unbounded**: with the store directory broken or full, every single request
writes its own alarm, so the failure floods the very log an operator would
read, and the only test was a source-text grep for the string `error_log`, not
a behaviour pin. The attack shape is real: fill the disk or invalidate the
store directory and every credential throttle on the panel (login, API, MCP)
is disabled — today without an alarm shape anyone would notice amid the flood.

## Alternatives (briefly)

- **Fail closed** (refuse everything while the store is broken): rejected. The
  panel's other gates — CSRF, sessions, roles — still stand without the
  limiter, and the limiter is a defence against volume, not the only door. A
  full disk would turn into a total lockout of every editor: the store failure
  becomes a denial-of-service worse than the one it guards.
- **Stay silent** (status quo): rejected. Silence means the attacker's
  cheapest move against the credential defence is invisible.
- **Log every incident unbounded**: rejected by the row itself — a failing
  store must not flood its own log; on a full disk, logging is the most
  expensive thing to do.

## Decision

1. **D1 — Fail open.** A broken or unopenable counter store allows the request
   (availability first; the rejected alternative above). This half is
   unchanged behaviour.
2. **D2 — The alarm is mandatory and bounded.** Every store failure produces
   the `fail_open` stat **and** a security-channel alarm (`error_log`, prefix
   `[RATE-LIMIT]`). The first incident in a window logs immediately; further
   incidents inside the window are counted silently; the next alarm after the
   window carries the suppressed count. One line per window, the count never
   lost.
3. **D3 — The line names the store path and the reason, never client data.**
   Counter file names are digests; the bucket key — which can name a client
   address — must not appear in the line. The log posture is the audit's:
   actor/outcome shape, never bodies.

## Consequences

- One bounded logger in the limiter replaces the two ad-hoc `error_log` calls.
- The behaviour gets pins, not source greps: unwritable store → request
  allowed, exactly one alarm line for six failures, the suppressed count
  surfaces with the next alarm after the window, and the line carries no
  address.
- The operator-facing consequence: a degraded store is loud but quiet —
  `grep '[RATE-LIMIT]'` on the error log answers "is a throttle disabled?"
  with a per-window line and a count instead of a wall.
