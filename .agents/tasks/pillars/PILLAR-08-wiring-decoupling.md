# PILLAR-08: Wiring decoupling — Core mechanics stop naming the content domain

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress — Group A landed 2026-12-06 (dead-reference removal, recorded below); Groups B+C await the mechanism decision (owner)
> **Created:** 2026-12-06 | **Evidence base:** `6b720239`, re-measured 2026-12-06 | **Depends on:** PILLAR-05 (the measuring instrument), PILLAR-04 slice 1 (merged, PR #36 — the module the wiring names)

## Why this row exists

PILLAR-04 slice 1 moved the content bundle to `modules/content/` (PR #36, `b3f8686f`):
15 files / 8 078 lines, 100% renames, FQCNs unchanged. The move left **8 Core→domain
wiring references** — Core mechanics that still name the domain model directly. They are
listed in `CoreBoundaryTest::KNOWN_VIOLATIONS`, re-pointed from `removedBy: PILLAR-04`
to `removedBy: PILLAR-08` when this row opened (the expiry glob in
`testAllowListEntriesNameTheirRemovingTask` resolves `.agents/tasks/*/PILLAR-08*.md`, so
the row file and the re-point must land together — a re-point without the file fails the
suite). Each entry carries its `why` verbatim below.

This is not domain logic living in Core — the classification already moved that
(`.agents/notes/pillar-04-core-classification.md`: 48 infra / 15 domain / 1 split). It is
the front-controller, the renderer and the event bootstrap still **naming** `Page`, `Site`,
`Collection` and `Entry`. Removing the names needs a mechanism that does not exist yet;
deciding it is this row's first act.

## The 8 references, grouped

| Group | Reference | Why it exists (verbatim from the allow-list) |
| --- | --- | --- |
| A — events | `core/events/bootstrap.php -> gestalt\Site` | Locale hooks clear the per-locale site caches; only Site::clearCache() knows the cache keys it wrote. |
| B — router | `core/router.php -> gestalt\Page` | Front-controller mechanics resolve URL segments to page content files (Page::hasContentFile, new Page). |
| B — router | `core/router.php -> gestalt\Site` | The router builds Site for site/locale config during request resolution (new Site). |
| B — router | `core/router.php -> gestalt\Collection` | Collection routes: Collection::findByName for URL segments and the renderEntry(Collection) signature. |
| B — router | `core/router.php -> gestalt\Entry` | The entry-render closure type-hints ?Entry for the published/preview gate. |
| C — renderer | `core/template/renderer.php -> gestalt\Page` | The renderer's page API type-hints Page (render, renderCached, invalidatePageTemplates, findTemplate). |
| C — renderer | `core/template/renderer.php -> gestalt\Site` | The renderer injects the site config into every template (new Site). |
| C — renderer | `core/template/renderer.php -> gestalt\Collection` | Collection-aware rendering resolves collections by name for collection routes. |

## The mechanism decision (the owner's first act in this row)

The groups are independent — the row does not have to land as one sweep. Recommendation
with what each option costs:

- **Group A first (smallest, safest).** `Site::clearCache()` behind a cache-clear hook:
  the event system and the `{domain}.{action}` HookNames pattern already exist
  (`core/events/` — decision 0031's IoC surface, measured there at `2e77516`). The
  bootstrap registers a listener that clears the caches a locale change invalidates;
  Core names no domain class.
  Cost: one hook name + one listener registration; the cache-key knowledge moves to the
  module side (Site or the content module), which is where the keys are written.

  **Group A — landed 2026-12-06 as a dead-reference removal instead of a hook.** The
  recommendation assumed the listeners fire; measured before touching anything, they
  cannot: `core/events/bootstrap.php` is included by `index.php:128` (frontend
  requests) only, while `page.created`/`updated`/`deleted` dispatch from
  `api/pages/{create,update,delete}.php` alone — API requests load
  `api/bootstrap.php`, which never includes the events bootstrap, and
  `Events::dispatch()` with no registered listener is a no-op. The three
  `Site::clearCache()` calls were dead text on every dispatch path; the allow-list
  `why` ("Locale hooks clear the per-locale site caches") describes listeners that
  do not exist in the file. The real clearing already lives where the keys are
  written — `Page::save()`/`Page::delete()`
  (`modules/content/src/pages/page.php`) forget the per-locale keys and call
  `Site::clearCache()` before the endpoints dispatch. Landed: the three calls
  removed, the logging listeners kept, the allow-list entry removed in the same
  commit (8 → 7). Red-first proof: the entry removal alone turns `CoreBoundaryTest`
  red naming exactly this violation (2 failures); with the fix, green (13 tests,
  49 assertions). Suite 1 865/5 613 green (assertions 5 617 → 5 613: the removed
  entry's four). The hook machinery was deliberately **not** built — wiring a hook
  for a listener that cannot fire adds Core surface for zero behaviour. If a future
  change connects registration and dispatch (e.g. the API path includes the events
  bootstrap), the hook question returns — and the module-side listener registration
  point must be solved first: `ModuleRegistry` has no per-module bootstrap include
  and `HookNames::CMS_BOOTSTRAP` ('cms.bootstrap') is defined but dispatched
  nowhere (measured 2026-12-06).

- **Groups B+C as one design question.** The router and the renderer share the same
  problem — Core mechanics type-hint the domain model. Two candidate shapes:
  1. **Module-registered resolvers**: modules register content resolvers (pages,
     collections, entries) with a Core registry; the router/renderer ask the registry.
     The registration point exists in shape: `ModuleRegistry` discovers modules, and the
     manifest's `collections` field already declares what a module serves
     (`Collection::directoryFor()`).
     Cost: the registry becomes a Core↔module contract every content-shaped module must
     implement; a misregistration is a runtime 404, not a compile error, so the registry
     needs its own mirrored tests (PILLAR-05 discipline).
  2. **Injected dependencies**: the renderer (and the router's render closure) accept a
     provider object instead of type-hinting `Page`/`Collection`/`Entry`; the composition
     root (bootstrap) wires the module's implementation in.
     Cost: the provider interface is new Core surface that must be documented as part of
     the plugin-API boundary; the injection point is hot-path code, so the wiring change
     needs the full suite plus the E2E instance behind it.
  Either shape keeps the invariants the board holds: **no URL changes**, `api/` stays the
  only executable URL surface (PILLAR-07's decision), no rewrite-rule dependencies.
- **Sequencing**: A → then B+C in one design (they share the resolver/provider question).
  Each group lands with its allow-list entries removed in the same commit — the stale
  test (`testTheAllowListCarriesNoFixedViolation`) fails if a fixed violation stays
  listed, so the list shrinks by construction.

## Out of scope

- The `auth.php` split stays deferred on PILLAR-04 (decision 0031 § 3) — a different
  question (a Core file with domain-ish halves), not wiring.
- PILLAR-07's content-bundle endpoint moves (wave 3) are that row's work — they move
  endpoint logic into `modules/content/`, not Core mechanics. They neighbour the same
  design question but neither block nor depend on this row.

## Definition of Done

- [x] Mechanism decision recorded (decision file or this row's status line, with the costs above answered). — Group A recorded above (removal; its cost line superseded by the measurement); B+C decision still open for the owner.
- [x] Group A landed: `core/events/bootstrap.php` names no domain class; its allow-list entry removed in the same commit; suite green. — 2026-12-06, red-first proof captured.
- [ ] Groups B+C landed per the chosen mechanism: `core/router.php` and `core/template/renderer.php` name no `gestalt\Page`/`Site`/`Collection`/`Entry`; entries removed per group; suite green.
- [ ] `CoreBoundaryTest::KNOWN_VIOLATIONS` empty — the boundary test green with an empty allow-list is the row's exit artefact (an empty list is a valid measured state; the shape test stays assertion-free-proof via the synthetic-data test).
- [ ] PILLAR-04's row closes: its remaining DoD clause (the wiring decoupling) is discharged here.
- [ ] No URL changed — proven by the unmodified Playwright suite; `bin/check-public-paths.sh` exit 0 on the worktree route.
