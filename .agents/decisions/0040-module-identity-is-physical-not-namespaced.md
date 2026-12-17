# 0040 — Module identity is physical: directory, manifest, and registry refusal — not a namespace

**Date:** 2026-12-09
**Status:** accepted
**Deciders:** agent (scoped session autonomy, reasons recorded) — the maintainer may
re-open; the record then gets a successor, not an edit
**Related:** ARCH-05 (the module-identity decision row on the quality board, ops zone),
Decision [0031](0031-name-the-layers-core-modules-extensions.md) § 2/§ 4,
QUALITY-17 (merged — basename-collision refusal),
`core/autoloader.php` (discovery), `docs/developer-guide.md` § How a module is discovered

## Context

ARCH-05 measured the type-level picture on `main` @ `d17aaa00`: all **21** classes under
`modules/content/src/` carry `namespace gestalt;` — the same namespace as Core; the
autoloader keys the module map by file basename; `ModuleRegistry` refuses a second module
shipping a basename the first owns (QUALITY-17); and the only thing stopping Core from
calling `gestalt\Entry` is `CoreBoundaryTest` (rules 1 and 2a, the string-literal shape
included). The row asks to record a choice between physical-only isolation (A),
per-module namespaces with an alias map (B), or namespaces for new classes only (C).

## Decision

**A — identity stays physical.** A module's identity is its **directory** (the identity,
per `ModuleRegistry`), its **manifest** (discovery and refusal), and its **class-name
ownership** (registry-time refusal of a colliding basename, plus the boundary test for
who may *reference* the class). `namespace gestalt;` stays the shipped shape for module
classes; extensions keep their own vendor namespaces (`PasswordGate`) because they are
standalone packages.

Reasons, each measured:

1. **Three enforcement layers already exist** — directory/manifest (discovery refuses a
   half-module), basename ownership (a colliding second module is *refused*, recorded in
   `refused()`, never silently skipped), reference discipline (`CoreBoundaryTest` rules
   1/2a/3/4 refuse Core and cross-module naming, token **and** string-literal shapes).
   A namespace adds a fourth that enforces no decision any of the three does not already
   refuse.
2. **The shadowing threat the namespace would answer does not exist here**: no
   marketplace (its machinery is deleted, 0031 § 5), discovery is local directory scan,
   and installation means admin-trusted ZIP upload (QUALITY-10 — installed code runs
   with the admin's capabilities). A third party cannot ship a module that shadows a Core
   name without also owning the machine.
3. **B's migration cost is measurable, not hypothetical**: 21 classes (`git ls-files
   modules | grep '\.php$'`), every reference in `core/`, `api/` (the alias seam of
   Decision 0038 included), `module.json`'s `content-provider` FQCN, the autoloader map,
   `CoreBoundaryTest`'s resolution, and a ~2 070-test suite — a large mechanical diff on
   a fixed public contract for zero behaviour change.
4. **B's pro — "classes become portable, modules independently reusable" — is not this
   product's goal**: the module-layer *runtime* is Core (`core/modules/`, knows the
   shape never a name), modules ship inside one installation, nothing links them from
   outside. Portability would be bought for a market the project decided against (0006
   as changed by 0031 § 5).

## Rejected alternatives — recorded with measured cost, not preference

- **B — per-module namespaces + compatibility alias map.** Cost as measured above; adds
  the alias map as a permanent object (an `api/` alias seam already exists and only just
  got counted — 0038). The boundary test would enforce slightly less, not more: it exists
  to refuse *named* references, and a namespace does not remove the need for it.
- **C — namespaces for new classes only, legacy allow-list that shrinks.** Two naming
  conventions coexisting with no expiry. The house pattern for temporary exceptions is
  an allow-list that bites both ways and *has* a removing task; C's list has no driver
  to empty it, and every new module class would first ask "which convention am I in?" —
  the ambiguity the row wants to end, kept on purpose.

## Consequences

- `rules/core-separation.md` states in one sentence that the boundary is test-enforced
  by design — physical identity is not a missing abstraction (subtask 2).
- The naming rule pins it for new classes: module classes are `namespace gestalt;`,
  uniqueness is the registry's job; nobody invents a per-module namespace as a private
  experiment (subtask 4). If B's day comes, it comes as this record's successor with
  the migration row open, not as drift.
- The discovery rule's text lives in one place — `docs/developer-guide.md` § How a
  module is discovered; the autoloader comments state the implementation facts and do
  not restate the rule (checked: no contradiction).
- No code moves in this record (the row's DoD), and QUALITY-17's refusal still holds —
  it is *named* as part of the identity mechanism now, not merely as a collision fix.
