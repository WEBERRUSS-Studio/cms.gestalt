# cms.gestalt Roadmap

This page is the short version of where the architecture is going. The settled
choices are [`.agents/decisions/`](.agents/decisions/); what shipped is
`changelog.md`. When this page and those disagree, they win.

Current as of main `5ab70f5d`, 2026-12-12. Version `0.1.0` is the first public
release and is not published yet (decision
[0023](.agents/decisions/0023-first-public-release-is-0-1-0.md)).

## Done — the three pillars exist and are enforced

The "traditional API/Core split → three pillars" migration described by earlier
versions of this page is **complete in its structural part**:

- **Modules** — `modules/content` (entries, pages, blueprints, collections,
  revisions, search — moved out of `core/entries`, `core/collections`, …) and
  `modules/shop` (products). Discovery is manifest-driven
  (`modules/<slug>/module.json`) through `core/modules/module-registry.php`;
  no registration code. Program rows: PILLAR-04 (content domain out of Core),
  PILLAR-07 waves 1–3 (16 endpoints moved behind module services), PILLAR-08
  groups A–C (collection declaration in the manifest, no content classes in
  `core/classes.php`, `ContentProvider` seam + event bootstrap instead of a
  runtime glob).
- **Extensions** — `extensions/hello-world`, `img-alt`, `password`; runtime in
  `core/extensions/` (manifest validation, install pipeline, manager). ZIP
  upload only; the marketplace and its machinery are deleted, not disabled
  (decision [0031](.agents/decisions/0031-name-the-layers-core-modules-extensions.md)
  § 5, changing [0006](.agents/decisions/0006-no-plugin-marketplace.md)).
- **Core separation is a test, not a promise** — `tests/core/CoreBoundaryTest.php`
  fails when Core names a package (including, since PR #52, a package's cache-key
  roots).
- **Core hardening** — the update channel verifies a sodium **Ed25519 signature over
  the artifact's hex SHA-256** against keys the installation pins (`CMS_UPDATE_TRUSTED_KEYS`,
  decision
  [0032](.agents/decisions/0032-update-channel-is-the-release-platform.md)); an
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
  landing. It has regrown since — measured 2026-12-13 the baseline carries
  two entries again (`page.php` 626, `entryActions.js` 642, each with a dated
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

- **PR #52, `fix/pillar-08-review-findings`** — the six defects a multi-role
  review of PILLAR-08 found: provider collision, silent no-provider
  degradation, a contract that returned `object` and constrained nothing, two
  doc blocks claiming behavior the code does not have, two namespace-relative
  global-class references, and the 50-line rule turned into a measured ratchet.
- **PILLAR-07 wave 4** — the panel-facing endpoints into module services, the
  same move one endpoint at a time.
- **Quality passes** (`quality-01` and successors) — coverage and rule gates
  rather than features. The godfile campaign closed 2026-12-12 (the record
  below); the method/function-length ratchets (`code-length.txt` 36 rows,
  `js-code-length.txt` 134) stay separate campaigns.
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

- **Static analysis.** Two of #52's six defects are what PHPStan/psalm report
  mechanically (a wrong class name in a type position, an unresolvable `catch`).
  Recommendation: adopt it for `core/` + `modules/` only, at a level that
  reports the bug class without demanding full type coverage. Cost: 43 baseline
  entries and CI time; the alternative (tests as the only gate) keeps paying per
  defect found by hand.
- **Core still owns the page-directory convention** — `core/router.php` scans
  `CONTENT_DIR`, parses `NN.slug`, caches `content_directories`. Moving it
  behind the provider contract is one contained change; leaving it means Core
  keeps a piece of the content model while the boundary test cannot see it.
- **Method-length debt.** 43 bodies over the limit in
  `tests/baselines/code-length.txt`, largest `core/update/updater.php::applyUpdate`
  (228); 44 were found at first measurement and the branch that introduced the
  ratchet already paid one off — it had grown `module-registry.php::contentProvider()`
  past the limit itself, and the stale-entry check reported its own author.
  Recommendation: one entry per change, largest first — a sweep in one PR
  is churn without review value.
- **The panel rule "max 30 lines per function" is unmeasured**, the same failure
  mode the PHP rule had. Cost of fixing: a baseline of its own and new red
  findings; cost of not fixing: the rule stays decorative.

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
