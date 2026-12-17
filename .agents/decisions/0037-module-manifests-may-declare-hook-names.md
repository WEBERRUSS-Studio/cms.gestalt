# 0037 — Module manifests may declare their own hook names

**Date:** 2026-12-09
**Status:** accepted
**Deciders:** agent (scoped session autonomy, reasons recorded) — the maintainer may
re-open; the record then gets a successor, not an edit
**Related:** ARCH-07 (the module-hook registration row on the quality board, ops zone),
Decision [0031](0031-name-the-layers-core-modules-extensions.md) § 3 and § 7,
`tests/core/CoreBoundaryTest.php` rule 5, `core/extensions/manifest-validator.php`,
ARCH-03 (the same contribution pattern one layer down, Decision 0031 § 3)

## Context

0031 § 3 fixes the boundary line: "the **registry mechanism** (field types, field groups,
hook names) stays Core". Extensions sit on the ecosystem side of that line: their manifest
`hooks` key is validated by the shared validator and the declared names are accepted by
`CoreBoundaryTest`'s hook rule. Modules do not: measured at `tests/core/CoreBoundaryTest.php:620`
(`$registered = $dir === 'extensions' ? … : []`), and `ManifestValidator::validateModuleManifest`
actively **refuses** a `hooks` key ("belongs to extension.json"). So a module domain event must
add a Core `HookNames` constant — inside the module's own feature commit, which 0031 § 7
forbids. The boundary rule therefore enforces the Core-only half of the contribution pattern
and closes the module half.

## Decision

**A `module.json` may declare an optional `hooks` object (event name → hook file), validated
by the same validator and the same rules the extension key carries, and the declared names
count as registered for `CoreBoundaryTest`'s hook rule in `modules/` too.**

The mechanism stays Core in every part the criterion touches: the validator is Core, the
event bus is Core, the boundary rule is Core, and the `HookNames` constants remain the
Core-side seam for events Core itself fires. What moves to the module is only the **data**
of the name — exactly the line ARCH-03 applied to the bundled field types under the same § 3
sentence ("the bundled field types become content-module registrations into it").

Scope deliberately not taken here: **no runtime hook loader for modules**. First-party
module code is classes and registers listeners where it is constructed (the pattern already
live in `core/events/bootstrap.php`); an extension-style manifest-file loader would be
invented machinery with no first consumer. The first real module domain event lands with
the feature that needs it, and *that* change decides whether a loader is worth wiring.

## Rejected alternative — recorded, not hidden

**Keep every hook name in Core `HookNames`.** It keeps the rule simpler but contradicts § 7:
the only way for a module to carry a domain event becomes a Core edit inside a feature
commit, or a separate core PR whose entire content is one constant — ceremony that pushes
agents toward firing ad-hoc string events the rule then cannot see. Rejected on the
decision's own source (0031), not on taste.

## Consequences

- `validateModuleManifest` accepts `hooks` and validates it through the same shared code
  path as the extension key (same event-name pattern, same file-path rules) — one validator,
  both kinds, per 0031 § 4.
- `CoreBoundaryTest` rule 5 resolves module-declared names; removing a declaration makes
  the firing module violate the rule again (pinned by `ModuleHookDeclarationTest`, fixture
  in the scratch tree — no fake module is shipped in `modules/`).
- A module that wants a **public, contract-level** event (one Core or other packages call
  by name) still needs a `HookNames` constant — declaring is for the module's own domain
  events, which is what the `domain.action` pattern expresses.
