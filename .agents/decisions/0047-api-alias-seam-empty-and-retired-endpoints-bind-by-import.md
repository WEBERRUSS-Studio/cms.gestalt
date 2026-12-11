# 0047 — The `api/` alias seam is empty and retired; endpoints bind classes by explicit import

**Date:** 2026-12-11
**Status:** accepted
**Deciders:** agent (scoped session autonomy, reasons recorded) — the maintainer may
re-open; the record then gets a successor, not an edit
**Related:** Decision [0038](0038-api-alias-seam-is-accepted-shrinking-debt.md)
(**superseded by this record** — the seam it ratcheted is gone), Decision
[0043](0043-static-analysis-sees-api-seam-is-read-not-mirrored.md) (the seam reader it
recorded retires with the seam it read), Decision
[0031](0031-name-the-layers-core-modules-extensions.md) § 2, ARCH-09, ARCH-11
(`.agents/tasks/quality/ARCH-11-alias-seam-shrink.md`, closed by this act), ARCH-12

## Context

ARCH-11 emptied the seam of Decision 0038 instalment by instalment, 46 names down to
two: `Site` and `Collection`, the model roots. Every other name had left either by
taking an explicit `use` line (core-owned names — legal under rule 7) or by moving
behind a model surface (package-owned names — rule 7 refused endpoint imports of them).
The row's last step is the question those two names embody: every content endpoint
writes `new Site()` or `Collection::findByName(...)`, so what provisions the model
roots once the alias seam is gone?

Measured on `main` @ `caea5ff0`, 2026-12-11: **41 Site/Collection code references in
18 endpoint files** do not bind them by import (the other 23 use sites already
import; the static families are `Collection::findByName/all/allTrashed/findTrashed/
create/clearCache/title/softDeletesEnabled` and `Site::search/searchTerm/activities/
stats/components/clearCache`, plus 11 × `new Site()`).

## Decision

**The two model roots exit by explicit import, and the alias mechanism dies with its
last names** — which is what the ARCH-11 row already stated as its exit shape: "the
alias mechanism itself (`$gestaltApiAliases` + the `Config` block) is removed with its
last name."

- The 18 files take their `use gestalt\Site;` / `use gestalt\Collection;` lines —
  the same call sites, bound instead of magically resolved.
- `api/bootstrap.php` deletes the array, the `class_alias()` loop and its own dead
  package imports. Nothing re-aliases anything into the global namespace, anywhere.
- `tests/baselines/api-alias-seam.txt`, `tests/core/ApiAliasSeamTest.php`,
  `CoreBoundaryTest` rule 7 (collector + live test + seam readers) and
  `phpstan-api-aliases.php` are **deleted**, not left disabled. Decision 0038 is
  superseded: its debt was paid to zero, and a gate around a dead mechanism is
  ceremony.

**The new binding contract** replaces rule 7's seam contract: a gestalt class an
endpoint mentions — core- or package-owned — is named through an in-file `use` line
or the FQCN, and three gates hold it:

1. **PHPStan** — with no aliases to register, the analyser resolves exactly what PHP
   resolves. Measured at the empty-array step: 41 `class.notFound` errors over
   exactly those 18 files, zero after the imports. The seam used to be invisible to
   this gate (the reason 0038 kept `api/` out, and the reason 0043 built a reader);
   that problem no longer exists, so 0043's reader retires with its witness.
2. **`tests/api/ApiGlobalAliasTest`** — generalized from "core classes aliased or
   imported" to **all root-namespace gestalt classes, bare `Name::` and `new
   Name(`: must be imported or FQCN**. Mutation measured: strip
   `use gestalt\Collection;` from `api/trash/index.php` → red, "…a runtime 'Class
   not found' waiting for the branch". This is the runtime-side net — the collision
   half (ext-intl owns `Locale`, a bare call lands on the wrong class) is exactly
   what type analysis cannot see, and its witness test survives the seam.
3. **`tests/api/ApiEndpointContractTest`** — the static-call existence check reads
   each endpoint's own imports now instead of the bootstrap alias list; the net over
   wire-usable methods is unchanged.

## Rejected alternatives — recorded, not hidden

- **(a) Provision the roots through the ContentProvider contract** (`ModuleRegistry`
  handing `Site`/`Collection` to endpoints). The provider interfaces are read off
  what **Core** calls (core/router.php, core/template/renderer.php) — decision 0031
  § 2 says Core knows the shape because Core is the consumer. The endpoints call
  40+ distinct member shapes on these roots (measured § Context); mirroring the
  module's whole public API behind Core-owned interfaces to serve `api/`, which is
  the domain's own transport layer and explicitly **not** Core mechanics, is a
  second API with one consumer. Over-engineering; rejected.
- **(b) A request-scoped core factory surface** (`app()->site()`): a new global with
  the same invisibility the seam had, wrapped in a name that pretends otherwise.
  Rejected.
- **(c) Keep the two names in the seam forever** (declare the ratchet done at 2).
  A live `class_alias()` mechanism is precisely what made `api/` unanalysable for
  two years; keeping the machinery for its last two names keeps the failure mode.
  Rejected.

## Consequences

- ARCH-11 closes: seam 46 → 0, twenty-five instalments, mechanism removed at zero.
- New coupling from `api/` to a package class is now a visible one- or two-line
  import in review and a counted line to PHPStan — the coupling rule 7 fought was
  the **invisible** kind, and invisibility is dead, so the rule retires with it.
  Should a future row want to cap api/→package edges, it needs a new record.
- `api/bootstrap.php` gets shorter every instalment it used to grow; the per-request
  alias loop is gone (46 `class_exists` + 46 `class_alias` calls, down to zero).
- Wire shape unchanged: no URL, message or status moves; the panel E2E suite and the
  endpoint probes are the net, same as every instalment before it.
