# 0067 — Design extensions resolve at runtime under a site contract

**Date:** 2026-12-13
**Status:** accepted
**Deciders:** maintainer (planning conversation 2026-12-13; the no-code-debt
requirement set the five conditions) + agent (measurement, record)

**Related:** [0031](0031-name-the-layers-core-modules-extensions.md) (two
package kinds, no third layer — unchanged),
[0059](0059-extensions-are-managed-from-the-terminal.md) (the operator CLI is
the install door — preview minting rides it),
[0064](0064-update-trust-anchor-is-operator-owned.md) (config overrides are a
test/staging seam, not an operating concept — D3's precedent),
[0006](0006-no-plugin-marketplace.md) (local-only install source — unchanged).
The extension-vocabulary and design-extension definitions decided the same day
are restated here by substance where needed (the design extension declares a
`templates` directory or listens on `template.file`).

## Context

Measured 2026-12-13: **no live site ships a design package** — every design is
a loose `site/` fork. The product starter site: 25 PHP files / 2 060 lines, 16
templates, 7 components, 4 178 CSS lines. A production agency site: 23
templates, 8 components, 9 564 CSS lines, 46 site-level tests. One project
site carries **30 components** — component-heavy designs are not packageable
today: `Renderer` resolves one flat components directory
(`core/template/renderer.php:23`), `component()` (`:220`) has no chain and no
filter. The template half of the seam ships and is productive (manifest
`templates` + the `template.file` filter, nine design extensions ride it).
Exposure: `site/` is server-denied, `extensions/` is served — package
templates are directly URL-executable PHP and the only defense is a per-file
guard convention. Export roots are hardcoded
(`ExportVerifier::DESIGN_ASSET_ROOTS`, `export-verifier.php:50`). Staging
exists only as per-project development directories; **core has no runtime
environment concept**.

The core question was the package form: a design resolved at runtime versus an
operator artifact swapped into `site/`. An eight-role review (architect,
security, product, operator, front-end developer, partner, agent operator,
customer) compared both; the architect verdict: the accruing debt is the
fork-everything model, not the seam.

## Decision

1. **D1 — The site contract.** `extensions/` holds versioned, reusable
   behaviour and appearance and never knows the concrete site; `site/` holds
   identity only — content, config, media, instance data, deliberate
   overrides. **`site/` is an overlay, not a fork.** The boundary is enforced
   by a CI tripwire (a site-contract test: a measured site-root PHP allow-list
   plus a no-classes-in-templates rule), not by prose.
2. **D2 — The package form is the runtime design extension.** A design
   package stays an extension; enable/disable is its lifecycle, resolution is
   per-request. Five conditions, all required:
   - **R1** — precedence in one sentence: *a template or component resolves:
     `site/` override → active design extensions in activation order →
     core/site default; nested calls follow the same chain.* No caller-origin
     special cases; if the sentence needs a "but", the seam does not ship.
   - **R2** — the web guard is one server-level rule (the shipped Apache and
     nginx configs deny direct execution under package presentation roots,
     mirroring how `site/` is denied); per-file guards are never the norm.
   - **R3** — export asset roots are declared in manifests; the verifier
     collects from active packages instead of a growing constant.
   - **R4** — activation never copies files into `site/`; state lives in the
     settings store. Coexistence of site override and package file is the
     feature, not drift.
   - **R5** — the contract (D1) is a test, so drift turns CI red.
3. **D3 — Staging is a site, not an environment.** Staging = its own site
   directory with its own content, config, secrets and extension state. The
   sync sequence is staging-first, production second. Content flows
   production → staging **strictly one-way** (flat-file: the pull is a file
   copy; the tool has no reverse verb). **Rejected: per-environment state
   inside one installation** (one `site/`, two extension states) — hidden
   state drift in one process; config overrides stay a test seam (0064). A
   **signed, expiring preview token** renders the live site through an
   inactive design extension: no state change, `noindex`, cache bypass, absent
   from static export; minting rides the operator CLI (0059).

## Consequences

- Follow-on work: a component-resolution seam (R1), a server-level guard rule
  (R2), declarative export roots (R3), the site-contract tripwire (R5), a
  starter-site pilot and the preview resolver; plus staging sequencing,
  one-way content tooling and a cross-site extension-state comparison for the
  operator CLI.
- R2 closes an exposure that exists **today** independent of packaging: any
  active extension's templates are web-reachable PHP now.

## Alternatives (briefly)

- **Operator artifact:** a CLI swap of `site/` presentation trees with
  backup/rollback. Cheaper (no core change, components travel as files), and
  rejected with costs: it **cements the fork model** (after every swap the
  design is `site/` code again — cross-site deduplication never happens),
  forbids two designs coexisting (no preview, no A/B, no parallel relaunch),
  requires filesystem access to the site tree and thereby excludes partners,
  and breaks the one-installable-word rule by inventing a second installable
  kind. It remains the fallback if any R-condition fails in the pilot —
  recorded, not reserved.
- **Component seam with caller-origin precedence** (package-in-package
  resolution by call site): rejected before design — the exception spiral is
  the classic debt factory this record exists to prevent (R1's one-sentence
  rule is the guard).
- **Per-environment state within one install:** rejected as stated in D3.
