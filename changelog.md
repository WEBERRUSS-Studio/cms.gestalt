# Changelog

This file is the human-readable summary of notable changes, features, and fixes. It focuses on what changed and why, not on commit-level detail.

The full technical history lives in Git history and the version history in the code.

## [Unreleased]

The first public release is planned as `0.1.0`; it is not published yet, so this section stays `[Unreleased]` until the publish act.

### Added
- **Self-updates now read signed ZIPs and metadata from GitHub Releases, with stable/beta channels and pinned Ed25519 verification unchanged** (UPDATE-01).
- **Generated deployment trees for new installations** — `bash bin/build-release.sh --deployment-dir` writes the complete tree to `dist/public/` beside the release ZIP; live content and runtime state must never be overwritten by a wholesale artifact upload (REL-11).
- **Search results now show whether each entry is published, draft, or scheduled, so panel authors can distinguish their hits at a glance** (EDT-11; issue #620).
- **The manifest sweep: every shipped extension's website is `https://weberruss.studio` or absent, and the author field carries the studio — the identity surface answers one way, pinned against drift** (PRD-05; issue #470).
- **The product identity lands in one README paragraph: product `cms.gestalt`, Composer package `gestalt/cms` (kept — a package name is an ecosystem identifier, not the market name), npm `cms.gestalt` (private, dev tooling), studio `weberruss.studio`, updates from GitHub Releases** (PRD-05; issue #470).
- **The data-protection boundary is written — one shared session cookie, the derived activity feed, the MCP audit file and its retention: `docs/data-protection.md` draws the product-surface vs. operator-duty line, and `cli/gestalt mcp:audit-prune` applies the configured retention posture (age, newest-N)** (OPR-11).
- **One error envelope across the gates — the auth gate's 401 answers `{success, message, errors, redirect}` (the redirect a named optional member, the auth gate's only), the permission/role/resource gates answer with empty `errors`; the contract carries the one shape** (API-04; issue #469).
- **The REST list meta is one shape — pages and search converge on `current_page`/`per_page`/`total`/`total_pages`/`has_more`/`has_prev`; the contract carries it as a field schema, and the guide names the REST and MCP shapes side by side** (API-04; issue #469).
- **The API's CORS posture is written — server-to-server is the posture (zero `Access-Control-*` headers ship) and the guide carries the same-origin proxy recipe; a configured allowlist stays out of posture** (API-04; issue #469).
- **The token permission list is required — missing and explicitly empty refuse at the door, which names the choice; `['*']` works but is never a silent default; the panel modal says the rule too** (API-04; issue #469).
- **The permission names become a public catalogue — `docs/api/permissions.md`, generated from the auth gate's own source and drift-pinned like the contract: the role ladder, what each permission gates, which roles hold it** (API-04; issue #469).
- **The deploy act grows its opcode half — the runbook's git-deploy sequence names the PHP pool restart beside `migrate:run`, and `doctor` reports the opcache posture as a named WARN gate** (OPR-09; issue #462).
- **The git-deploy path grows its migration door — `migrate:run` converges the migration record to the pulled tree, `doctor` fails an install whose record lags, `update:status` names the pending ids before the act** (UPDATE-03; issue #460).
- **The site gains a discovery path — `/robots.txt` (always, disallowing `/panel/` and `/api/`), `/sitemap.xml` (published pages and entries, lastmod, hreflang alternates, bounded paging) and one Atom feed per collection (`/{collection}/feed.xml`) — router routes, toggleable per install** (DES-09; issue #448).
- **The generated API contract learns the gates' own refusals — every endpoint carries `401` (auth) and `429` (rate limit, limiter headers included), permission-gated endpoints `403` naming the permission — injected from the middleware facts, not hand-written per path** (API-03; issue #446).
- **The update trust anchor meets a live key — the operator door `cli/gestalt update-trust:list | add | remove`, the union resolution refusing a key_id collision, and the product signing key pinned in `CMS_UPDATE_TRUSTED_KEYS`; the release tooling now guards the real artifact** (REL-03, Decision 0064; PR #406).
- **The revision dialog diffs — every version grows a "What changed" button rendering the field-level diff between neighbours (0063 fingerprints as the oracle, bounded line diff for long text), and the restore confirm names what the restore would undo** (issue #403).
- **`ext:diff <dir-a> <dir-b>` — compares two installations' extension sets (slug, version, activation), exits 1 on drift, `--json` for the agent shape: promotion safety without a dashboard** (issue #399).
- **The entry editor docks the real template render — "Preview in panel" opens the signed draft link in a frame under the header, re-signing on refresh; the new-tab link and the block editor's approximation stay, and the user guide says which preview is which** (issue #401).
- **Select and multiselect fields name their admin door — a read-only hint under the field, and a validation error that points at the collection's blueprint instead of a raw "invalid value", in the editor's locale (en + de)** (issue #397).
- **Asset variants — size presets in site config, generated lazily into `uploads/.image-variants/` and named by the source's content hash; an image field gains an optional focus point, clicked into the panel preview** (EDT-03, Decision 0077; `image_variant()`, `ImageVariants`, `doctor` names the GD skip).
- **The public API surface gains a machine-readable contract — `docs/api/openapi.json`, generated from the endpoint files and pinned against drift, describing exactly Decision 0073's 18 named read endpoints and nothing else** (API-02; `tests/fixtures/api/build-openapi.php`).
- **Scheduled publishing — a declared `publish_at` datetime and `scheduled` status, refused at the validate door when undeclared, with `cli/gestalt publish:scheduled` as the cron leg: due flips republish through the normal save path** (EDT-02, Decision 0075; `datetime` field type, panel badge + next-fire value).
- **Editors see who else is editing — advisory edit claims: heartbeat, TTL expiry, a banner and an explicit takeover; saves stay untouched, the 0063 merge remains the collision authority** (EDT-01, Decision 0074; `EditClaims`, two claim endpoints, `editPresence.js`).
- **A design preview is one request's signed state — an inactive design package renders live content through an expiring URL, never indexed, never cached, never exported** (issue #337, Decision 0067 D3; `ext:preview`, `DesignPreview`, the R1 precedence fix).
- **The product's starter design now ships as the `default-design` extension — 16 templates, 7 components and the stylesheet tree leave `site/`, and a shipped package may ask for activation with only the operator's trust list granting it** (issue #335, Decision 0071, 0067 pilot).
- **The freeze carries what the design declares — manifest `assets` roots ride the static export and the verifier reads the same list** (issue #333, Decision 0067 R3).
- **A package's templates and components are web-denied by the host, not by a per-file convention — one rule in both shipped configs plus the travelling layer guard, probed on Apache and nginx** (issue #331, Decision 0067 R2).
- **Design packages can ship components — the manifest `components` key and the one-sentence resolution chain: site override → active packages in activation order, nested calls the same way** (issue #329, Decision 0067 R1).
- **Save conflicts are visible — the per-field three-way rule on the wire, and the decided dialog** (QUALITY-55, Decision 0063; issues #277/#278, two PRs).
- **Extensions are managed from the terminal — the operator channel installs, the panel configures** (EXTUX campaign, Decision 0059; issues #229–#233, #249, #251).
- **Managed mode — the installation-level structure lock: the flag, the gates, the CLI operator channel, and the panel that explains instead of offering** (MGD campaign, Decision 0060; issues #235–#245).
- **The latency claim carries its measurement — `bin/perf-report.php` + `docs/performance.md`, the tripwire stays the gate** (QUALITY-49, issue #66).
- **The storage seam stays cuttable — Decision 0055 + a shrinking ratchet, no database built** (issue #61).
- **One API response path — decided (0052), gated (ratchet), and the teaching fixed** (QUALITY-41, first PR of the wave series).
- **`cli/gestalt doctor` — the deployment preflight, and the shipped probe behind one door** (QUALITY-48).
- **The third multi-role pass lands four rows, and records what it measured already paid** (QUALITY-41 … QUALITY-44).
- **The same day's product pass adds five rows and the platform's own publication** (QUALITY-45 … QUALITY-49, UPDATE-02).
- **One public history on GitHub, the filtered branch retires — QUALITY-50 sequences it** (the 2026-12-11 cutover; the public boundary moved from branch filters to curated content).
- **A design extension is an extension with a template directory — the template-override seam (v1.3)** (`HookNames::TEMPLATE_FILE`, `Router::templateFile`, `ManifestValidator::validateTemplatesField`, `Extension::templatesDir`, the composite registration in `extension-hook-wiring.php`.
- **Content arrives through a named seam (v1.3)** (`modules/content/src/imports/` — `ContentImporter`, `ImportRegistry`, `ImporterBase`, `TxtImporter`, `WxrImporter`; `cli/commands/import-command.php`; `docs/migrations/wordpress-example.yml`.
- **Blueprint documentation that cannot go stale, because it holds no schema of its own (v1.3)** (`modules/content/src/docs/blueprint-docs.php`, `cli/commands/docs-command.php`, `api/blueprints/docs.php`, `BlueprintDocsTest` + `DocsCommandTest` + `BlueprintDocsEndpointTest`).
- **The extensions page can create a package — the panel door onto the one generator (v1.3)** (`core/extensions/extension-generator.php`, `api/extensions/generate.php`, `panel/js/components/extensionGenerator.js`.
- **A command line that rides the shipped paths — the CLI two later rows were built to depend on (v1.3)** (`cli/gestalt` + `cli/bootstrap.php`, mechanics in `core/cli/` — console, registry, command base — seven domain commands in `cli/commands/`, `tests/core/cli/` — 35 tests.
- **Outbound webhooks shipped as `extensions/webhooks` (v1.3) — and the shipping sketch corrected against the three pillars** (manifest `hooks` for ten dispatched content/file events, `lib/{store,dispatcher,url-guard,conf,listener}.php`, `panel.php` + `api.php`, `tests/extensions/webhooks/` — 36 tests).
- **Locale detection grew a strategy chain — packages join the one chain instead of forking it** (v1.3, `core/i18n/locale-detector.php`, `LocaleDetectorTest`).

- **A package's field type is pinned end to end, and two v1.3 rows close honestly** (`tests/core/entries/FieldRegistryPackageSeamTest.php` — the seam and its dependent rows re-checked, v1.3).
- **Extension settings became a real feature — the subsystem behind them had been unreachable at every seam** (v1.3, manifest `settings` key, `ExtensionSettingsValidator`, `window.ExtensionSettings`.
- **Blueprints can now stop a translation from borrowing** (v1.3, `fallback: false`, `FieldFallbackConfigTest`).
- **Field groups became a feature the shipped product uses** (v1.3).
- **Blueprint conditional field visibility is real end to end, and the save path stopped silently deleting the values it governs** (v1.3, `panel/js/components/fieldConditions.js`, `ConditionEvaluator::normalize()/castValue()`, `BlueprintConditionalFieldsTest` + `panelFieldConditions.test.js`).
- **The extension-host hardening guidance is public now** (v1.2).
- **Every JSON response names its charset, and a scan refuses a header that doesn't** (`tests/api/ApiJsonContentTypeTest.php`, e2e wire assertion in `01-auth.spec.js`, v1.2).
- **The bare XSS payloads `Str::markdown()` already neutralises are now pinned by name** (v1.2).
- **A decision number is used once, and a board states its counts once** (`tests/core/DecisionNumberingTest.php`, the seventh check of `tests/core/TaskBoardCountsTest.php`). (QUALITY-22)
- **One policy for "is this locale available", and a gate that refuses a second one** (`tests/core/ApiLocalePolicyGateTest.php`, `tests/core/i18n/LocalePolicySourceTest.php`, QUALITY-39).
- **An attribute value that comes from content goes through the escaping sink, and the gate says so** (`tests/core/AttributeContextEscapingTest.php`, QUALITY-38 — the residual QUALITY-33 named).
- **The PHP floor is now one number in every place that states it** (`tests/core/PhpFloorTest.php`, QUALITY-37).
- **A task row's own file must say what its table row says** (`tests/core/TaskBoardCountsTest.php`, the board gate's sixth check). (QUALITY-13)
- **The panel's function-length rule is measured now, not prose** (QUALITY-30).
- **The endpoints are type-checked now** (ARCH-12, Decision [0043](.agents/decisions/0043-static-analysis-sees-api-seam-is-read-not-mirrored.md)).
- **The hook vocabulary has two guards, and it is now the same set as the vocabulary the software fires** (QUALITY-32, Decision [0044](.agents/decisions/0044-hook-registry-lists-only-names-that-fire.md)).
- **The architecture has a type system now** (ARCH-01).
- **The task board cannot disagree with itself any more** (`tests/core/TaskBoardCountsTest.php`). (#97)
- **The password gate's privilege is now a tested contract, not a set of comments** (ARCH-04, Decision [0039](.agents/decisions/0039-privilege-is-stated-and-tested-not-a-manifest-marker.md)).
- **The boundary gate now sees `api/`** (ARCH-09, rule 7).
- **A module can declare its own hook names** (ARCH-07, Decision [0037](.agents/decisions/0037-module-manifests-may-declare-hook-names.md)).
- **Files are measured now, not just methods** (QUALITY-07).
- **The same-field save collision is a decision now, not an accident** (QUALITY-12, Decision [0036](.agents/decisions/0036-same-field-concurrency-is-last-write-wins.md)).
- **The two CI files are one gate now — drift fails the suite** (QUALITY-06).
- **The extension trust boundary is stated where the act happens** (QUALITY-10, docs + panel copy, no behaviour change).
- **Coverage now reports the three layers, not just `core/`** (ARCH-10, Iteration 0 measurement gate).
- **One error-handler set for both entry points — the frontend now catches `\Throwable`** (ARCH-08).
- **The published mirror is a folder you can look at — and it is refused by the server.** `bin/publish-github.sh` attaches the published branch as a generated worktree at `./github`, so the public boundary can be read as files instead of as a list. (Decision 0041)
- **Correction (2026-12-16):** that mirror and its tool were retired by the 2026-12-11 cutover — one public history, no generated worktree, no filter step. The entry above stands as the dated record of the act that was (issue #480).
- **The API gate is a test now, not a convention** (QUALITY-04).
- **The flat-file scale ceiling is a measured threshold now, not a promise.** `project.md` says "small to mid-sized" and promises a database can attach as an extension hook when data outgrows flat files; neither half was falsifiable — no test said "N entries still render within X ms". (assessment 2026-12-05)
- **The layer boundary is a test, not a rule.** `tests/core/CoreBoundaryTest.php` enforces Decision 0031 § 2/§ 7 at the token level: `core/` references no class and names no package under `modules/`/`extensions/` (scanned with `token_get_all()`, resolving `use` aliases — the pattern a string scan misses).
- **Plugins became Extensions, and the marketplace machinery is gone.** The layer `project.md` names Extensions is what the plugin system always was — renamed in one mechanical pass with no compatibility shims, because nothing was released yet (Decision 0031): `plugins/` became `extensions/`.
- **The module layer exists, and its first module is `shop`.** The three pillars of Decision 0031 are now all real in the tree: `core/` carries the runtime of both package layers and knows a package's shape, never a name; `modules/` holds the domains; `extensions/` holds the hook behaviour.
- **Third-party notices and the license texts they point at.** Martian Mono and Geist travelled as compiled WOFF2 under `panel/fonts/` and `site/fonts/` while the only license in the repository was this project's own MIT file — the OFL requires the copyright notice and the license text to accompany… (Decision 0025)
- **The content list can delete a value, not only rename it.** A `replace` line with `-` in the new column substitutes nothing, which is the only way a whole trailer line leaves a commit message. (QUALITY-27)
- Public source publication: the repository carries a single public history — there is no filtered branch and no separate published checkout. The boundary between what ships and what stays is enforced as tests: `tests/core/ReleaseArtifactTest.php` guards what a release artifact may contain (QUALITY-50).
- Flat-file CMS with Markdown and YAML content, pages, collections, blueprints, revisions, and media management.
- Vanilla JS admin panel and REST API with session-based authentication.
- Extension system with declared settings and lifecycle, managed from the terminal (Decision 0059; no uploads door, no marketplace).
- Security layer: CSRF, rate limiting, CSP headers, path validation, and input sanitization.

- **The dependency-audit gate exists** (QUALITY-09).

### Removed
- **The renderer's dead page cache leaves the tree — `renderCached()`/`invalidatePageTemplates()` had no production caller and no invalidation wiring; dead cache code fails the house honesty rule. The page cache lives at the HTTP layer now, where the response class is known** (QUALITY-76; issue #464).
- **The bundled `shop` example module leaves the tree — `modules/` ships the `content` domain only** (issue #378). Discovery, the co-location rule and the manifest contract are unchanged; the wiring proof moved to a fixture module tree, and the developer guide carries a hypothetical manifest.
- **The starter design's commerce demo surface leaves with it — three product templates, the dead `/product`+`/products` footer links, the header nav entry, two back links, eight commerce translation keys and three orphaned CSS rules go; the design ships 13 templates** (issue #388).

### Changed
- **The landing page is rebuilt against the measured design source — the board's section order, copy and geometry become the shipped defaults, the panel mockup renders the board's clipped state, and a CTA with no URL stays stripped until an operator sets one** (DES-19; issue #682).
- **Limiter and HTTP-layer MCP refusals answer the ONE envelope — `errors` rides beside `rate_limit`/`retryAfter`, MCP 429 carries its headers, JSON-RPC keeps its normed envelope, and a source gate keeps the family closed** (PRD-06; issues #578, #616).
- **Ratchet prose names the ledger files as the carriers of their counts, the five guide stamps are re-taken at this revision, and quoted counts found never to have measured true are retired from prose** (QUALITY-87; issue #486).
- **The editor-facing docs catch the shipped features: the user guide now explains the scheduled badge and the presence banner / Take over, features.md gains the presence row, and the field-type and extension inventories are re-counted (19 types, eight packages)** (QUALITY-86; issue #484).
- **The guides describe the shipped tree: Known-gaps re-measured from the live gate ledgers, the pre-cutover framing of `bin/` retired, the CI job list corrected, a retired tool's live claim given a dated note** (QUALITY-84; issue #480).
- **Anonymous page HTML becomes cacheable — `public, s-maxage=60, max-age=0, must-revalidate` plus a content-identity ETag; a matching `If-None-Match` answers 304 without rendering; the frontend CSP drops the nonce source, the panel keeps its per-request nonce** (QUALITY-76; issue #464).
- **The `event()` helper rides the extension wiring facade — the last uncovered dispatch door closes; events through it load the manifest hooks, so activated extensions always hear them. Correction: one caller measured (the page-blueprint door), itself a raw-bus lifecycle event** (QUALITY-81)
- **The import door states what it drops:** `gestalt import <source>` prints the importer's own description — the top loss ("attachments are skipped") included — before anything is written, and the available-sources list carries the descriptions; the exit specification gains the way-in position (issue #444).
- **A theme is now called a design extension — the shipped reference is renamed `demo-theme` → `demo-design`** (design extension vocabulary per Decision 0067 ([public record](.agents/decisions/0067-design-extensions-resolve-at-runtime-under-a-site-contract.md)): category `design`, slug renamed pre-release, no migration).
- **One API response path — the wave series closes: every folder converted, the baseline ends at the four named exceptions** (QUALITY-41, wave PRs #35–#47 + the import residual #48, issue #33).
- **The autoloader follows its contract instead of guessing — dead shapes out, a symbol check in, duplicate module basenames refused** (QUALITY-42).
- **The content format is YAML frontmatter — the migration stack lands in five tasks and the hard cut ships** (FORMAT-01 … FORMAT-05, Decision [0050](.agents/decisions/0050-content-format-is-yaml-frontmatter.md)).
- **The PHP floor is 8.3, raised from 8.2 by decision before its EOL** (QUALITY-45).
- **Every pull request traces back to an issue** (QUALITY-51, Decision [0049](.agents/decisions/0049-every-pull-request-traces-back-to-a-forge-issue.md)).
- **The Jest coverage floor is now an enforced CI gate — the last open item of the v1.2 board closes.** Measured before: 31.1 % statements over the five files in `collectCoverageFrom` — `theme.js` sat at **0 %** (its 16 old "tests" compared string literals with each other and never loaded the module) and…
- **The `api/` alias seam reaches zero and the mechanism is retired — the row closes** (ARCH-11 instalment 25, Decision [0047](.agents/decisions/0047-api-alias-seam-empty-and-retired-endpoints-bind-by-import.md), superseding 0038).
- **The `api/` alias seam shrinks 3 → 2: Page leaves — the model-surface path, four absorbing members** (ARCH-11 instalment 24).
- **The `api/` alias seam shrinks 4 → 3: Auth leaves — the last core-owned name, the largest** (ARCH-11 instalment 23).
- **The `api/` alias seam shrinks 5 → 4: Request leaves — the largest exit so far** (ARCH-11 instalment 22).
- **The `api/` alias seam shrinks 6 → 5: Csrf leaves — the analyser counts, again** (ARCH-11 instalment 21).
- **The `api/` alias seam shrinks 7 → 6: RateLimiter leaves — the import path, and the guard reaches every write surface** (ARCH-11 instalment 20).
- **The `api/` alias seam shrinks 8 → 7: Sanitizer leaves — the import path, broad, and the analyser becomes the measurement** (ARCH-11 instalment 19).
- **The `api/` alias seam shrinks 9 → 8: JsonResponse leaves — the import path, mid-size** (ARCH-11 instalment 18).
- **The `api/` alias seam shrinks 10 → 9: Locale leaves — the pure dead-weight exit, and the guard that pointed at it moves to a fixture** (ARCH-11 instalment 17).
- **The `api/` alias seam shrinks 11 → 10: Events leaves — the first core-owned exit** (ARCH-11 instalment 16).
- **The `api/` alias seam shrinks 12 → 11: Entry leaves — and the case-sensitivity blind spot is measured** (ARCH-11 instalment 15).
- **The `api/` alias seam shrinks 13 → 12: Content leaves — the measurement the row flagged** (ARCH-11 instalment 14).
- **The `api/` alias seam shrinks 14 → 13: TrashedEntry leaves — the first package-owned exit** (ARCH-11 instalment 13).
- **The `api/` alias seam shrinks 15 → 14: Updater leaves — the update/* family** (ARCH-11 instalment 12).
- **The `api/` alias seam shrinks 18 → 15: the measured mid names leave** (ARCH-11 instalment 11).
- **The `api/` alias seam shrinks 19 → 18: Config leaves — the last literal alias** (ARCH-11 instalment 10).
- **The `api/` alias seam shrinks 24 → 19: the five ride-along-complete names leave** (ARCH-11 instalment 9).
- **The `api/` alias seam shrinks 25 → 24: `BackupCleanup` exits with no rewire at all** (ARCH-11 instalment 8).
- **The `api/` alias seam shrinks 27 → 25: the query and revision names exit through model surfaces** (ARCH-11 instalment 7).
- **The `api/` alias seam shrinks 29 → 27: the two file names leave through explicit imports** (ARCH-11 instalment 6).
- **The `api/` alias seam shrinks 31 → 29: the two search names exit through the site surface** (ARCH-11 instalment 5).
- **The `api/` alias seam shrinks 36 → 31: the five package-owned single-use names exit through model surfaces** (ARCH-11 instalment 4).
- **The phpstan baseline is paid in full: 5 → 0 entries, the schedule complete** (ARCH-13 batch 6).
- **The phpstan baseline's endpoint surface is paid: 16 → 5 entries** (ARCH-13 batch 5).
- **The phpstan baseline's endpoint side of the entries families is paid: 25 → 16 entries** (ARCH-13 batch 4).
- **The phpstan baseline's `core/` family is paid: 60 → 25 entries** (ARCH-13 batch 3).
- **The phpstan baseline's largest cluster is paid: 82 → 60 entries** (ARCH-13 batch 2).
- **The phpstan baseline pays its first contract debts: 87 → 82 entries** (ARCH-13 batch 1).
- **The alias seam's core single-use names are gone: 39 → 36** (ARCH-11 instalment 3).
- **The release workflow resolves nothing from github.com any more** (QUALITY-22 subtask 3b).
- **Every hook name in first-party PHP is a constant now, and the registry lost the seventeen names it was advertising for free** (QUALITY-32, Decision [0044](.agents/decisions/0044-hook-registry-lists-only-names-that-fire.md)).
- **HTML escaping has one sink and one dialect now** (QUALITY-33, Decision [0045](.agents/decisions/0045-html-escaping-has-one-sink-and-one-dialect.md)).
- **Two sentences in the developer guide said the opposite of the tree** (found while documenting QUALITY-33).
- **The root has a map now — and the stale second roadmap is gone** (QUALITY-28).
- **The panel no longer loads an unused Markdown parser** (PANELUI-09).
- **The backup tree ops are their own class** (QUALITY-08 split 7).
- **The update check is its own class** (QUALITY-08 split 6).
- **The extension manager's event wiring is its own class** (QUALITY-08 split 5).
- **The content side reports locales by filename alone** (QUALITY-26 follow-up).
- **The entry filename grammar has one home now** (QUALITY-08 split 4).
- **The `=== field` format has one writer now** (QUALITY-25).
- **The three role guides are reworked against the shipped tree** (`docs/`). (ARCH-08)
- **`Blueprint` gave up its validation rules** (QUALITY-08, split 3).
- **The `api/` alias seam paid its first instalment: 46 names, 33 of them real** (ARCH-11).
- **"Lean core" is now "Decoupled core" — the self-description states the property the tests hold** (QUALITY-11, Decision 0042).
- **Module identity decided: physical, not namespaced** (ARCH-05 closes with this merge, Decision [0040](.agents/decisions/0040-module-identity-is-physical-not-namespaced.md)).
- **`ContentBundleEndpointsTest` stopped being a stopwatch** (incidental, found by PR #87's CI run 5303).
- **Core stopped declaring what a content field is** (ARCH-03, Decision 0031 § 3 — "the registry mechanism stays Core; the bundled field types become content-module registrations into it").
- **The agent-touchable surface is stated where an agent reads it** (ARCH-06, docs only).
- **The git history no longer carries `site/config.php`** (decision [0033](.agents/decisions/0033-purge-credential-history.md), 2026-12-06). (QUALITY-01)
- **`ExtensionManager` gave up its storage code — splits 1+2 of QUALITY-08** (pure moves, one class per PR).
- **The content domain is now a module: `modules/content/`** (PILLAR-04 slice 1).
- **The self-updater reads a release channel on the release platform; what it trusts is a pinned key, not the server it downloaded from** (new decision [0032](.agents/decisions/0032-update-channel-is-the-release-platform.md); new `core/update/{update-channel,platform-client,artifact-verifier}.php`. (Decision 0032)
- **A page save can no longer wipe fields the form did not submit.** `api/pages/update.php` treated a blueprint field absent from the request as "clear it", so any save — including the page editor's autosave, which nobody pressed — rewrote untouched fields empty. (Decision 0063)
- `README.md` now states the architecture before the feature list: three pillars — a lean `core/`, feature **Modules**, hook-based **Extensions** — and the reason for that shape. (Decision 0031)
- `CONTRIBUTING.md` no longer instructs a contributor to run scripts that the published source does not carry. (Decision 0025)
- Documentation now separates Git history (technical record) from `changelog.md` (human summary). (QUALITY-56)
- The dev server now runs the endpoint a request names. (security audit 2026-11-28)
- The panel design file (`design/cms.gestalt-panel.figcraft`) is the verified model for UI work (Decision 0079 ([public record](.agents/decisions/0079-design-skill-names-only-verified-sources-tool-detail-splits-per-tool.md)): the design is the model, the code stays the measurement authority).
- **The file manager's search finds files again, and the media lifecycle is one service deep.** Searching the file manager for "studio" never found `studio-2024.jpg`: a match at position 0 is falsy, and the filter read it as "no match" — the check is now an explicit `=== false` comparison. (PILLAR-07)
- **The locales endpoints are thin now: the locale rules live in `core/i18n/`** (PILLAR-07 wave 2).
- **The five content-bundle endpoints are thin now: the content domain owns the logic** (PILLAR-07 wave 3).
- **Core's event bootstrap no longer names the content domain** (PILLAR-08 group A).
- **Core mechanics no longer name the content domain — the boundary-test allow-list is empty** (PILLAR-08, Groups B+C).

### Fixed
- **Site fonts load again — the default-design stylesheets asked their font files from a path that does not exist, so every page rendered on fallback metrics; the URLs now resolve to the served copies** (DES-19; issue #682).
- **Bulk controls and entry validation errors now use the active English and German catalogs, including field and numeric interpolation, without changing the English wording** (PANELUI-26; issue #672).
- **Bulk entry deletion now asks in the active panel language without claiming irreversibility and reports the API's actual trash or permanent-delete outcome** (PANELUI-25; issue #670).
- **Panel list controls now follow route permissions: unauthorized Create/Edit/selection actions are hidden and read-only titles render as text** (PANELUI-24; issue #668).
- **Session expiry now opens the login screen and restores only a validated panel route after sign-in; unsaved editor input requires explicit discard confirmation** (PANELUI-19; issue #654).
- **The shipped front door is the single `00.landing` page again: the obsolete home/about static pages and their navigation links are removed** (DES-18; issue #646).
- **Tag invalidation now preserves concurrent cache keys: tag-index updates and empty-index cleanup share a stable lock, so a later flush cannot lose a concurrent addition** (QUALITY-115; issue #644).
- **Site-settings saves now rotate the discovery generation, so warm Atom feeds use the new site title instead of stale cached XML** (QUALITY-114; issue #642).
- **Trash retention now reports unreadable, invalid, or undeletable records instead of silently leaving residue; metadata is retained when content deletion fails, with one bounded operator alarm** (QUALITY-111; issue #630).
- **Trash documentation now matches the implementation: trashing and permanent deletion create no revision, and earlier revisions remain separate in History** (EDT-12; issue #622).
- **Trash controls and status messages now follow the selected panel language, including permanent-delete and partial-sweep feedback** (PANELUI-14 / UX-V-05; issue #624).
- **Citation and pointer gates now scan every tracked UTF-8 text file, including their own source, and wrapped comment citations; direct non-carried prose residuals are corrected** (QUALITY-91; issue #604).
- **A trash operation no longer reports success when its metadata cannot be written:** the failure is alarmed, the content move is rolled back when possible, and no completion event is emitted (QUALITY-109; issue #602).
- **Broken-fence entries can no longer be rewritten or projected as published:** the write and rename seams alarm and skip the ambiguous file, while collection, feed, sitemap, and published-only search use the entry visibility gate (FORMAT-08; issue #600).
- **Scheduled publishing no longer hides malformed dates:** `publish:scheduled` names affected entries, separates them from undated entries, exits non-zero and records a truthful heartbeat (OPR-18; issue #594).
- **Doctor console output cannot be forged by stored publish dates:** control characters are escaped at the presentation boundary, one entry stays on one physical line, and the stored value is not rewritten (OPR-19; issue #596).
- **Git-deploy reversal and smoke sequences now require safe preconditions:** a clean checkout, a fresh verified backup, a targeted backup command, and a discovery flush before smoke (UPDATE-04; issue #598).
- **Entry identity is reserved atomically — concurrent creates cannot share a slug, locale-only files reserve their family, and renaming onto an occupied slug returns 409 without touching either file** (QUALITY-92; issue #590).
- **Revision restore confirmations no longer accept stale enrichment after cancel or rapid reopen** (UX-V-02; issue #588).
- **Trash load failures no longer look like an empty trash or a successful zero-item deletion** (UX-V-01; issue #586).
- **Required CI analysis fails closed when PHPStan or PHPUnit is missing — green logs name the candidate and the analyzer invocation** (REL-V-03; issue #584).
- **Release ZIPs contain only the tracked release payload — builder bookkeeping no longer appears as extra package members** (REL-V-02; issue #582).
- **Release builds refuse a dirty source tree — modified, deleted, or untracked files can no longer produce an artifact whose provenance names a different `HEAD`** (REL-V-01; issue #580).
- **Six false claims in the standing docs corrected, and `project.md` joins the MCP claim gate — shipped status, `create:admin`, the README update link, the CLI install door, real handover secrets, the pre-`0.1.0` wire posture** (QUALITY-85, API-05; issue #482).
- **The shipped video block renders embeds again — the CSP learns `frame-src`, admitting exactly the origins the activated design packages declare (`embed_hosts` in the manifest: youtube-nocookie + vimeo in the starter design); every other frame origin stays refused** (SEC-12; issue #466).
- **The extension-state writers ride the atomic seam — the per-user file's predictable `.tmp` name (a symlink-redirect surface the uniqid tripwire cannot see) is gone, short writes and failed flushes are refused, no failure path leaves a temp, and the settings rename no longer leaks an unguarded warning** (QUALITY-80)
- **Webhooks hear content events on every write door — API endpoints, `publish:scheduled`, MCP writes and `File::delete()` ride the wiring facade, not the bare bus where an API/CLI process registers no listener; 25 sites swept, the ten-event promise is true on every door** (QUALITY-71).
- **A created page answers its URL on the next request — the router's one-hour directory map now changes with the create (first content write) and the delete, and the removed page's content-cache entry is forgotten under the key form the cache actually writes** (issue #420).
- **`doctor` covers its missing legs:** `.logs/` and `site/` writability with named consequences (silent `error_log` fallback; config and the managed flag stop writing), curl checked against the webhooks dispatcher — FAIL when active, WARN when not; the runbook sentence now agrees with the gate (issue #434).
- **One named place for operator-visible errors:** the fatal paths (throwables, warnings, listener failures, the rate-limit alarm) write the product log's always-on alarm channel beside the server log's raw copy; `doctor --json` is the health door; log retention and backup age are named (issue #436).
- **The scheduled-publishing cron leg reports truth:** `publish:scheduled` exits with classes (1 partial, 2 dead), records a heartbeat with due/fired/failed counts on every run, locks overlap, and `doctor` reddens when an entry sits scheduled an hour past its date, naming it (issue #432).
- **The SEO field groups reach the head:** `seo_title`/`seo_description`/`seo_image` ride `<title>`, the meta description and `og:*`/`twitter:*`; canonical and hreflang are absolute and self-referencing; unset fields keep the old fallbacks, an empty description omits its tag (issue #438).
- **Blueprint CLI honesty on the collection scope — `validate`/`set --collection=` now checks the entry field-type table (shipped `news` carries `datetime` and failed its own check), `set` backs up stored fields when `_fields.yml` is absent, and `show` prints the raw map so show → edit → set round-trips** (issue #416).
- **The atomic write refuses a short write — under disk pressure `fwrite()` succeeds short and the truncated buffer was renamed over the content file while the save reported success; the write seam now refuses short writes, failed writes and failed flushes, and the non-atomic `copy()` fallback is named** (issue #418).
- **The docs index points only at records the public tree carries — the authority table's `SYSTEM.md` row (a file outside the public repository) is replaced by `SECURITY.md` and `CONTRIBUTING.md`, and a new docs gate refuses path names in `docs/README.md` that do not resolve** (issue #422).
- **The third-party notices are paired to the tracked tree again — the row for a dropped bundle is gone, the shipped site font copies and the OFL text travelling beside them are listed, and a new gate refuses unlisted works and dead listings** (issue #426).
- **The collection list cache survives a few thousand entries: the 1 MB store refusal now alarms (bounded, per key) instead of silently killing the cache, the blob stops carrying fields the reconstruction re-parses, and a measured N=3 000 second bound pins the real scale edge** (issue #428).
- **The first hour for an outside contributor is coherent now:** CONTRIBUTING carries the measured bring-up sequence (and a corrected Playwright command), the issue picker routes security reports privately, private board ids left the public prose, and `package.json` carries the tree's own version (issue #430).
- **One bad file degrades one entry, never a collection — an unreadable entry file and an unplaceable YAML line now alarm one named log line instead of vanishing or answering a 500, and a `.cache` that cannot be created runs the request uncached** (issue #424).
- **The skip link reaches its target and the head stops overloading:** four templates rendering the header now carry `id="main-content"` (WCAG 2.4.1); the landing-only stylesheets load only on the landing page class and `print-essay.css` rides `media="print"` — entry pages screen-parse 38.8 % fewer bytes (issue #440).
- **`panel.login()` awaits the credential POST itself — a refused login fails with its status and body where it happens, not as a timeout on a view further down — and hand-built contexts are traced, so a failed auth run produces its artifact** (issue #395).
- **The boot guard's ctx factories resolve component globals at call time — the wrapper pattern the schedulers already used — so a starved host dropping component script fetches no longer stops the boot with a cryptic `escapeHtml is not defined`** (issue #395).
- **Three hostile-input outages in the hand-rolled parsers, each fixed red-first with its measurement** (QUALITY-54, the parser-hardening row under Decision 0053's "no YAML or Markdown library" principle).
- **Extension runtime state was served to the open web** (v1.3, webhooks security groundwork, `extensions/.htaccess`, `HtaccessSyntaxTest`).
- **The locale policy answered the wrong list on every API request** (QUALITY-39).
- **Eight `<img src>` attributes took a content field straight into the markup** (QUALITY-38).
- **A test that read the file mode from PHP's stat cache failed on the promised floor — while the product was right** (QUALITY-37).
- **An API token name is held to its rule for its whole life, and an over-long name is refused instead of truncated** (QUALITY-35 — the residual QUALITY-29 named and left).
- **A comparison no longer names a unit in the panel's function-length gate** (QUALITY-36, found by reviewing the review that fixed QUALITY-34).
- **The JS function-length ratchet refused shrink but accepted growth** (QUALITY-34, found by the post-merge review of the row that created it).
- **An apostrophe inside Markdown no longer reaches the page double-encoded** (QUALITY-33).
- **The public documents no longer point at a private file** (QUALITY-28 follow-up).
- **The publish rebuild gate passes again** (QUALITY-27).
- **A renamed entry's translations are found again** (QUALITY-26).
- **Logging out stops writing two console errors** (QUALITY-23).
- **`/api/update/schedule.php` has never run — and it answered 200 while failing.** The endpoint required `__DIR__ . (QUALITY-41)
- **A second module can no longer take the site's content provider away, and a site without one says so** (review 2026-12-07 of PILLAR-08 Groups B+C, branch `fix/pillar-08-review-findings`). Four defects, each fixed red-first and each with its measurement recorded:
- **Two global-class references that PHP resolved inside the project namespace** (found while tightening that contract, invisible to every gate this repository has). (QUALITY-17)
- **"Max 50 lines per method" is measured now.** AGENTS.md states it (line 383) and its table summarizes it, but nothing checked it — the first measurement found **44** bodies over the limit in `core/` and `modules/`, the largest 228 lines (`core/update/updater.php::applyUpdate`). (PILLAR-07)


- **(Docs) The public documents no longer contradict the tree or each other.** A consistency audit of `README.md`, `project.md`, `SYSTEM.md`, `CONTRIBUTING.md`, `RELEASE_PLAN.md`. (QUALITY-37)

### Security
- **The update staging hardens at all three local seams — the hash sidecar is required (unprovable integrity refuses), the staging directory name comes from a CSPRNG with exclusive creation, and root files a release swaps join the backup so rollback restores the whole swap, never a version mix** (SEC-13; issue #492).

- **Webhook destinations can no longer point the server at itself — obfuscated IP literals (decimal/octal/hex) are refused at the door, hostnames resolve-then-check at the create AND the dispatch door (fail-closed), and the wiring door moved from `file.edit` to `admin`** (SEC-11; issue #467).
- **The ordinary log path strips CR/LF too — `Log::write` rides the alarm channel's escape: a submitted identity carrying a break (the failed-login first character) can no longer forge a monthly-log line, the payload stays visible as its escape; JSON-escaped context pinned safe** (SEC-14, #452)

- **Static `uploads/` responses answer `Content-Security-Policy: default-src 'none'` + `X-Content-Type-Options: nosniff` in both shipped server configs — a direct-opened SVG can fetch nothing, while its external references and every `<img>` embed stay legal** (Decision 0070, #322).

- **A password rotation now kills every stale credential of that user — other browser sessions die at the auth door, and the user's API tokens are dropped and named in the answer; an admin reset does the same to the target and finally stamps the change** (SEC-07, Decision 0069, #315).

- **A leaked credential can be cut by the administrator now — the token surface is consistent per role: admin sees and revokes any token (foreign rows marked, the confirm names the owner), rotate stays owner-only, every revoke leaves an audit line** (SEC-06, #313).

- **The rate limiter cannot disable itself silently any more — a broken counter store fails open with one bounded `[RATE-LIMIT]` alarm per window, the suppressed count carried into the next, the line naming store and reason and never a client address** (SEC-04, Decision 0068, #309).
- **An API token name can no longer close its own HTML attribute** (QUALITY-29).
- **The published mirror is never attached inside the served root any more** (QUALITY-21, decision [0041](.agents/decisions/0041-published-mirror-is-never-attached.md)).
- **An update can no longer write an installation's module state.** The self-updater's protected-path list covered the extension layer's state (`extensions/.settings.json`, `extensions/*/runtime/*`) but not the module layer's — a module that keeps merged runtime config would have had it overwritten on… (Decision 0025)
- **A page's `template:` value can no longer name a file outside the template directory.** An editor (not only an admin) could set `template: ../../core/version` and have `Router::renderPage()` `require_once` any readable PHP file. (security audit 2026-11-28)
- **File-endpoint containment compares path segments, not prefixes.** `strpos($realTarget, $realUploadDir) !== 0` also accepted a *sibling* directory whose name starts with the root name, so `folder-delete.php?path=../uploads-backup&recursive=1` recursive-deleted a tree outside uploads. (security audit 2026-11-28)
- **Extension deletion compares whole path segments, not prefixes.** `api/extensions/delete.php` guarded its backup-and-delete with the same bare-prefix `strpos` shape as the files endpoints (security audit 2026-11-28, finding 3): with the extensions directory `<parent>/extensions`.
- **API token verification no longer hashes every stored token for one bogus header** (SHA-256 lookup field selects the candidate; measured 903 ms for a single wrong token with 7 stored, under a 100 reads/min limiter). (security audit 2026-11-28)
- **Resource permissions became a real gate rather than a denial of ordinary role rights**, with an exemption map that carries a reason, and 19 endpoints that name a collection, page or entry now ask before touching a file. (security audit 2026-11-28)
- **Login timing no longer answers “does this username exist”** (5.4 ms unknown user vs 184.7 ms wrong password on main; a pad hash is generated once per installation at `0600` — re-measured ratio 0.99). (security audit 2026-11-28)
- **The plugin-upload endpoint enforces CSRF** (`Csrf::require()`, POST-only, rate limit after auth) and calls the installer that exists; the preview key file is `0600` and an old world-readable key is tightened on read. (security audit 2026-11-28)
- **`PathValidator` is armed by default** — an absolute path outside the document root used to validate when `init()` had not run, so an uninitialised validator accepted it; the test names the shape, the published record does not spell out a probe. (security audit 2026-11-28)
