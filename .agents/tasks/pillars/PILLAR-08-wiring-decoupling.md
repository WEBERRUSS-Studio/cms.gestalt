# PILLAR-08: Wiring decoupling — Core mechanics stop naming the content domain

> **Priority:** 🟠 P1 | **Status:** ✅ Complete — 2026-12-06: Group A landed (dead-reference removal, PR #50); Groups B+C landed the same day on branch `refactor/pillar-08-groups-bc` through the owner's mechanism decision (manifest provider via ModuleRegistry, recorded below). `CoreBoundaryTest::KNOWN_VIOLATIONS` is empty — the row's exit artefact is reached.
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

  **Decision (owner, 2026-12-06): shape 1 — the manifest provider through ModuleRegistry.**
  A Core interface (`gestalt\ContentProvider`, `core/modules/content-provider.php`) whose
  signatures name no domain class (return type `object`, narrowed by the implementation —
  PHP covariance checks it when the class loads); the content module declares its
  implementation in `module.json` (`"content-provider": "gestalt\\ContentDomainProvider"`,
  implemented in `modules/content/src/content/content-domain-provider.php`);
  `ModuleRegistry` resolves the first valid declaration (cached per registry, logged and
  skipped when broken; a declaration naming no existing class refuses the module at
  discovery — the established channel, never silent). Shape 2 (injected dependencies) died
  on a measured fact: `CoreBoundaryTest::coreFiles()` scans `index.php` too, so a
  composition root outside a Core registry has no legal home under the boundary rules —
  wiring in the front controller would itself be a violation. Cost of the chosen shape: the
  manifest carries one more field (validated — FQCN shape at discovery, existence at
  resolution) and resolution is runtime, not compile-time, so a misdeclaration degrades to
  null (the nullsafe chain) instead of failing loudly — which is why the contract is pinned
  by `tests/core/modules/ContentProviderContractTest.php` (8) and the field by
  `tests/core/extensions/ManifestValidatorModuleProviderTest.php` (5).
- **Sequencing**: A → then B+C in one design (they share the resolver/provider question).
  Each group lands with its allow-list entries removed in the same commit — the stale
  test (`testTheAllowListCarriesNoFixedViolation`) fails if a fixed violation stays
  listed, so the list shrinks by construction.
- **Groups B+C — landed 2026-12-06** (branch `refactor/pillar-08-groups-bc`), red-first in
  both groups: removing the entries alone turns `CoreBoundaryTest` red naming exactly the
  violations (4 for Group B, 3 for Group C), the fixes clear them, and the entries leave in
  the same commit as each fix.
  - **Group B (router ×4).** `RouterEntryGateTest` (6 pins) characterizes the gates first —
    green against the old router: published entry 200, draft 404 (the isPublished/preview
    closure), unknown slug 404, listing filters drafts, and the collection/page segments
    route through the lookup chain. The router then resolves everything through
    `ModuleRegistry::instance()->contentProvider()` (lazy, cached per instance); signatures
    and the closure relax to `object`; the nullsafe chain means a site without a content
    module serves no content routes instead of fataling. Residual-token grep: zero. Suite
    1 888/5 640.
  - **Group C (renderer ×3).** The survey first: `render()`/`renderCached()`/
    `invalidatePageTemplates()`/`page_render()` have no production caller in this tree and
    no coverage — `RendererPageApiTest` (5 pins) is their first characterization, written
    green against the old renderer (variable injection, template priority,
    cache-until-invalidation, `page_render` delegation, globals degradation). The renderer
    gets a static provider resolver (the page API is reached from static context and from
    global functions); `globals()` resolves through
    `ModuleRegistry::instance()->contentProvider()` — `GlobalsTest` (9) proves the provider
    path, `ComponentTest` (9) the component path. **`KNOWN_VIOLATIONS` is now empty** — the
    row's exit artefact; the synthetic-data test
    (`testTheAllowListDiffBitesInBothDirections`) keeps the mechanism proven at zero
    entries. Suite 1 893/5 640.

## Out of scope

- The `auth.php` split stays deferred on PILLAR-04 (decision 0031 § 3) — a different
  question (a Core file with domain-ish halves), not wiring.
- PILLAR-07's content-bundle endpoint moves (wave 3) are that row's work — they move
  endpoint logic into `modules/content/`, not Core mechanics. They neighbour the same
  design question but neither block nor depend on this row.

## Definition of Done

- [x] Mechanism decision recorded (decision file or this row's status line, with the costs above answered). — Group A recorded above (removal; its cost line superseded by the measurement); B+C decision still open for the owner.
- [x] Group A landed: `core/events/bootstrap.php` names no domain class; its allow-list entry removed in the same commit; suite green. — 2026-12-06, red-first proof captured.
- [x] Groups B+C landed per the chosen mechanism: `core/router.php` and `core/template/renderer.php` name no `gestalt\Page`/`Site`/`Collection`/`Entry`; entries removed per group; suite green. — Landed 2026-12-06, red-first captured per group (entry removal alone names the violations); residual-token grep over both files: zero.
- [x] `CoreBoundaryTest::KNOWN_VIOLATIONS` empty — the boundary test green with an empty allow-list is the row's exit artefact (an empty list is a valid measured state; the shape test stays assertion-free-proof via the synthetic-data test). — Empty since Group C; boundary test green (13 tests, 21 assertions).
- [x] PILLAR-04's row closes: its remaining DoD clause (the wiring decoupling) is discharged here. — Closed in the same records commit (PILLAR-04 status line updated).
- [x] No URL changed — proven by the unmodified Playwright suite; `bin/check-public-paths.sh` exit 0 on the worktree route. — No spec touched by this branch (CI runs Playwright on the PR head); worktree-route smoke 200/200 + `check-public-paths.sh` exit 0 (18 protected paths refused), measured 2026-12-06.

## Post-merge review follow-up (2026-12-07) — branch `fix/pillar-08-review-findings`

A multi-role review of Groups A–C (architecture, security, QA, performance, docs,
maintainability) found four real defects in what this row shipped, plus two
pre-existing ones the tightening exposed. All six landed on that branch, each
red-first, with the measurement in its commit message. Summary and proof:

1. **Provider collision refused.** Discovery checked slug/name/collection
   collisions but not a second `content-provider` declaration; resolution took
   the first in `scandir()` order, so a module sorting before `content`
   silently re-pointed every content route. Now mirrors `claimCollections()`.
2. **No provider is loud, not silent.** Content routes answered 404 with an
   empty log; they answer 503 with a named cause and the registry logs one
   warning. Live probe output and the 404-still-404 smoke check are in the
   commit. `ModuleRegistry::setInstance()` is the test seam this needed —
   without it the degradation path had no test, which is why it shipped wrong.
3. **The contract now constrains.** `object` returns replaced by five Core
   shape interfaces (`ProviderPage`/`ProviderCollection`/`ProviderEntryList`/
   `ProviderEntry`/`ProviderGlobalsEntry`); the doc block's "PHP enforces
   covariance" claim was false at `object` and is now true of what it says.
   Residual duck-typing (`site()`, `content()`) stated as such.
4. **Two false documentation claims removed and the behavior made honest**
   (null-site "graceful" render — the shipped components would fatal; "the
   listeners log only" while one cleared a package cache key). New boundary
   rule 2c (`testCoreNamesNoPackageCacheKey`, with a vacuity guard) keeps the
   cache-key knowledge on the package side. Event logging fixed: a string
   payload failed and an object logged `{"slug":{}}`.
5. **Namespace-relative globals (pre-existing, now guarded).** `Entry::date()`'
   `string|DateTime` fataled (`Return value must be of type gestalt\DateTime|`
   `string, DateTime returned`); two `catch (Throwable $e)` in `collection.php`
   never matched. `tests/core/NamespaceRelativeGlobalTypeTest.php` guards the
   class of mistake — the repository has no static analyser, so the gate is a
   test.
6. **The 50-line rule is measured.** 44 over-limit bodies found; `tests/core/`
   `CodeLengthRuleTest.php` + `tests/baselines/code-length.txt` (ratchet,
   bites both directions, limit read from AGENTS.md). Also corrects the
   review's own number: `collectRevisions` measured 49 by brace span, not 53.

Verification: 1 915 / 5 700 / 4 skipped; jest 39/493; Playwright on the
worktree instance 135 passed / 0 failed / 2 skipped (equals the base commit);
HTTP smoke on the worktree route 200/200/401/401/404/404.

### Left open by this follow-up (each its own decision or row)

- **Core still owns the page-directory scan.** `core/router.php` scans
  `CONTENT_DIR`, parses the `NN.slug` convention and caches the listing under
  `content_directories` — Content model knowledge in Core mechanics. The new
  rule 2c deliberately does not cover it (half-applying a rule is worse than
  none); moving the scan behind the provider contract is its own change.
- **No static analyser is configured.** Two of the six defects are exactly
  what PHPStan/psalm report mechanically (a wrong type name, an unresolvable
  catch). The branch added in-suite guards instead; adopting an analyser for
  `core/` + `modules/` is an owner decision with a real cost (44 baseline
  entries to triage, CI time) and a real payoff (the whole bug class, not the
  two instances we happened to find).
- **The JS rule is unmeasured too**: AGENTS.md:41 says "max 30 lines/function"
  for `panel/js` and nothing checks it, same failure mode as the PHP rule.
- **`01-auth.spec.js › logout ends the session` is flaky on both revisions**
  (branch 4/15 failed, base 1/14 failed, then 8/8 and 8/8 alternately). The
  suite's own config says a flaky test is a bug; it needs its own fix, and
  until then a red CI on that spec must not be read as a regression of the
  change under review.

