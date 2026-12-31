# cms.gestalt Roadmap

This page is the short version of where the architecture is going. The settled
choices are [`.agents/decisions/`](.agents/decisions/); what shipped is
`changelog.md`. When this page and those disagree, they win.

Current as of main `6c6d45b`, 2026-12-16 — the 2026-12-16 truth pass (issue
#486) retired the current ratchet counts from prose: the baseline files are each
count's carrier, and two quoted pairs found at this pass had never measured true
of their own revision. The "open" labels below were last re-measured 2026-12-14
against `81f0bd09` (issue #372). Version `0.1.0` is the first
public release and is not published yet (decision
[0023](.agents/decisions/0023-first-public-release-is-0-1-0.md)).

## Done — the three pillars exist and are enforced

The "traditional API/Core split → three pillars" migration described by earlier
versions of this page is **complete in its structural part**:

- **Modules** — `modules/content` (entries, pages, blueprints, collections,
  revisions, search — moved out of `core/entries`, `core/collections`, …).
  Discovery is manifest-driven
  (`modules/<slug>/module.json`) through `core/modules/module-registry.php`;
  no registration code. Program rows: PILLAR-04 (content domain out of Core),
  PILLAR-07 waves 1–3 (16 endpoints moved behind module services), PILLAR-08
  groups A–C (collection declaration in the manifest, no content classes in
  `core/classes.php`, `ContentProvider` seam + event bootstrap instead of a
  runtime glob).
- **Extensions** — eight packages ship: `default-design`, `demo-design`,
  `hello-world`, `img-alt`, `mcp`, `password`, `protected-media`, `webhooks`;
  runtime in `core/extensions/` (manifest validation, install pipeline, manager).
  One install door — the command line
  (`cli/gestalt ext:install`, `ext:list`, `ext:activate`, `ext:deactivate`,
  `ext:preview`, `ext:remove`) — the terminal-management campaign, closed
  2026-12-13; the panel carries settings, not the lifecycle (Decision 0059).
  A ZIP-upload door was planned and deliberately not shipped.
  The marketplace and its machinery are deleted, not disabled
  (decision [0031](.agents/decisions/0031-name-the-layers-core-modules-extensions.md)
  § 5, changing [0006](.agents/decisions/0006-no-plugin-marketplace.md)).
- **Core separation is a test, not a promise** — `tests/core/CoreBoundaryTest.php`
  fails when Core names a package at the token level: no class defined under
  `modules/`/`extensions/`, no package by path, no package cache key in a string
  (its rules 1 and 2); modules never name each other, and an extension reaches
  into no module's internals.
- **Core hardening** — the update channel verifies a sodium **Ed25519 signature over
  the artifact's hex SHA-256** against keys the installation pins (`CMS_UPDATE_TRUSTED_KEYS`,
  GitHub Releases metadata, decision
  [0098](.agents/decisions/0098-self-updater-uses-github-releases.md)); an
  unpackaged build reports that it can update nothing; release material is
  checked by `tests/core/ReleaseArtifactTest.php`.
- **The godfile campaign paid the file-length baseline down** — closed
  2026-12-12. The baseline carried 19 files over the 600-line ceiling
  (39 127 lines, 27 727 over) when the campaign opened; it ends at
  **1 file — `panel/js/app.js` at 8 989**. Eighteen files split into
  thematic modules, every resulting file ≤600 and unlisted: the content
  module's nine godfiles, `api.js` (768 → 368 behind 14 endpoint slices),
  `entryEditor.js` (968 → 66 façade + five modules), `store.js` (paid before
  the campaign), `app.js`'s four extraction PRs (dialogs, settings, extension
  cards, panel chrome → `components/`), `style.css` (4 174 → thirteen
  thematic files) and `admin.css` (10 536 → twenty-four thematic files behind
  one ordered list, `panel/css-links.php`), plus the password extension's
  `gate.php` (948 → three domain classes behind the unchanged facade, package
  0.3.0). Every split moved bodies verbatim; the CSS splits are
  byte-identity-proved per wave; the ratchets only shrank (the nine
  panel-global rows added mid-campaign were pre-declared in their issues).
  **app.js was next** — the maintainer's endgame decision (revised
  2026-12-12) drove it under 600 in the follow-up campaign **GODFILE-22**
  (issue [#130](https://github.com/WEBERRUSS-Studio/cms.gestalt/issues/130),
  plan: issue #111's remaining-mass map): clean seams first (the
  PR-B/C/D pattern), then the two named tangles (`fileDisplaySrc`,
  `handleSaveShortcut`) with their seam designs, then the big masses, and
  finally the panel-bootstrap skeleton — the architecture act. **It landed:**
  five stages (issues #186–#194) took `app.js` from 8 989 to **414** lines,
  inside the ceiling for the first time, and the debt list ended empty at the
  landing. It has moved since — measured 2026-12-14, `app.js` reading 448 lines (back under
   the ceiling, unlisted), the baseline carries
  two entries again (`modules/content/src/pages/page.php` 640,
   `panel/js/components/entryActions.js` 642, each with a dated
  reason); the ratchet works in both directions and the list is never "done"
  as a state, only as a measurement.
- **Full panel keyboard operability — shipped 2026-12-12** (QUALITY-52,
  issue [#68](https://github.com/WEBERRUSS-Studio/cms.gestalt/issues/68),
  PRs #69/#71–#75). QUALITY-46 proved the core jobs on the screens it swept;
  QUALITY-52 extended the sweep to **21 screens** (zero unnamed-control
  findings), proved **22 keyboard completion jobs** — every editor and
  operation, read back after completing — fixed two dialog contracts, and
  re-swept to **0** name/contrast/focus findings. The claims live in
  [`docs/user-guide.md`](docs/user-guide.md) § "Keyboard operability", made
  only with that evidence behind it. The one below-minimum target class — the
  blueprint field-move buttons at 22×14 (WCAG 2.5.8 asks 24 px) — is owned by
  the designer's token pass and batched there; no agent change is authorized.

## In flight

- **The PILLAR-08 review findings** — the six defects a multi-role review of
  PILLAR-08 found: provider collision, silent no-provider degradation, a contract
  that returned `object` and constrained nothing, two doc blocks claiming behavior
  the code does not have, two namespace-relative global-class references, and the
  50-line rule turned into a measured ratchet. The ratchet ships
  (`tests/core/CodeLengthRuleTest.php`); the other five are not re-verified in this
  pass. The row used to carry its fix as "PR #52" — a number of the forge retired
  2026-12-11, resolving nowhere on this host — so it is named by its subject now,
  not by a dead address.
- **PILLAR-07 wave 4** — the panel-facing endpoints into module services, the same
  move one endpoint at a time. Not re-counted in this pass; what the split still
  owes is what `tests/baselines/api-emission-idioms.txt` freezes and lets shrink.
- **Quality passes** (`quality-01` and successors) — coverage and rule gates rather
  than features. The godfile campaign closed 2026-12-12 (its record above); the
  length ratchets stay separate campaigns; their row counts live in the ledger
  files (`code-length.txt`, `js-code-length.txt`), not in prose (issue #486).
- **MCP editorial interface** — decided 2026-12-11 and closed 2026-12-12: an
  editor-facing MCP companion scoped to draft writes and read-only analysis
  (find, edit, revise, check the corpus), authenticated by a token per user
  bound to the panel role; the token's effective permission is the role
  intersection, expiry mandatory. Publishing stays a human act in the panel;
  templates, structure/blueprints and site configuration are out of scope.
  The decision is recorded — Decision
  [0056](.agents/decisions/0056-mcp-is-an-editorial-interface.md), the tool
  catalog normed in [docs/mcp-tool-catalog.md](docs/mcp-tool-catalog.md) — and
  the shipped surface is documented in the user and developer guides.

## Open decisions, with the cost of each

- **Method-length debt.** `tests/baselines/code-length.txt` is the PHP ledger
  (35 entries at this writing, measured 2026-12-16, largest
  `modules/content/src/entries/search-relevance.php::score` at 119); the panel's
  analogue is `tests/baselines/js-code-length.txt` — the file carries its entries
  and its count; prose stopped quoting it because issue #486 found the quoted
  pair had never measured true. Recommendation: one entry per
  change, largest first — a sweep in one PR is churn without review value.
- **The `NN.slug` name shape is still Core's routing knowledge.** The scan moved
  (recorded below); what remains is `core/router.php` matching `NN.slug` page
  directory names against the request — its own comments at lines ~236 and ~254
  say so. Cost of moving it: one contract question, whether the route asks the
  content module what a page directory is or the numbering scheme stays a routing
  convention Core is allowed to know. Cost of leaving it: the boundary test keeps
  passing while a piece of the content model's vocabulary sits in the foundation.

## Closed since the last measurement (stated so they stop being open questions)

- **Static analysis ships.** The CI job `PHPStan (static analysis)` runs
  `phpstan.neon.dist` at **level 5** with `phpstan-baseline.neon` carrying **0**
  entries, and `tests/core/StaticAnalysisGateTest.php` runs the analyser inside the
  suite: a new error fails the run, and a paid-off error fails until its baseline
  line is deleted. The previous version of this page named "43 baseline entries"
  as the cost of adopting it; the adoption happened and the bill came in at zero.
- **Core no longer scans the content tree.** Measured 2026-12-14: `core/router.php`
  carries no `CONTENT_DIR` reference and no `scandir`; the page-directory scan, its
  TTL cache and the `content_directories` key live with the content module
  (`modules/content/src/pages/page-discovery.php`), and Core naming a package's
  cache key is what `CoreBoundaryTest`'s rule 2c refuses — with its own vacuity
  guard, so the rule cannot pass by having nothing to look at.
- **The panel rule "max 30 lines per function" is measured.** Since 2026-12-10, by
  `tests/panelFunctionLength.test.js` over `tests/baselines/js-code-length.txt`
  (the ledger, not this prose, carries the row count), using the same body-span
  measure the PHP ratchet states. What
  is left is paying rows, not building the gate.

## Not on the roadmap (stated so it stops being assumed)

- **Marketplace** — decided against, machinery deleted.
- **Runtime dependencies** — the product requires PHP and nothing else
  (`composer.json` `require` is `"php": ">=8.3"`); "vanilla-first" is the prime
  directive, [`.agents/rules/00-prime-directive.md`](.agents/rules/00-prime-directive.md).

## What the vision still has to catch up with

`project.md` describes the target state; the filesystem now matches most of it.
Where it does not, fix the document, not the code — the two contradictions this
pass found were in the docs: this page listed the pillars as future work, and the
old `docs/` drafts described screens and mechanisms that do not exist.
