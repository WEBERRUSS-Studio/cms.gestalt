# QUALITY-02: Decompose `panel/js/app.js` into ES modules, route by route

> **Priority:** 🟠 P1 | **Status:** ✅ Done — route wave **merged** (PR #40, main `94e9ddc6`, 2026-12-06: 22/22 registrations in 10 route modules, app.js 11 148 lines, Jest 39 suites / 493 green). The DoD line target (<10 000) was consciously deferred at merge — 11 148 accepted as the wave endpoint, the megazone waves are the recorded path (see the DoD note — **closed 2026-12-09 by QUALITY-05 wave 3**: app.js 9 790); churn measurement, line target and extraction pattern live in main's history
> **Created:** 2026-12-06 | **Evidence base:** measured 2026-12-05 — `panel/js/app.js` = 12 338 lines
> **Source:** `.agents/audits/2026-12-05-architecture-assessment.md` § 5, R1

The house rule is max 30 lines per function (`.agents/rules/javascript.md`) and the pillar design
justifies itself with "small context windows for agents". Both apply to the panel's one file:
`app.js` is 12 338 lines while `panel/js/components/` holds 3 files. This is the most
inconsistent spot between stated concept and built reality — and the only place where a night
gets long for the maintainer and where every agent UI task starts by loading 12k lines.

Two-way door. The interest accrues weekly; this task exists to stop the accrual, not to finish a
rewrite.

## Subtasks

- [x] 1. **Start with the most-touched route, not the worst-written one** — the first cut proves
      the extraction pattern cheaply (see `git log --format= -- panel/js/app.js | wc -l` style
      churn measurement before choosing). — **Measured 2026-12-06** (method: every commit that
      touched `app.js`, its diff hunks mapped onto the current registration-boundary areas):
      **129 commits, 1 720 hunks**. The heat sits in the two shared megazones (`/globals`
      region 1865–6328: 818 hunks; the 6817–11795 region: 328 — shared subsystem code, not
      routes), then `helpers-head` 173, `/site` 127, and **`/files` 117 — the most-touched
      actual route** (375-line region, 850–1224), ahead of `/trash` 30 and `/collections/:name`
      30. First cut: **`/files`**.
- [x] 2. **One route per commit**, each commit leaving `npm test` (Jest) green. The existing
      Jest specs under `tests/*.test.js` are the net; a route whose behaviour has no spec gets
      a characterization test **before** its first move. — **In progress, 1 of 23 landed**:
      `/files` moved as `panel/js/routes/files.js` (12 338 → 12 126 lines) with
      `tests/panelFilesRoute.test.js` (15 tests) written against the `register(router, ctx)`
      seam and run red before the move; Jest 30 suites / 408 tests green, E2E 40-files +
      45-file-picker 16/16 in a real browser (the dynamic import, its MIME and the CSP are
      only observable there). Two existing specs followed the code: the per-view badge scan
      and the uploads-chrome needles read the module source next to app.js. Environment fact
      the spec work measured: `tests/setup.js` mocks `document.getElementById` → null
      suite-wide, so a wiring test takes the genuine method back off `Document.prototype`
      (the `useRealDom` pattern `panelDataI18nAfterRender.test.js` documents).
      — **2 of 23 landed (on branch, 2026-12-06)**: `/site` moved as
      `panel/js/routes/site.js` (96 lines — registration block 1150–1213 verbatim) with
      `tests/panelSiteRoute.test.js` (6 tests) written against the `register(router, ctx)`
      seam and run red before the move. The three tab renderers **stay in app.js** — the
      action handlers (`switchSettingsTab`, `quickAddLocale`, `removeLocale`,
      `addCustomLocale`) call them too — and arrive in the module injected; `lucide`
      stays a bare global reference, exactly as in app.js. `siteRouteCtx()` injects the
      closure where the registration used to live; `initRoutes()` awaits the import like
      /files. app.js 12 126 → 12 085; Jest 31 suites / 414 tests green (the E40
      catalog-needle spec followed the code: the moved card headers are read from the
      module source, scan widened, strength unchanged).
      — **3 of 23 landed (on branch, 2026-12-06)**: `/trash` moved as
      `panel/js/routes/trash.js` (110 lines — region 1019–1098 verbatim) with
      `tests/panelTrashRoute.test.js` (5 tests) run red before the move. The `window.*`
      trash actions (`restoreTrashItem`, `deleteTrashItem`, `emptyTrashAll`) **stay in
      app.js** — data-action handlers, not the route — so the module holds the
      registration alone. One spec-fixture correction mid-flight: the title fallback
      chain `title → slug → "untitled"` needs all three rungs pinned, the first fixture
      only reached the second. The E39 per-view-strings spec followed the code: its
      data-i18n scan covers app.js + both route modules (`heading.trash_empty_desc`
      moved with the route). Drive-by: the /site pointer comment said "siteRouteCtx()
      below" although the factory sits above — corrected. app.js 12 085 → 12 026;
      Jest 32 suites / 419 green.
      — **Collections group landed (on branch, 2026-12-06)**: six registrations moved
      verbatim (old region 6001–6510) as one module `panel/js/routes/collections.js`
      (566 lines) — one module per group, per subtask 1. Seam: the renderers and
      app.js functions the handlers call (renderCollectionCard, renderBlueprintEditor,
      renderCollectionTranslationOverview, generateSlug, updateBulkActionBar, …)
      **stay in app.js** — shared with window actions — and arrive injected via
      `collectionsRouteCtx()` (19 members); `api`, `TranslationUX` and `saveEntry` are
      window globals and stay bare; `_slugManuallyEdited` (old app.js:3712) **moved
      into `register()`** — only the two entry handlers use it (measured by grep),
      while `_previouslyAutoGeneratedSlug` stays (`generateSlug` owns it).
      `tests/panelCollectionsRoutes.test.js` (18 tests) ran red before the move; one
      fixture correction: the store holds locale codes as strings, the spec first
      faked an object and the handler's `escapeHtml(currentLocale)` exposed it as
      `[object Object]`. Three source-scan specs followed the code — scans widened,
      counts and needles unchanged: PANELUI-01 (entry-row anchors), PANELUI-06
      (exactly four enhance sites), PANELUI-02a (two collection-grid sites).
      app.js 12 026 → 11 552; Jest 33 suites / 437 green.
      — **Census correction (measured 2026-12-06)**: the 23-route count included one
      comment mention of `router.register` (the extensions pointer comment). Actual
      registration sites: **22** — 9 extracted (files, site, trash, collections ×6),
      **13 remain**: dashboard, blueprints, users, api-tokens, pages/create,
      pages/translations, pages/:slug, globals, extensions, updates, `/`,
      change-password, /pages. The measured list is authoritative; the remaining
      work follows the same per-route discipline (pages group next, then globals,
      then the misc routes).
      — **5th landing: `/globals` (on branch, 2026-12-06)**: moved as
      `panel/js/routes/globals.js` (97 lines — region 1564–1624 verbatim) with
      `tests/panelGlobalsRoute.test.js` (8 tests) run red before the move. Seam:
      `loadGlobalsCard` stays in app.js (shared with the `toggleGlobalsCard` /
      `saveGlobalsCard` window actions) and `loadGlobalComponents` (single caller,
      but its dependency tree would drag more app.js code along) — both arrive
      injected via `globalsRouteCtx()`; `lucide` stays a bare global exactly as in
      app.js. No source-scan spec needed following: the two specs that mention
      globals do so in header comments only (measured by grep). app.js 11 552 →
      11 513; Jest 34 suites / 445 green. **10 routes in 5 modules landed, 12
      registration sites remain** (pages group ×4, globals done, then extensions,
      updates, `/`, change-password, dashboard, blueprints, users, api-tokens).
      — **6th landing: pages group (on branch, 2026-12-06)**: four registrations moved
      to `panel/js/routes/pages.js` (193 lines) — region A (old 770–848: /pages/create,
      /pages/translations, /pages/:slug) verbatim with the load-bearing
      static-before-dynamic order (first-registration-wins), region B (the /pages list
      from the initRoutes() tail) re-indented by one tab (whitespace only, code
      verbatim). One module owns the whole group; its /pages registration keeps its
      position after /pages/:slug. Seam: `renderPageEditor` stays in app.js (deep
      shared dependency tree), `renderPageTranslationOverview` stays (callers outside
      the pages routes, measured), `api` stays a bare window global; `pagesRouteCtx()`
      injects 12 members. `tests/panelPagesRoutes.test.js` (15 tests) ran red before
      the move: both denial styles (innerHTML vs safeText), the default-locale fetch
      incl. its swallowed failure, the not-found branch, the list rows with the
      template-drift marker and the permission-gated delete. Two source-scan specs
      followed (scans widened, strength unchanged): E40's `heading.all_pages` needle
      and PANELUI-01's pages-table anchor + parity count + negative needle. app.js
      11 513 → 11 399; Jest 35 suites / 460 green. **14 routes in 6 modules landed,
      8 registration sites remain** (dashboard, blueprints, users, api-tokens,
      extensions, updates, `/`, /change-password).
      — **7th landing (final batch, on branch, 2026-12-06)**: the last eight registrations
      moved in four modules — `dashboard.js` (/dashboard + the "/" redirect; renderDashboard
      and DASHBOARD_ACTIVITY_LIMIT stay, the refresh path calls them too), `admin.js`
      (/blueprints + /users + /api-tokens contiguous region + the /change-password mapping;
      renderCollectionCard stays, the collections grid uses it), `extensions.js`
      (/extensions; bindExtensionCardToggles and extensionDescriptionParts stay and arrive
      injected), `updates.js` (/updates + its single-caller loadUpdateChannelInfo, keeping
      the load-before-check adjacency the panelUpdateChannel invariant pins). One commit for
      the batch: the four regions are disjoint, but app.js is one file — per-module commits
      would need intermediate app.js states, and the wave's groups already landed as single
      commits (collections = 6 routes). Four characterization specs (33 tests) ran red
      before the move; five source-scan specs followed (scans widened, needles and strength
      unchanged): E40 (filterChip + chip keys + manifest name), E39/PANELUI-01 (users table,
      grid count), C35 (card markup). **Wave complete: 22/22 registration sites in 10
      modules; app.js 11 148 lines (from 12 338); Jest 39 suites / 493 green.**
- [ ] 3. **No behaviour change in a move commit.** Refactors found while moving are separate
      commits, so the diff of each commit stays reviewable and revertible. — **Honoured by the
      first move commit**: the `/files` diff is the handler verbatim plus one adapted state
      seam (the lightbox image list is computed into a local, handed to app.js through
      `setLightboxImages()`, and read back from the local — the same value the closure held).
      Style cleanups the move surfaced (forEach → for...of in the moved module; the
      pre-existing bare-global and forEach findings across app.js — this repo has no lint
      gate, and the bare globals are the multi-script architecture this task dismantles
      module by module) are recorded as a **separate follow-up commit** after the route wave,
      per this rule.
- [x] 4. **Keep the load path honest:** whatever module system the panel ends up with must not
      add a build step (vanilla-first rule) — ES modules served directly, or a documented
      exception decided by the maintainer. — **Decided 2026-12-06, within the sanctioned
      option**: ES modules served directly, no build step, no maintainer exception needed.
      Pattern: `panel/js/routes/<name>.js` exports `register(router, ctx)`; the route's
      dependency closure arrives by dependency injection (the house test culture — the Jest
      specs already do "dependency injection without bundling"). `app.js` stays the classic
      entry (`index.php`'s script loop is unchanged) and loads a route module with
      `await import("./routes/<name>.js")` **inside `initRoutes()`**, which `init()` awaits
      before its `router.handleRoute()` — so every extracted route is registered before the
      first resolution and before any user interaction, the same contract the load-time
      registrations have today. CSP allows it: `Headers::buildCspPolicy()` sets
      `script-src 'self' 'nonce-…'`, and a same-origin module fetch matches `'self'`.
      Load-order trap that shapes the pattern: `components/*.js` call
      `window.registerAction(...)` **at load time**, so `app.js` must stay a classic script
      that runs before them — which is why the entry does not become a module.

## Definition of Done

- [ ] `app.js` is below the size at which an agent can hold a route's whole context — a concrete
      line target is set in the first commit of the branch, not left implicit. — **Set in this
      commit: all 23 `router.register` calls out of `app.js`, and `app.js` below 10 000 lines
      at branch end** (from 12 338: the route regions measure ~2 000 lines, the tail
      scaffolding ~300, so the arithmetic lands just under 10 000). The remaining megazone
      subsystems (entry editor, block editor, file picker, lightbox, translation UI — ~9 400
      lines, each with an existing Jest net or an e2e spec) are recorded follow-up waves: the
      task is a two-way door that stops the accrual, not a rewrite (its own words).
      — **Measured at wave end (2026-12-06)**: the registration half is met (22/22 sites
      in 10 modules; the only `router.register` string left in app.js is a comment
      pointer). The line target is **not** met by the route wave alone: app.js measures
      11 148 (from 12 338). The arithmetic set with the target (~2 000 route lines + ~300
      tail) did not account for what each extraction adds back (pointer comment + ctx
      factory + import, ~25 lines per module) nor for the tail regions' actual size. The
      DoD's own escape hatch applies: the megazone subsystems (~9 400 lines) are the
      recorded follow-up waves — reaching <10 000 is their work, not this wave's.
      **Maintainer decision at PR review**: accept 11 148 as the wave endpoint
      (recommended — the wave's purpose, route-context isolation with one module per group
      and specs green at every step, is fully met), or expand this task's scope into
      megazone wave 1 (cost: a second multi-day wave inside the same PR).
      **Decision applied at merge (2026-12-06)**: the recommendation stands — PR #40
      merged 11 148 as the route-wave endpoint (main `94e9ddc6`) under the standing
      merge authorization; megazone wave 1 is the recorded follow-up path to <10 000.
      — **Update (2026-12-09): the target is closed — by QUALITY-05, not by this
      row.** The megazone waves are the recorded path; **wave 3 (the block editor
      cut, PR #127) is the wave that closed the target**: app.js measures 9 790,
      below the 10 000 line this row's DoD set. The escape hatch worked as designed:
      the route wave stopped the accrual at 11 148, and the megazone subsystems'
      waves (QUALITY-05) carried the rest — see that row's DoD record.
- [x] Every extracted route has its Jest spec green before and after the move.
- [x] No build step introduced (or the exception recorded as a decision file).

## Notes

- Coordinate with PILLAR-04/07 only if a route extraction touches `api/` paths — pure panel-side
  moves do not.
- The assessment explicitly rejected a framework panel (faster UI velocity) — this task cuts
  within vanilla JS, it does not reopen that decision.
