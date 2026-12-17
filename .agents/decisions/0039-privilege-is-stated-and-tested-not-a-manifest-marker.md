# 0039 — Privilege of the password gate is stated and tested, not a manifest marker

**Date:** 2026-12-09
**Status:** accepted
**Deciders:** agent (scoped session autonomy, reasons recorded) — the maintainer may
re-open; the record then gets a successor, not an edit
**Related:** ARCH-04 (the password-as-privileged-extension row on the quality board, ops zone),
[0038](0038-api-alias-seam-is-accepted-shrinking-debt.md), Decision
[0010](0010-behavior-is-delivered-through-hooks.md), QUALITY-10 (the trust model row),
`tests/extensions/password/PasswordGatePrivilegeContractTest.php`

## Context

ARCH-04 hardens `extensions/password` — the only package whose failure mode is
"the site is open" or "the owner is locked out" — and its subtask 4 asks whether a
*privileged extension* should carry a review marker in its manifest (e.g.
`privileged: true`) or whether the operator-facing docs line is enough for a
first-party package.

Measured today: no runtime in the tree reads any such key — the validator would
parse it, the manager would store it, and behavior would be identical. The trust
model is settled ("installed code runs with the admin's capabilities", QUALITY-10 /
Decision 0010; no sandbox, no capability machinery — ARCH-04's own DoD forbids
inventing any).

## Decision

**No `privileged` manifest key. The privilege is carried by two artifacts that
actually bite:**

1. **The four-property contract as one named test set** —
   `PasswordGatePrivilegeContractTest`: armed→401-until-passed, deactivated→fully
   inert (no half-armed state), panel/API never load the gate (structural scan:
   no tracked `core/`, `api/`, `panel/`, `index.php` file may name the gate or
   its directory — measured clean, mutation-proven by planting a `require` in an
   `api/` probe), and inert inside a lifecycle bootstrap (mutation-proven by
   removing the guard — the 0.1.3 incident shape).
2. **One operator-facing statement** — the extension README's "Privileged — and
   what that costs" section naming the lockout recovery path (`/panel/` never
   loaded by the gate; or clear `extensions/password/runtime/`), plus one bullet
   in the developer guide's Extensions rules.

**Why not the marker:** a manifest key with no enforcement is decoration — it
cannot gate the gate (the loader runs package code with full capabilities either
way), and a review-visible field that no rule reads drifts into noise. The
decision's test: today, removing a hypothetical `privileged: true` from
`extension.json` changes nothing measurable — that is exactly the definition of a
useless field. What makes privilege real is that changing the package *breaks
named tests*, and that is now true.

## Rejected alternative — recorded, not hidden

**`privileged: true` in `extension.json` as a review marker.** It would give the
panel/validator something to display, but nothing in this architecture turns on
it; third-party "privileged" claims would imply a capability system that decisions
0010/0031 deliberately do not build. Rejected on the architecture's own terms.

## Consequences

- ARCH-04's DoD "no new sandbox or capability machinery" holds: this change set
  touches tests + docs + records only, zero production files.
- Any future extension that becomes privileged in effect (whole-site interception
  before routing) owes the same shape: a named contract test set + an operator
  statement — not a manifest claim.
- The structural scan is a standing rule, not a one-off: the day a bootstrap
  path requires the gate, `PasswordGatePrivilegeContractTest` fails naming the file.
