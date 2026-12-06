# PILLAR-07: Resolve the `api/` ↔ domain overlap

> **Priority:** 🟡 P2 | **Status:** 🟢 Subtasks 1–3 complete — wave 1 (file lifecycle + extension delete, PR #37) and wave 2 (i18n, PR #44) merged; wave 3 (the 5 content-bundle moves behind `modules/content/` services) delivered on `pillars/PILLAR-07`, PR pending; subtask 4 not taken. The row closes when wave 3's PR merges
> **Created:** 2026-12-03 | **Evidence base:** `2e77516`, re-measured 2026-12-05 | **Depends on:** PILLAR-02

`project.md` puts a module's **routes** inside the module (co-location). Today every route is
in the `api/` tree: measured at `2e77516`, **85 tracked files**, grouped by resource —
`plugins` 12, `files` 10, `entries` 8, `pages` 8, `update` 7, `collections` 6, `users` 6,
`trash` 4, `tokens` 4, `locales` 4, `blueprints` 3, `revisions` 3, `activity` 1,
`components` 1. The two shapes collide on one hard rule: **no route may depend on a rewrite
rule**, and the repository enforces that rule in code in a way that assumes the `api/` tree
exists.

Reproduce: `git ls-files api | xargs -n1 dirname | sort | uniq -c | sort -rn`

---

## The measured constraint, in full

Three places assume `api/` is where executable URLs live:

| Place | What it does | Consequence for module routes |
| --- | --- | --- |
| `router.php:137` | `if (strpos($urlPath, '/api/') !== 0) return null;` — the dev harness executes a named `.php` script **only inside the API tree**, deliberately, because "only the dev server" does not make looseness free | A route at `/modules/<name>/routes/x.php` is not executable on the PHP built-in server unless this check is widened — which widens an intentional restriction, so it must be widened against a list, not by dropping the condition |
| `nginx.conf:68,76` | `location ~ \.php$` executes PHP; `location /api/ { index index.php; }` gives the API its directory index | A module route outside `api/` executes as a bare file with no directory index and no per-location settings; adding a location for it is a **routing config change**, which the deployment rule tells us to keep minimal |
| `.htaccess` + `nginx.conf` deny sets | protect `content/`, `site/`, `tests/`, `vendor/`, `node_modules/` | A new top-level directory that contains PHP is a new executable surface; `bin/check-public-paths.sh` and `tests/core/HtaccessSyntaxTest.php` must be updated together, never one without the other |

## The decision to make (in PILLAR-01, implemented here)

**Recommended: keep `api/` as the transport layer, module-owned logic behind it.** A thin
`api/<resource>/*.php` entry that authenticates, validates CSRF and delegates; the domain
lives in the module. Co-location then covers the data model, blueprints, helpers and
templates — the parts that actually cause cross-domain breakage — while the URL surface stays
exactly as it is. The alternative (routes inside `modules/`, reachable by URL) buys purity and
costs: the `router.php` widening above, new server locations, and every panel call reviewed.

`panel/js/api.js` builds every request path and they must end in `.php`, so **no URL changes
in any variant of this task** — that is the invariant to hold.

## Subtasks

- [x] 1. Classify each of the 85 `api/` files: *transport only* (thin, delegates today) vs.
      *carries domain logic* (the file itself queries, writes files, formats). The count of
      the second group is the size of this task — measure it, don't guess it.
      **Landed 2026-12-05:** `.agents/notes/pillar-07-api-classification.md` — measured at
      `79bb9c05`: **81 files** (the board's 85 minus the 4 marketplace files PILLAR-03
      deleted), 9 967 lines → **59 transport / 17 domain-carrying (2 738 lines) / 5
      borderline**. The 17 have destinations named, ordered against the PILLAR-04 slice so
      the two move waves do not collide: bundle-shaped moves ride the content-bundle slice,
      `files/*` + `extensions/delete` are independent core refactors, `locales/*` goes to
      the i18n service.
- [x] 2. For each domain that moves: logic goes into the module, the `api/` entry keeps its
      path, its auth check and its CSRF validation untouched. — planned per file in the
      classification table; the content-bundle-shaped moves wait for the PILLAR-04 slice,
      the file-lifecycle and extension-delete moves can land independently first.
      **Wave 1 landed 2026-12-06** (branch `pillars/PILLAR-07`, merged PR #37): the 7
      file-lifecycle endpoints delegate to `FileService` (`core/files/file-service.php`)
      and extension delete to `ExtensionManager::delete()` — endpoints keep path,
      permission check, CSRF validation, rate limits and wire shape; measured 1 243 →
      492 endpoint lines with the `api/` file count unchanged (81). Two fixes landed as
      separate commits before the moves: a position-0 search match is falsy (searching
      for "studio" never found "studio"), and extension-path containment compared a
      bare prefix (the finding-3 shape) where the files endpoints had already moved to
      `PathValidator::isInsideRoot`.
      **Wave 2 landed 2026-12-06** (branch `refactor/pillar-07-i18n`): the 3 i18n
      endpoints delegate to the new `core/i18n/locale-config.php` (`LocaleConfig`) and
      `Translator::readCatalogsIn()`/`catalogWithFallback()` — `api/locales/index.php`
      508 → 194, `diff.php` 146 → 59, `ui.php` 133 → 113 (787 → 366); `translations.php`
      is transport-only and untouched. No URL changed; the GET branch kept verbatim
      (E36's pins, `PanelUiLocaleSourceTest` green); the `set` action stays
      `page.view`+CSRF while every config action stays `site.settings`+CSRF inside
      `withSiteConfigLock()`. One asymmetry is preserved, not fixed: `diff()`'s target
      branch reads both catalogs, its all-locales branch reads the site catalog only —
      pinned by `LocaleConfigTest`, recorded as a follow-up in the status block below.
      **Wave 3 delivered 2026-12-06** (branch `pillars/PILLAR-07`, PR pending):
      the 5 content-bundle endpoints delegate to five new classes in
      `modules/content/` — `ActivityFeed` (313 lines, the activity read-model),
      `PageBlueprint` (120, rules + serialize + save), `CollectionConfig` (106,
      the C44 merge + the YAML write), `BlueprintFields` (58, field save) and
      `ComponentList` (71, listing + usage scan): endpoints 708 → 430 lines,
      each keeping path, permission check, CSRF validation, rate limit and wire
      shape verbatim; cache invalidation moved with the operations. The wire is
      pinned by a characterization test driving all five through the real
      endpoints in child processes (24 tests), the merge and page rules by unit
      tests (6 + 8); four mutation checks proved the pins non-vacuous.
      **Remaining:** none for subtask 2 — the classification's destination table
      is fully moved (16 files across three waves: 8 + 3 + 5). The boundary
      test's 8 wiring references are PILLAR-08's row, not this one.
- [x] 3. Panel regression check per touched resource: the resource's screen in `/panel/` with
      **zero console errors**, plus one `curl` smoke of each endpoint. — **Wave 1
      discharged 2026-12-06**: the full Playwright suite green unmodified (135 passed,
      2 skipped) against an instance built from the branch — Files, File-picker and
      Extensions screens included, with the suite's console-error assertions; all 8
      touched endpoints smoke to their auth gate (401, JSON) on the worktree's Apache
      route. Each later wave owes its own check for its resources.
      **Wave 2 discharged 2026-12-06**: the full Playwright suite green unmodified
      (135 passed, 2 skipped) against an instance built from the branch — the panel
      boot calls the locales endpoints on every page load, so the Languages tab, the
      locale switcher and the translations screens ran with the suite's console-error
      assertions; all 3 touched endpoints smoke to their auth gate (401, JSON) on the
      worktree's Apache route; PHPUnit **1 821 / 5 437** green; the wire
      characterization test (`tests/api/LocalesEndpointActionsTest.php`) pins all ten
      action shapes through the real endpoint in child processes.
      **Wave 3 discharged 2026-12-06**: the full Playwright suite green unmodified
      (135 passed, 2 skipped) against an instance built from the branch; all 5
      touched endpoints smoke to their auth gate (401, JSON) on the worktree's
      Apache route; `bin/check-public-paths.sh` exit 0 on the worktree route
      (18/18 refused); PHPUnit **1 865 / 5 617 / 4 skipped** green; four mutation
      checks (activity sort order, page-blueprint title rule, softDeletes
      carry-over, component usage scan) each turned their pin red.
- [ ] 4. If a module is meant to expose its own URL surface at all, that is a separate,
      explicit sub-decision with the three config places above changed in one commit and
      `tests/core/HtaccessSyntaxTest.php` extended in the same branch. — **not taken**
      (2026-12-05): the recommended shape stands, `api/` stays the only executable URL
      surface; the three config places are untouched.

## Definition of Done

- [x] Measured before/after counts committed: `api/` files (must not change), lines of domain
      logic found in `api/` (must fall), module files (must rise by the same amount).
      — 81 → 81 in every wave; the moved endpoints fell 1 243 → 492 (wave 1),
      787 → 366 (wave 2), 708 → 430 (wave 3); the module layer gained the
      receiving classes (wave 3: +668 lines in five classes — the rise exceeds
      the fall because the services carry docblocks and the endpoints' inline
      rules became named methods; nothing was deleted).
- [x] `php vendor/bin/phpunit` and the panel E2E job green; **no URL changed** — proven by the
      E2E suite passing unmodified. — suite 1 865 / 5 617 / 4 skipped; Playwright
      135 passed / 2 skipped unmodified on every wave's branch.
- [x] `bin/check-public-paths.sh <base-url>` exits 0 on the worktree route. — 18/18
      refused at the worktree's Apache route, wave 3.
- [x] PILLAR-05's boundary test passes: no `api/` file reaches into a module's internals; the
      dependency points one way. — green in-suite on every wave; the `api/` →
      module direction is the declared delegation.

> **Status 2026-12-06 (wave 1):** the measured counts are committed — in the
> classification note's "Wave 1" section (`api/` files 81 → 81; moved endpoints
> 1 243 → 492; whole tree 10 002 → 9 251; receiving Core named with line counts).
> PHPUnit **1 765 / 5 187** green, the Playwright suite green **unmodified** (135
> passed / 2 skipped), `bin/check-public-paths.sh` exit 0 on the worktree route,
> PILLAR-05's boundary test green in-suite. The checkboxes stay open until the
> remaining waves land: "lines of domain logic found in `api/`" has fallen from
> 2 738 to ~1 495 but is not at its floor, and the DoD's module-rise clause applies
> to the content-bundle wave, whose destination is `modules/content/`.

> **Status 2026-12-06 (wave 2):** the measured counts are committed — in the
> classification note's "Wave 2" section (`api/` files 81 → 81; moved endpoints
> 787 → 366; whole tree 9 251 → 8 830; receiving Core named with line counts:
> `locale-config.php` new 399, `translator.php` +34). PHPUnit **1 821 / 5 437**
> green (the wave adds 43 tests: 27 service + 6 translator + 10 wire), the
> Playwright suite green **unmodified** (135 passed / 2 skipped),
> `bin/check-public-paths.sh` exit 0 on the worktree route. Three mutation checks
> proved the new tests non-vacuous — the reorder fallback-sync and the catalog
> collision guard each turned their test red when removed, and a swapped
> `update-all` parameter pair turned the wire test red when introduced; all three
> restored and re-run green.
> **Follow-up recorded:** `LocaleConfig::diff()`'s all-locales branch reads the
> site catalog only, while the target branch reads both — preserved from the
> endpoint verbatim and pinned by test; unifying it is a behaviour change that
> wants its own decision, not a move. The DoD checkboxes stay open: the
> domain-logic floor is not reached until the content-bundle wave lands, and the
> module-rise clause applies to that wave's destination (`modules/content/`).

> **Status 2026-12-06 (wave 3):** the classification's destination table is fully
> moved — 16 domain-carrying files across three waves (wave 1: 8, wave 2: 3,
> wave 3: 5). Measured counts: `api/` files 81 → 81 (the URL invariant held in
> every wave); the five content-bundle endpoints 708 → 430 lines; the receiving
> module gained 668 lines in five classes under `modules/content/src/`; the
> `api/` tree fell 8 830 → 8 552 lines (9 967 at classification). PHPUnit
> **1 865 / 5 617 / 4 skipped** green (the wave adds 38 tests: 24 wire + 6 merge
> + 8 rules), the Playwright suite green **unmodified** (135 passed / 2 skipped),
> `bin/check-public-paths.sh` exit 0 on the worktree route (18/18 refused),
> PILLAR-05's boundary test green in-suite. Four mutation checks proved the new
> pins non-vacuous — a flipped activity sort order, a dropped title requirement,
> a dropped softDeletes carry-over and a blinded component-usage scan each turned
> their test red; all four restored and re-run green.
> **Recorded, not chased:** subtask 1's headline said 17 domain-carrying files;
> the destination tables list 16, whose lines sum to exactly the headline's
> 2 738 — the per-file tables are the plan and they are fully moved (the
> discrepancy note lives in the classification note). One behaviour observation
> rode along, preserved not fixed: the activity feed's `date()` calls assume
> integer timestamps — a revision or trash record with a string date 500s the
> endpoint; the same input 500ed before the move, so the move changes nothing,
> and hardening it is a decision, not a refactor.
> **Row status:** subtasks 1–3 complete, subtask 4 not taken (the recorded
> decision stands); the row closes when wave 3's PR merges. The boundary test's
> 8 wiring references are PILLAR-08's row.
