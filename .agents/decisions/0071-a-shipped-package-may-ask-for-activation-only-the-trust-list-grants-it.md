# 0071 — A shipped package may ask for activation; only the operator's trust list grants it

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** agent (DES-06 pilot, measurement, record) against the approved
board row; the pilot exposed the gap, this record decides the rule

**Related:** Decision 0067 (D1's `site/`-as-overlay needs a shipped default
presentation once the starter design becomes a package), Decision 0031 §2
(the trust list is one tracked config value; core names no slug), Decision
0064 (the operator owns trust), and audit SEC-3 (a manifest can never mark
itself trusted).

## Context

The DES-06 pilot moved the product's starter presentation — 16 templates,
7 components, 4 178 stylesheet lines — out of `site/` into the shipped
`default-design` extension. A fresh installation has no extension settings
file, and extension activation lives in that file: with the pilot merged
and no further rule, a fresh site answered **404 on every page** (measured
on the release tree, and again as export-child 404s once the presentation
door was reached). The alternatives on the table before deciding: keep the
starter in `site/` (re-forks exactly what 0067 D1 exists to stop), have
core name the slug as a built-in default (violates 0031 §2's one-tracked-
list rule), or let `ext:install` activate new packages (turns installation
into execution without an operator act — rejected outright).

Measured along the way: activation was **re-derived inconsistently** — the
template filter's wiring and the field-group registry read the raw settings
file while the Router read the resolved extension state, so "activated"
and "heard" disagreed for any package without an explicit settings entry.

## Decision

1. **A manifest may declare an activation default** — `"default_activated":
   true`, a boolean (the manifest gate refuses any other shape; the module
   manifest blocklist keeps it out of modules). It is an **ask**.
2. **The default fires only under the operator's trust list** (`extensions.verified`,
   0031 §2): a package the operator has not trusted is inert no matter what
   its manifest asks. An installed package never makes itself live.
3. **Explicit state always wins**: with any settings entry for the slug —
   including `activated: false` — the recorded state stands. `ext:deactivate`
   is final until `ext:activate`.
4. **Resolved activation state is the only gate.** Every consumer (template
   and component resolution, hook wiring, the field-group registry, the
   static export) reads the resolved state, never the raw settings file;
   the hook wiring no longer receives the settings store at all.
5. The release's `config.example.php` names its own bundled slugs as
   trusted, so an installation made from the example presents out of the
   box; an installation that leaves the key out trusts nothing — 0031 §2's
   safe direction stays testable.

## Consequences

- A fresh install renders the starter design with zero operator acts; the
  rollback verb is `ext:deactivate` and it is honest — presentation goes
  inert immediately (measured: 404 in 40 ms), because the design is the
  presentation (0067 R4's state-only switch).
- Third-party packages can carry the key and it does nothing until the
  operator adds the slug — the same asymmetry that keeps `verified` out of
  manifest reach.
- The inconsistency found in Context is paid in the same change, and
  `StarterDesignActivationTest` pins all four rules.

## Alternatives (briefly)

- **Keep the starter in `site/`**: cements the fork model 0067 measured as
  the debt; rejected.
- **Core names the slug**: a core constant naming a package violates 0031
  §2; rejected.
- **`ext:install` activates**: execution without an operator gate; rejected
  without measurement.
