# ARCH-11: Shrink the `api/` alias seam and the direct references behind the gate

> **Priority:** 🟡 P2 | **Status:** ✅ Done — twenty-five instalments paid (seam 46 → 33 → 39 → 36 → 31 → 29 → 27 → 25 → 24 → 19 → 18 → 15 → 14 → 13 → 12 → 11 → 10 → 9 → 8 → 7 → 6 → 5 → 4 → 3 → 2 → **0** counted, rule-7 debt 7 → 0, alias mechanism removed with its last name under Decision 0047); instalment 4 merged 2026-12-10 (PR #155, `482f58a1`), instalment 5 merged 2026-12-10 (PR #156, `25296009`), instalment 6 merged 2026-12-10 (PR #157, `f71ba7fb`), instalment 7 merged 2026-12-10 (PR #158, `83eacef9`), instalment 8 merged 2026-12-10 (PR #159, `6f0cdefd`), instalment 9 merged 2026-12-10 (PR #160, `898d0c44`), instalment 10 merged 2026-12-10 (PR #161, `945f8f1e`), instalment 11 merged 2026-12-10 (PR #163, `0c43ceed`), instalment 12 merged 2026-12-10 (PR #165, `9da24e74`), instalment 13 merged 2026-12-10 (PR #168, `a0c25d2a`), instalment 14 merged 2026-12-10 (PR #169, `c2968031`), instalment 15 merged 2026-12-10 (PR #170, `99a5afd8`), instalment 16 merged 2026-12-10 (PR #171, `6f3cd28f`), instalment 17 merged 2026-12-10 (PR #172, `2dc3635c`), instalment 18 merged 2026-12-10 (PR #173, `4b8b4d20`), instalment 19 merged 2026-12-10 (PR #174, `0cce8251`), instalment 20 merged 2026-12-10 (PR #175, `b4ec838c`), instalment 21 merged 2026-12-10 (PR #176, `0413595b`), instalment 22 merged 2026-12-11 (PR #177, `6bbf1945`), instalment 23 merged 2026-12-11 (PR #178, `2db492f0`), instalment 24 merged 2026-12-11 (PR #179, `c2ac20da`), instalment 25 merged 2026-12-11 (PR #180, `09c139ac`) — the row closed
> **Created:** 2026-12-09 | **Evidence base:** measured 2026-12-09 on `main`
> **Source:** [ARCH-09](ARCH-09-boundary-test-sees-api.md) (the gate that made this measurable),
> Decision [0038](../../decisions/0038-api-alias-seam-is-accepted-shrinking-debt.md),
> `.agents/notes/architecture-revision-plan.md` § 10
> **Related:** PILLAR-07 (the delegation classes), Decision 0031 § 2

ARCH-09 put rule 7 in place and counted the debt; this row removes it. Two numbers,
both pinned by `tests/core/ApiAliasSeamTest` and `CoreBoundaryTest`:

- **The alias seam: 46 names** (`api/bootstrap.php` `$gestaltApiAliases` 45 + `Config` at
  `:198`), baseline in `tests/baselines/api-alias-seam.txt`. **13 of them are
  package-owned** — the content bundle Decision 0031 moved to `modules/content`
  (`Collection`, `Entry`, `EntryList`, `Page`, `PageList`, `Revision`, `Search`,
  `SearchResults`, `Site`, `TrashedEntry`, `Content`, `Field`, `ConditionEvaluator`).
  Endpoints keep resolving them globally; every one is compatibility debt.
- **Seven direct `use` references outside the seam** (rule 7 findings, recorded in
  `CoreBoundaryTest::KNOWN_VIOLATIONS` with `removedBy: ARCH-11`): `ActivityFeed`,
  `BlueprintFields`, `CollectionConfig`, `ComponentList`, `QueryParser` ×2,
  `PageBlueprint` — five are the delegation classes PILLAR-07 wave 3 deliberately
  created (`modules/content`), two are `QueryParser` reads.

## Subtasks

- [x] 1. Endpoints touched for any feature: replace a direct package import with the
      provider/model surface where one exists, or add the seam name to the baseline only
      with a recorded reason (the diff test refuses silent growth either way). — **moot
      2026-12-11:** the seam is gone (Decision 0047); there is no seam name to add, and
      the endpoint path is plain imports, held by the analyser and the binding guard.
- [x] 2. As a seam name loses its last endpoint use, delete the alias from
      `api/bootstrap.php` AND the baseline line — the ratchet refuses stale entries in
      both directions, so nobody has to remember. — **2026-12-09:** the 13 names that had
      no endpoint use to begin with are gone, alias and baseline line together. The rule
      that keeps them gone is new and belongs to this row:
      `ApiAliasSeamTest::testNoSeamNameIsDeadWeight()` refuses a seam name that nothing
      under `api/` mentions (`CoreBoundaryTest::seamNameUses()`, bootstrap's own
      declaration excluded — a list may not certify itself).
- [x] 3. DoD is per-step, not global: each removal keeps the four CI jobs green; no URL
      changes; the endpoint behaviour diff is the existing panel E2E. — **held for all
      twenty-five instalments:** every one merged with CI green including the Playwright
      suite, zero wire changes.

## Definition of Done

- [x] `KNOWN_VIOLATIONS` is empty again (the seven entries below the rule-6 collector). — **paid 2026-12-09, instalment 2:** `api/search.php` now parses through the model surface (`Search::fromQuery()`/`getTerm()`) and names no package class; the six remaining names entered the counted seam (subtask 1's documented path) and their `use` lines are deleted.
- [x] The seam baseline is strictly smaller than 46 — no deadline, but the number may
      only move down. — **33** since 2026-12-09; `Config` (aliased outside the array) is
      counted in both numbers, the reader has always seen it. **Instalment 2 moved it to
      39** — six names came IN from the uncounted rule-7 side (the subtask-1 path with the
      reason recorded); the number grew once, counted, and every incoming name now carries
      the dead-weight rule. The DoD sentence "may only move down" reads against the 46 the
      row opened with; the counted seam is smaller than the counted-plus-hidden debt it
      replaced (46+7 → 39+0).

## Notes

- Deliberately **not** one big sweep: 46 aliases × ~81 endpoints for zero behaviour
  change is churn without a feature, and a broken alias is a runtime 500 the static
  gate cannot see (a missing class alias fails at the call site). Riding along with
  feature touches is the cheap, safe order.
- The alias mechanism itself (`$gestaltApiAliases` + the `Config` block) is removed with
  its last name.

## Progress (2026-12-09, first instalment)

Measured on `main` before the change and re-measured after:

| number | before | after |
| --- | --- | --- |
| seam names (`api/bootstrap.php`) | 46 | **33** |
| seam names no `api/` file mentions | 13 | **0** (refused by test now) |
| `CoreBoundaryTest::KNOWN_VIOLATIONS` (rule 7, `removedBy: ARCH-11`) | 7 | 7 — unchanged, still open |

Deleted aliases: `ApiToken`, `Arr`, `ConditionEvaluator`, `EntryList`, `Field`,
`FieldGroupRegistry`, `FieldRegistry`, `Headers`, `HookNames`, `Html`, `PageList`,
`ResponseType`, `Str` — zero word-occurrences in `api/` outside the seam's own
declaration, checked before deleting and now checked by the test on every run.

Incidental, and worth naming because it was hiding: `api/bootstrap.php` carried
`use gestalt\EntryList;`, `use gestalt\Field;`, `use gestalt\PageList;` — three
**unused** imports of package-owned classes. Rule 7 had flagged them the moment
the seam stopped excusing the names, which is the rule working as designed: an
unused import is still a transport layer naming a domain's internals. They are
deleted; the imports of Core classes stay (legal under rule 7, and deleting them
is churn no gate asked for).

Proof, all measured: red-first (`testNoSeamNameIsDeadWeight` fails listing the
13); mutation — dead alias put back → that one test red; alias removed from
`bootstrap.php` while the baseline still lists it → the seam/baseline pairing
test red; the reader's `bootstrap.php` exclusion removed → the
self-certification test red; the unused `use gestalt\Field;` restored → rule 7
red (2 tests). Local: PHPUnit `OK — Tests: 2 137, Assertions: 6 482, Skipped: 4`;
Jest `501 passed`; endpoints on the branch's own route answer 401/405, no 500.

## Progress (2026-12-09, second instalment — the seven rule-7 entries paid)

Measured before and after (branch `refactor/arch-11-seam-slice-2`):

| number | before | after |
| --- | --- | --- |
| seam names (`api/bootstrap.php` + `Config`) | 33 | **39** (+6, the reason is in the baseline file) |
| `KNOWN_VIOLATIONS` (rule 7, direct `api/` imports) | 7 | **0** — the DoD box closed |
| direct package imports in `api/` outside the seam | 7 | **0** |

- **`api/search.php` paid in model currency:** the parse moved to the content
  module's own surface — `Search::fromQuery()` (which calls `QueryParser`
  inside the module) and `getTerm()` read the term back. A probe instance
  (`(new Search([]))->fromQuery($rawQuery)`) keeps the measured error order:
  empty term answers 400 before an unknown collection answers 404. Measured
  while rewriting: `QueryParser::parse` is either the simple-term branch or
  the operator branch — a query with filters always has an empty term, so the
  endpoint's transport-side filter loop was unreachable through this endpoint
  (the 400 fired first); the rewrite changes no reachable wire. The German
  docblock that recorded the old 500 is replaced by the English record.
- **The other six endpoints resolve through the seam:** `ActivityFeed`,
  `BlueprintFields`, `CollectionConfig`, `ComponentList`, `PageBlueprint`,
  `QueryParser` entered `$gestaltApiAliases` + the baseline (subtask 1's
  documented path — the ratchet refuses silent growth, not counted ones), and
  their `use` lines are deleted. Uncounted imports never lose their last
  user; in the seam the dead-weight rule retires each one automatically.
- **New net:** `tests/e2e/specs/80-search-ui.spec.js` pins the search
  endpoint's three reachable query classes over HTTP (term → 200 with hits;
  empty → 400; filter-only → 400 — the mutual-exclusion finding pinned as
  behaviour).
- **Proof, all measured:** red-first — removing only `search.php`'s import made
  `testTheAllowListCarriesNoFixedViolation` name its stale entry (the ratchet
  recognizes model payment automatically); M1 — `'QueryParser'` taken out of
  `api/bootstrap.php` → the entries list-endpoint E2E fails (the 500 a static
  gate cannot see) while the new search-endpoint spec stays green (the model
  payment needs no alias); M2 — a planted `use gestalt\EntryList;` outside the
  seam → rule 7 red naming file and owner. Both reverted; a first M1 attempt
  had gone silently green because a `sed` escaping bug meant the `use`-line
  deletions had never applied — the git diff exposed it, the mutation then
  proved they had. Local: PHPUnit `OK — Tests: 2 208, Assertions: 6 722,
  Skipped: 4`; Jest `522 passed`; E2E `137 passed / 2 skipped` (isolated stack
  from this worktree, console-error guard live).

## Progress (2026-12-10, third instalment — the three core single-use names)

The remaining single-use names split by owner: the six PILLAR-07 delegation
classes plus `Search`/`SearchResults`/`QueryParser` are **package-owned** —
rule 7 refuses an endpoint import, so their exit is a model surface that
absorbs the call (instalment 2's `Search::fromQuery()` shape), not an edit.
The **core-owned** single-use names could be retired now: a core import in an
endpoint is legal under rule 7 (pinned by
`ApiAliasSeamTest::testCoreClassesReferencedByApiFilesStayLegal`), and
QUALITY-32 already established explicit imports as ARCH-11's direction.

| name | last user | exit |
| --- | --- | --- |
| `FileUtil` | `api/collections/duplicate.php:82` | `use gestalt\FileUtil;` added |
| `Preview` | `api/entries/show.php:119` | `use gestalt\Preview;` added beside the existing `use gestalt\Locale;` |
| `Router` | `api/entries/show.php:116` — **a comment** naming `core/router.php` as documentation | alias deleted, no code change: `seamNameUses` counts raw text, so the comment had kept a zero-code-use alias alive |

Seam **39 → 36**; alias array and baseline lines deleted together (the pairing
test refuses either half alone). M1 mutation measured before the change: the
three names removed from `api/bootstrap.php` only → the pairing test red
naming the three stale baseline lines, and PHPStan red with **exactly two**
`class.notFound` errors at the two call sites — `Router` produced none, the
comment-only proof. After the change: seam/boundary/static-analysis gates
27 tests green, PHPStan `No errors`, suite `2 259 / 6 957 / 11 skipped`.

**Recorded, not fixed** (instalment 1's precedent — core imports stay, "churn
no gate asked for"): `api/bootstrap.php` carries 29 `use gestalt\…` lines of
which **26 have no code use in the file** (measured token-wise — comments and
the `use` lines themselves excluded, every identifier counted; only `Headers`,
`Auth` and `RateLimiter` are called). `use gestalt\Router;` at `:25` is now
doubly orphaned (its seam name is gone too). A cleanup pass belongs to a gate
that refuses unused imports, not to a drive-by inside a seam instalment.

**Next instalments, in the order the debt allows:** the package-owned
single-use names need model surfaces first (`ActivityFeed`, `BlueprintFields`,
`CollectionConfig`, `ComponentList`, `PageBlueprint` — one endpoint each;
`Search`/`SearchResults` — `api/search.php` already calls the model, the names
stay until the endpoint stops naming the class); then the 2–4-use names
(`File`, `FileUsage`, `QueryParser`, `Revision`, …). The ratchet makes any
order safe: a name with no mention left is refused by the dead-weight test
until alias and baseline line are deleted together.

## Progress (2026-12-10, fourth instalment — the five package-owned single-use names)

The instalment the paragraph above named: the five package-owned single-use
names exited through **model surfaces that absorb the call**. Unlike instalment
3's core-owned names — which endpoints could import legally once out of the
seam — a package class outside the seam is a rule-7 violation, so each endpoint
got a surface on a class it already holds:

| name | absorbing surface | the endpoint |
| --- | --- | --- |
| `BlueprintFields` | `Collection::saveBlueprint()` — the service's subject is a Collection | `api/blueprints/update.php` |
| `CollectionConfig` | `Collection::mergeConfig()` + `Collection::saveConfig()` — the two-step flow preserved (merge outside the try, save inside) | `api/collections/update.php` |
| `PageBlueprint` | the six blueprint members on Page: `rawBlueprintFields()`, `allowedBlueprintTypes()`, `validateBlueprintFields()`, `serializeSafeBlueprintFields()`, `saveBlueprintFields()`, `clearBlueprintCache()` | `api/pages/blueprint.php` |
| `ActivityFeed` | `Site::activities()` + `Site::stats()` — Site is the whole-tree facade (CONTENT_DIR is its directory) | `api/activity/index.php` |
| `ComponentList` | `Site::components()` | `api/components/index.php` |

The five classes stay in the content module — the absorption is the endpoint
side, not a move. **No new test classes**, deliberately: every one of the
twelve delegators is exercised through the real endpoint by
`ContentBundleEndpointsTest` — write paths included (`testPageBlueprintPostWritesAndReloads`,
`testBlueprintsUpdateWritesTheFieldsFile`,
`testCollectionsUpdateWritesAndPreservesTheBaseConfig` assert the files landed
on disk) — which is the existing wire net the row's subtask 3 names, and
instalment 3's precedent added no tests either.

**The docblock trap, measured:** the first rewire left the seam name
`BlueprintFields` alive — a docblock in `api/pages/blueprint.php` wrote
"…BlueprintFields()…" and `seamNameUses`'s `\bNAME\b` match counts prose
(instalment 3's Router lesson, in the other direction: a comment can keep an
alias alive with zero code users). The dead-weight test named four of five; the
fifth stayed green until the docblock was rewritten. Method names like
`rawBlueprintFields()` are safe — the word boundary refuses them — prose is not.

**Measured:** seam **36 → 31** — alias array and baseline lines removed
together, the pairing test refusing either half. Red-first: the five endpoints
rewired first → `testNoSeamNameIsDeadWeight` red naming all five ("aliased for
nobody"). Wire net: `ContentBundleEndpointsTest` 24 tests green through the
whole rewire — no byte of the wire moved. Mutations, each red before reverting:
M1 — an alias removed from `api/bootstrap.php` only → the pairing test red,
"stale in the baseline: Auth"; M2 — an endpoint reverted to naming
`PageBlueprint` → PHPStan red, `class.notFound` at the call site (the
runtime-500 failure mode the static gate now refuses); M3 — `Site::components()`
broken → `testComponentsListAnswersTheShape` red. Length ratchets corrected:
`page.php` 632 → 686 (the six members), `collection.php` 828 → 863 (the three);
`site.php` stays under the ceiling. Worktree-route probe: index/panel 200, all
five endpoints 401, no 500. Suite 2 267 / 6 985 / 11 skipped.

## Progress (2026-12-10, fifth instalment — the two search names)

The instalment the paragraph above named: `Search` and `SearchResults` left the
seam through the site surface. `api/search.php` was their last endpoint, and —
unlike instalment 4's five — `SearchResults` had no code user at all left: its
only mention was a dead `use` line, its result set flowing through
`Search::results()`'s return type untyped. So the absorption is two members on
Site, the whole-tree facade:

| name | absorbing surface | the endpoint |
| --- | --- | --- |
| `Search` | `Site::searchTerm()` (the empty-term probe) + `Site::search()` (the query run with the field filter and date range) | `api/search.php` |
| `SearchResults` | none needed — a dead `use` line was its only mention; the result set now flows through `Site::search()`'s return type | `api/search.php` |

The two classes stay in the content module. Site is where they land because
Site is the whole-system facade rooted at CONTENT_DIR — the same home instalment
4 gave `activities()`/`stats()`/`components()`.

**The wire net is the E2E suite, not a PHP endpoint test.** `api/search.php` has
no `ContentBundleEndpointsTest`-style child-process test; its wire is pinned by
`tests/e2e/specs/80-search-ui.spec.js`, which drives the endpoint directly —
empty-term 400, filter-only 400, and a real term's `total_hits`. That is the
behaviour diff this row's DoD names. A local characterisation of both delegators
ran against the scratch content tree before committing: the probe returns `''`
for an empty and for a filter-only query (the measured 400 order), and
`Site::search()` returns the `entry`/`score`/`collection` result shape the
endpoint's formatting loop reads, with the field filter, the date range and the
half-empty range (`''` → `null`) all live.

**The string-literal and title obstacles, measured.** `seamNameUses` counts raw
text, and two prose mentions of `Search` were not code: the error message
`'Search query is required.'` and the file title `gestalt - API Search`. Both
were reworded — the message to `'A search query is required.'` (matching the
field error it already carried, and untested at the message level: the E2E
asserts the 400 status and `success`, not the wording), the title to lower-case
`search`. The scanner is case-sensitive, so the `searchTerm`/`search` method
names and the lower-cased prose do not hold the name alive; `Searches` (in the
endpoint's opening line) never did — the word boundary refuses it.

**The dead `use` lines in bootstrap, the second face of the same rule.** Removing
the aliases exposed what instalment 2's precedent predicted: `api/bootstrap.php`
still carried `use gestalt\Search;` and `use gestalt\SearchResults;` — dead
imports of package classes, excused only while the seam excused the name.
`CoreBoundaryTest` refused them the moment the names left the seam
(`api/bootstrap.php -> gestalt\Search outside the alias seam`), exactly as it
refused EntryList/Field/PageList before. They went with the aliases. The other
package names still in the seam (`Revision`, `Site`, `TrashedEntry`, …) carry the
same dead `use` lines today and will lose them when their names do.

**Measured:** seam **31 → 29** — aliases and baseline lines removed together,
the pairing test refusing either half. Red-first: the endpoint rewired first →
`testNoSeamNameIsDeadWeight` red naming both ("aliased for nobody"). Mutations,
each red before reverting: M1 — an alias removed from `api/bootstrap.php` only →
the pairing test red, "stale in the baseline: Auth"; M2 — `use gestalt\Search;`
re-added to `api/search.php` → `CoreBoundaryTest` red, `api/search.php ->
gestalt\Search (module:content) outside the alias seam` (for a package class the
rule-7 net is the boundary test, not PHPStan — `Search` is a real class, so
there is no `class.notFound` to catch here). No length ratchet moved: `site.php`
is 341 lines, under the ceiling. Worktree-route probe: index/panel 200,
`api/search.php` 401, no 500. Suite unchanged 2 267 / 6 985 / 11 skipped.

**Next instalments, in the order the debt allows:** the 2–4-use names (`File`,
`FileUsage`, `QueryParser`, `Revision`, …). `File`/`FileUsage` are core-owned —
instalment 3's path applies (explicit `use` imports, legal under rule 7), and
their mentions need no rewording: a core class may be named outside the seam, so
`api/extensions/upload.php`'s "File upload error:" string literal is harmless
once `File` is out. `QueryParser` is package-owned and now has a single code
user (`api/entries/index.php` — this rewire removed its comment mentions from
`api/search.php`); `Revision` (three endpoints) is package-owned too. Both need
model surfaces first, as instalment 4 did.

## Progress (2026-12-10, sixth instalment — the two file names)

The instalment the paragraph above named: `File` and `FileUsage` left the seam
the **core-owned way** — instalment 3's path, explicit `use` imports in the
three endpoints that name them (`api/files/thumbnail.php` → `gestalt\File`,
`api/files/usage-index.php` and `api/files/usage.php` → `gestalt\FileUsage`),
legal under rule 7, which judges package classes only. No rewording was needed
anywhere (instalment 5 reworded two prose obstacles): a core class may be named
outside the seam, so `api/extensions/upload.php`'s "File upload error:" string
literal — the raw-text trap this row has met twice — is harmless once the name
is not a seam name. One dead line went with the aliases: `api/bootstrap.php`'s
`use gestalt\File;` had no code reference left (measured token-wise), and
`FileUsage` was never imported there at all — both names resolved purely
through the seam.

Red-first, the seam reader first: the two names removed from
`$gestaltApiAliases` alone → PHPStan red with **12 `class.notFound` errors** at
exactly the three endpoints ("Call to method exists() … thumbnailPath() on an
unknown class File", "Call to static method index() on an unknown class
FileUsage") and the pairing test red naming both stale baseline lines. The
imports went in before the lines came out: PHPStan green, then the two baseline
lines deleted with the instalment-6 record comment — pairing green, dead-weight
green, seam **27**. Two mutations red before reverting: `File` re-added to the
alias array without a baseline line → pairing "Added without a decision: File";
`use gestalt\FileUsage;` removed from `usage-index.php` → PHPStan
`class.notFound` at the call. No new tests: the endpoints have no PHP endpoint
tests (instalment 3's precedent — the net is PHPStan's resolution check, the
suite and the route probe), and no wire byte moved.

Worktree-route probe: index/panel 200, the three file endpoints +
`api/extensions/upload.php` 401, no 500. Suite unchanged 2 267 / 6 985 / 11
skipped; PHPStan clean; Jest 560.

**Next instalments, in the order the debt allows:** the package-owned 2–4-use
names. `QueryParser` has a single code user (`api/entries/index.php` —
instalment 5 removed its comment mentions from `api/search.php`); `Revision`
has three (`api/revisions/index.php`, `show.php`, `restore.php`). Both need
model surfaces first, as instalment 4 did — an explicit import is not an
option for a package class outside the seam (rule 7).

## Progress (2026-12-10, seventh instalment — the package-owned query and revision names)

The instalment the paragraph above named: `QueryParser` and `Revision` left the
seam through **model surfaces that absorb the call** — instalment 4's path, the
only one open to a package class (an explicit import would be a rule-7
violation).

**QueryParser** (one code user: `api/entries/index.php`'s query filter) →
`Collection::parseQuery()`. The query addresses the collection's entries, so
the parse rides on the surface that owns them; the grammar itself is
unchanged — `Search::fromQuery()` has used the same `QueryParser::parse()`
since instalment 2, and the endpoint keeps applying the parsed shape to its
entry list itself.

**Revision** (three endpoints, eight static calls) → the subjects that own
the revisions. The entry side's calls all took the `Collection` as their
first argument, so they landed on Collection: `resolveRevisionSlug()`,
`revisionHistory()`, `revision()`, `revisionCount()`, `saveRevision()`. The
page side landed on Page: static `revisionHistory()`/`revision()` for the
slug-shaped reads (the endpoints hold no Page instance there, and the 404
order — revision-not-found before page-not-found — is the measured wire and
is kept), and the instance `saveRevision(array $fields, …)` for the
restore's write (the endpoint holds the Page instance there; its
`slug()` is the request slug by construction — `$site->find($slug)`).
Every delegator is thin: same arguments, same return shapes, **no guard
added** — `Revision::save()`'s own guards are the `recordRevision()` pair's,
not the endpoints', and the endpoints never asked for them; `Entry::`/
`Page::recordRevision()` stay what they were (the save paths of the write
endpoints, exception-swallowing included).

**The prose traps** (instalment 5's lesson, eight mentions this time): five
comments reworded to lower-case "revision" (the scanner is case-sensitive),
two wire messages reworded — `"Revision version {$version} not found."` →
`"Version {$version} not found."` (show.php + restore.php) and
`'Revision could not be written back.'` → `'The revision could not be
written back.'` — no test asserts either message (checked against
`tests/api/` and the E2E specs; instalment 5's precedent: the wire shape is
the keys, not the copy). The dead `use gestalt\Revision;` line in
`api/bootstrap.php` went with the aliases — a package-class import excused
only by seam membership, the Search/SearchResults precedent; `QueryParser`
was never imported there.

**Red-first, the endpoints first:** rewired all four endpoints → zero
`\bRevision\b`/`\bQueryParser\b` mentions left under `api/` → the dead-weight
test red naming both "aliased for nobody", PHPStan red with
`method.notFound`/`staticMethod.notFound` at every new call site. Surfaces
in → PHPStan green. Aliases and the two baseline lines out together (seam
**25**) → pairing and dead-weight green, `CoreBoundaryTest` rule 7 green
(nothing names the retired classes). Two mutations red before reverting:
`QueryParser` re-added to the array without a baseline line → pairing "Added
without a decision: QueryParser"; `use gestalt\Revision;` re-added to
restore.php → rule 7 "outside the alias seam" (for a retired package class
the boundary test is the net, not PHPStan — instalment 5's M2 shape).

**Nets:** no new tests — the revisions endpoints have no PHP endpoint test
(instalment 3's precedent; `ContentBundleEndpointsTest` spawns the blueprint/
activity/components endpoints, not the revisions ones), so the net is
PHPStan's resolution check, the suite (`RevisionTest`/`QueryParserTest` pin
the classes the delegators call into), the route probe, and a local
characterisation of all nine delegators against scratch fixtures: **18/18
identical** (read shapes, version arithmetic, both write sides), recorded at
`/tmp/opencode/arch11-7-characterize.php`. Length ratchet corrected
(page.php 686 → 714, collection.php 863 → 913 — instalment 4's precedent).
Suite unchanged 2 267 / 6 985 / 11 skipped; PHPStan clean; Jest 560.
Worktree-route probe: index/panel 200, the four rewired endpoints 401, no
500.

**Next instalments, in the order the debt allows:** `BackupCleanup` —
measured this instalment, the last one-or-two-use name: core-owned
(`core/utils/backup-cleanup.php`) with a **single FQCN user**
(`api/update/apply.php:113` calls `\gestalt\BackupCleanup::cleanupBackups()`
— fully qualified, so the endpoint never needed the alias at all; the
mention is what the raw-text scanner counts). Its exit is the cheapest on
the row: delete the alias and the baseline line, no endpoint edit, no
rewording (a core class may be named outside the seam — instalment 6's
rule). After it, the seam carries only broad-use names (measured: Config,
Log, PathValidator, TrashedEntry at 4 files each; Cache, Validator at 5;
the rest at 7+) — retiring those is not instalment work but the endgame
the Notes name: "the alias mechanism itself is removed with its last
name", a feature-touch-sized effort per name with the ratchet keeping the
list honest until then.

## Progress (2026-12-10, eighth instalment — BackupCleanup, the cheapest exit)

The instalment the paragraph above named, and it needed no rewire at all:
`BackupCleanup` is core-owned and its single user —
`api/update/apply.php:113` — calls `\gestalt\BackupCleanup::cleanupBackups()`
**fully qualified**. The endpoint never resolved the name through the seam;
the raw-text mention is all the alias ever had (the dead-weight test's
"used" verdict for it was the mention itself). Core-owned, so nothing under
`api/` needed rewording (instalment 6's rule) and no endpoint was edited:
the alias left `$gestaltApiAliases` and the baseline line left with it —
seam **24**.

Red-first was the pairing mutation itself: the alias removed alone →
"stale in the baseline: BackupCleanup". With the line out: pairing,
dead-weight, rule 7 and the static-analysis gate green; PHPStan green —
the FQCN resolves through the autoloader without the seam entry, which is
the measurement that proves the endpoint never needed the alias. Suite
unchanged 2 267 / 6 985 / 11 skipped. Worktree-route probe:
`api/update/apply.php` 401, no 500.

**Next instalments:** the 2–4-use lineage is complete — no name under the
seam has fewer than four files mentioning it (measured after this
instalment, `grep -rl '\bNAME\b' api/` minus bootstrap:
ApiTokenManager, Config, Log, PathValidator, TrashedEntry at 4;
Cache, Validator at 5; Extension, ExtensionManager, Response at 7; the rest
at 9+ or broad by nature). What remains is the endgame the Notes name: "the
alias mechanism itself is removed with its last name" — a
feature-touch-sized effort per broad-use name, each one's own PR with the
ratchet keeping the list honest until then. The row stays 🟡 Partial
until the mechanism goes; until then every instalment is optional
ride-along work, and the ratchet makes forgetting impossible.

## Progress (2026-12-10, ninth instalment — the ride-along-complete names)

The endgame is not uniformly feature-touch-sized, and this instalment is
the measurement that corrects the paragraph above: **the ride-alongs had
already done most of the work.** Five names — ApiTokenManager, Cache,
Extension, Log, PathValidator — were measured file by file before the cut:
**every code reference to them in `api/` already carries its own explicit
`use gestalt\…;` import** (tokens/* ×4, locales/index.php, locales/{diff,
ui}.php), except PathValidator, whose four calls (`api/collections/
duplicate.php` ×2, `api/files/thumbnail.php` ×2) still rode the alias —
those two files gained the import lines, the only endpoint edits of the
instalment. The aliases were dead weight the prose was keeping alive:
Extension's seven mentions are all wire messages ('Extension not found.'),
Cache's are 'Cache-Control' header strings and one 'Cache cleared.'
message, Log's are file-header comments ("API Activity Log"). A core class
may be named outside the seam (instalment 6's rule), so no mention needed
rewording and **no wire message moved**.

**Red-first, the aliases removed alone:** pairing stale naming all five —
and PHPStan red with `class.notFound` at **exactly** the four PathValidator
sites and silent for the other four. That asymmetry is the measurement:
PathValidator's alias was still load-bearing, the other four were not, and
the analyser said so per name. With the two imports in and the five lines
out: seam **19**; pairing, dead-weight, rule 7, static-analysis gate,
suite (2 267 / 6 985 / 11) and PHPStan green. Two mutations red before
reverting: `Cache` re-added to the array without a baseline line → "Added
without a decision: Cache"; the PathValidator import removed from
thumbnail.php → 2× `class.notFound` (the load-bearing-import proof).
Probes: index/panel 200, the seven touched-or-affected endpoints 401, no
500. Jest 560.

**Config is deliberately NOT in this instalment.** It is aliased through
the separate `class_alias()` block in bootstrap (not the array) and pinned
by `testTheSeamReaderSeesTheSeparateConfigAliasNotJustTheArray` — a test
that asserts Config's presence in the live seam. Its exit needs that
mechanism test redesigned (a fixture-based non-vacuity proof of the
reader's literal branch, since after Config leaves no live literal alias
remains), which is honest work for its own PR.

**Next instalments:** Config (block + line + the reader-mechanism test
redesign), then the ride-along-measured mid names — Validator (5 files),
Response, ExtensionManager, Updater — each measured the same way first:
the count that matters is **code references without an import**, not file
mentions. The endgame record corrects itself instalment by instalment.

## Progress (2026-12-10, tenth instalment — Config, the last literal alias)

The instalment the paragraph above named first, and the shape instalment 9
predicted: the separate `class_alias()` block left bootstrap, the baseline
line left with it — seam **18**. Measured before the cut, as the mid names
must be: all three `Config::` references in `api/` (`entries/create.php`,
`entries/index.php`, `search.php`) already carry `use gestalt\Config;` —
the block was dead weight the way instalment 9's four were, and PHPStan
said so by **staying silent with the block removed alone**. `site.php`'s
"API Site Config" header is prose; a core class may be named outside the
seam (instalment 6's rule), so it stays and **no wire message moved**.

**The reader-mechanism test moves with the name.**
`testTheSeamReaderSeesTheSeparateConfigAliasNotJustTheArray` asserted
Config's presence in the *live* seam — a test that cannot survive the
retirement it was witnessing. It becomes
`testTheSeamReaderSeesLiteralClassAliasNamesNotJustTheArray`: the literal
`class_alias()` branch of the seam reader is the mechanism worth pinning
(a future separate alias must not be invisible to one of the two readers),
and after Config no live witness exists — so the proof moves to a fixture
(the 0014/0016 shape the file already uses): a scratch declaration with
one array name and one literal alias, both must come back.
`CoreBoundaryTest::aliasSeam()` gained the optional `$path` seam for it —
the `seamNameUses()` pattern, default unchanged.

**Red-first, the block removed alone:** pairing stale naming Config; the
pinned test red, *"Failed asserting that an array contains 'Config'"* —
the test naming its own retirement; PHPStan silent (the measurement above).
With the line out and the test redesigned: pairing, dead-weight, rule 7,
static-analysis gate (the two readers still agree — both lost Config
together) and the suite green (**2 267 / 6 986 / 11** — one assertion
more, the redesigned test's second `assertContains`). Two mutations red
before reverting: the literal `class_alias('gestalt\Config', 'Config')`
re-added without a baseline line → pairing *"Added without a decision:
Config"* (the literal branch is still load-bearing, not vestigial); the
reader's literal branch disabled → the redesigned test red, *"the literal
class_alias branch must be seen"* (the fixture test is non-vacuous — it
bites when the mechanism breaks). Probe: index/panel 200, the three
Config endpoints + `site.php` 401, no 500. Jest 560.

**Next instalments:** the ride-along-measured mid names — Validator (5
files / 5 code refs), Response (7 / 13), ExtensionManager (7 / 8), Updater
(9 / 9) — each measured the same way first: the count that matters is
**code references without an import**, not file mentions. Then the
package-owned names need model surfaces (instalment 7's path): TrashedEntry
(4 files), Page, Entry, Site, Collection, Content (80 files mention it,
**1** code ref — measure the 79 mentions before believing the count),
Locale, Events. The endgame record keeps correcting itself instalment by
instalment; the ratchet keeps the list honest between them.

## Progress (2026-12-10, eleventh instalment — the measured mid names)

The mid names measured the way instalment 9 taught — the count that
matters is **code references without an import**, not file mentions — and
the measurement split them cleanly:

- **Response** (7 files, 13 code refs) and **ExtensionManager** (7 files,
  8 refs): **every code reference already carries its own import** —
  pure dead-weight exits, zero endpoint edits. PHPStan said so by staying
  silent with the entries removed alone.
- **Validator** (5 files, 5 `new Validator(` sites): only
  `entries/create.php` had the import; `collections/create.php`,
  `entries/update.php`, `pages/create.php` and `login.php` gained it —
  the chained calls (`fails()`, `toJsonResponse()`) resolve through the
  same import.

Seam **15**. Red-first, the three entries removed alone: pairing stale
naming all three; PHPStan red with **12** `class.notFound` — every one
Validator (4 instantiation sites + 8 chained method calls), none
Response/ExtensionManager. The asymmetry is the per-name measurement
again: two names were dead weight, one was load-bearing, and the analyser
said so per name. With the imports in and the lines out: pairing,
dead-weight, rule 7, static-analysis gate, suite (**2 267 / 6 986 / 11**
unchanged) and PHPStan green. Two mutations red before reverting:
`Response` re-added without a baseline line → "Added without a decision:
Response"; the Validator import removed from login.php → 3×
`class.notFound` at its sites (the load-bearing-import proof). Probe:
index/panel 200, the six touched-or-affected endpoints 401 — plus
`login.php` **405** (POST-only endpoint, GET refused at the transport
layer; the shape a GET probe of a mutating endpoint always shows), no
500. Jest 560.

**Updater is deliberately NOT here** — measured in the same pass: 8 of
its 9 files still ride the alias (`Updater::instance()` bare in
`update/{apply,check,download,info,log,rollback,schedule}.php` +
`login.php`; only `site.php` imported it). It takes its own instalment as
the update/* family — eight import lines in one coherent sweep. After
it, what remains is the package-owned remainder, which needs model
surfaces (instalment 7's path), not imports: TrashedEntry, Page, Entry,
Site, Collection, Content, Locale, Events — and Content's 80 mentions
with **1** code ref say the prose measurement comes first there too.

## Progress (2026-12-10, twelfth instalment — Updater, the update/* family)

The instalment instalment 11 named and deferred, measured in the same
pass: all nine `Updater` references in `api/` are the same bare static
call (`Updater::instance()`), eight of them riding the alias — the seven
`update/*` endpoints plus `login.php`; only `site.php` had imported it.
The eight files gained `use gestalt\Updater;`; **no call site changed,
no wire message moved**. Seam **14**.

Red-first, the entry removed alone: pairing stale naming Updater;
PHPStan red with **exactly 8** `class.notFound` — the eight
instantiation sites, none elsewhere. The count is the measurement: the
alias was load-bearing for exactly the eight files the import sweep
covered. With the imports in and the line out: pairing, dead-weight,
rule 7, static-analysis gate, suite (**2 267 / 6 986 / 11** unchanged)
and PHPStan green. Two mutations red before reverting: `Updater`
re-added without a baseline line → "Added without a decision: Updater";
the import removed from `apply.php` → 1× `class.notFound` at its site.
Probe: index/panel 200, the seven update endpoints + `site.php` 401 —
including `schedule.php`, the dead endpoint QUALITY-04 resurrected —
`login.php` 405 (POST-only), no 500. Jest 560.

**Next instalments — the remainder splits in two.** What is left in the
seam (14 names) divides by ownership, and the ownership decides the
exit. The **package-owned** six — TrashedEntry, Page, Entry, Site,
Collection, Content — have the import path closed by rule 7: their exits
are model surfaces (instalment 7's path), and the measurement that plans
them is **code references without a model-surface absorber**, not file
mentions — Content's 80 mentions with **1** code ref are the proof that
the raw-text count overstates the debt. TrashedEntry (4 files, 7 code
refs) is the first candidate. The **core-owned** eight — Auth, Csrf,
Events, JsonResponse, Locale, RateLimiter, Request, Sanitizer — may take
the import path (instalments 3/6/9/11 proved it), but they are the
endgame scale the Notes name: Auth alone carries 141 references across
79 files, and each is its own PR. The mechanism leaves with its last
name; the ratchet keeps the list honest until then.

## Progress (2026-12-10, thirteenth instalment — TrashedEntry, the first package-owned exit)

The instalment the paragraphs above named first, and the first
package-owned exit — instalment 7's path, model surfaces that absorb the
call. Measured before the cut: the four `api/trash/` endpoints carried
**six bare code references** — `index.php` three (the aggregate
`getAllTrashed()`, an `instanceof` guard, a `find()` fallback inside the
dead branch), `show.php`/`delete.php`/`restore.php` one each (the
per-collection scan-and-match loop) — plus four prose mentions the
rewire took with them.

| name | absorbing surface | the endpoints |
| --- | --- | --- |
| `TrashedEntry` | `Collection::allTrashed()` (the unscoped sibling of `trashed()`) + `Collection::findTrashed()` (the slug match the loops carried inline) | `api/trash/{index,show,delete,restore}.php` |

The slug lookup mirrors what the endpoints did inline: match `slug()`,
not filename — trashed entries keep their original filename, and the
date prefix the trash listing strips is the identity the trash UI
addresses (`tests/e2e/specs/30-entries.spec.js` pins it). `index.php`'s
dead `instanceof` branch went with the rewire: both sources yield
trashed entries only (the batch-1 proof, there too), and the fallback
shape it built matched `toArray()` key for key — no wire byte moved.

The two members are new, so they are pinned first: `CollectionTrashedTest`
(3 tests) red before the surfaces existed — the aggregate spans
collections and keeps the most-recent-first sort; the lookup matches the
slug, not the filename, and never crosses collections. **Two fixture
lessons measured while writing it:** every `TrashedEntry` construction
runs `pruneExpiredTrash()` (30-day retention), so an older fixture is
deleted from under the scan reading it — the fixtures carry recent
timestamps; and a leftover `CONTENT_DIR/trash` shows up in
`Page::contentDirectories()`, shifting `ContentDirectoryListingTest`'s
per-entry assertions (measured +2) — the tearDown removes the trash base
when it became empty.

Red-first, the endpoints first: the four rewired → zero `\bTrashedEntry\b`
mentions left under `api/` → the dead-weight test red, "aliased for
nobody: TrashedEntry". Alias, dead `use gestalt\TrashedEntry;` line and
baseline line out together: seam **13** — pairing, dead-weight, rule 7,
static-analysis gate green. Two mutations red before reverting:
`TrashedEntry` re-added to the array without a baseline line → "Added
without a decision: TrashedEntry"; `use gestalt\TrashedEntry;` re-added
to `delete.php` → rule 7 red, `api/trash/delete.php ->
gestalt\TrashedEntry (module:content) outside the alias seam` (for a
retired package class the boundary test is the net, not PHPStan —
instalment 5/7's M2 shape).

**Nets:** `CollectionTrashedTest` is the only new test, and it is the
characterisation of both members (instalment 4's "no new test classes"
precedent covers delegators to exercised ones, not new members). The
endpoints' wire net is the panel E2E — the trash specs in
`30-entries.spec.js` drive the trash screen against these endpoints.
Length ratchet corrected: `collection.php` 913 → 943 (instalment 4/7's
precedent). Suite **2270 / 6996 / 11** (+3 tests, +10 assertions);
PHPStan clean; Jest 560. Worktree-route probe: index/panel 200, the four
trash endpoints 401, no 500.

**Next instalments — the package-owned five, then the core-owned
eight.** What remains (13 names) divides by ownership as instalment 12
measured: **Page, Entry, Site, Collection, Content** need model surfaces
(this instalment's path) — and Content's 80 mentions with **1** code ref
say the prose measurement comes first there too. **Auth, Csrf, Events,
JsonResponse, Locale, RateLimiter, Request, Sanitizer** may take the
import path (instalments 3/6/9/11/12 proved it), endgame-scale, each its
own PR.

## Progress (2026-12-10, fourteenth instalment — Content, the measurement the row flagged)

The instalment instalment 13's next list named with its warning: "Content's
80 mentions with **1** code ref say the prose measurement comes first
there too." Measured, the 87 raw lines across 80 files split: **86 are
`Content-Type` header strings** — wire, not rephraseable — and **one is a
comment** (`api/pages/update.php:127`, accurate documentation of
`Content::save()`). Zero code references, measured three ways: no
`Content::` call, no `new Content`, no `instanceof Content`, no FQCN, no
`use` in any endpoint.

The shape this forces is one the ratchet has not met before: the
dead-weight path **can never fire** for this name — the raw-text reader
counts the headers, so the alias is never "aliased for nobody" while the
wire spells a header. The exit is therefore the direct one, instalment
8's shape: alias, dead `use gestalt\Content;` line (bootstrap `:9`) and
baseline line out together. The comment stays — rule 7 is token-based,
PHPStan is silent on comments, and naming `Content::save()` in a comment
is accurate documentation of a class that remains in the content module.

Red-first, the entry removed alone: pairing stale naming Content — and
PHPStan **silent**, the measurement instalment 9 taught: no bare
reference exists that could answer `class.notFound`, so no endpoint ever
resolved the name. With the line out: pairing, dead-weight, rule 7,
static-analysis gate green; suite unchanged **2270 / 6996 / 11**; PHPStan
clean; Jest 560. Two mutations red before reverting: `Content` re-added
to the array without a baseline line → "Added without a decision:
Content"; `use gestalt\Content;` re-added to `pages/update.php` → rule 7
red, `api/pages/update.php -> gestalt\Content (module:content) outside
the alias seam` (the bare-reference face of the same mutation is
PHPStan's: a planted `Content::exists()` answered `class.notFound` — the
runtime-500 failure mode the static gate now refuses). Probe: index/panel
200, three endpoints 401, no 500.

**Next instalments — the package-owned four, then the core-owned
eight.** Seam **12**: the planning pass's rough count (comments and
strings excluded by grep, not by tokens — each name still measures
first, instalment 9's way): Page ~12 code refs (11 files), Entry ~5 (13),
Site ~26 (15), Collection ~45 (25). Entry is the smallest next exit;
Collection is the absorber itself, its exit the deepest. Auth, Csrf,
Events, JsonResponse, Locale, RateLimiter, Request, Sanitizer may take
the import path, endgame-scale, each its own PR.

## Progress (2026-12-10, fifteenth instalment — Entry, and the case-sensitivity blind spot)

The instalment the paragraph above named smallest — and the one whose
measurement changed shape mid-instalment. Two faces:

**The dead endpoint imports.** Five endpoint files carried
`use gestalt\Entry;` with zero capitalized-code use —
`entries/{delete,duplicate,index}`, `locales/translations`,
`revisions/restore` — imports excused only by seam membership
(instalment 5's dead-use-line rule, the endpoint face of it). The
instant the entry was removed alone, rule 7 named all six files
(bootstrap included): the violations were load-bearing the whole time,
hidden by the seam. All six use lines went with the alias and the
baseline line.

**The lowercase reference — the blind spot.** PHPStan was **not**
silent with the entry removed alone: it reported `class.notFound` at
`api/revisions/restore.php:173/193`. The one real code reference was
spelled **lowercase** — `$e instanceof entry` — invisible to the
case-sensitive seam reader, to rule 7's token scan and to every grep
that matched `Entry`. At runtime PHP class names are case-insensitive:
the alias resolved `entry` all along, and once the alias was gone the
instanceof would answer false — a silent 404 regression (`entry not
found.` on a restore that should succeed), the exact "runtime failure
the static gates cannot see" class the Notes name — caught here by the
one tool whose resolution is case-insensitive.

The loop moved to the list's own `findBySlug()` — the same match
(instanceof plus slug equality, first match, null when absent), pinned
by `ContentProviderShapeTest` and `RouterCollectionTemplateTest` — and
the endpoint names no class. No new test: no new member, and the
surface is contract-pinned (instalment 4's precedent). The 30 remaining
raw mentions are comments and wire messages ('Entry not found.') — raw
text, none resolving the class; they stay (rule 7 is token-based, the
analyser reads code, not prose).

Red-first, the entry removed alone: pairing stale naming Entry + rule 7
red naming the six files + PHPStan `class.notFound` at the lowercase
sites. With the use lines out, the loop on `findBySlug()`, and the
baseline line out: seam **11** — pairing, dead-weight, rule 7,
static-analysis gate green; suite unchanged **2270 / 6996 / 11**;
PHPStan clean; Jest 560. Two mutations red before reverting: `Entry`
re-added to the array without a baseline line → "Added without a
decision: Entry"; `use gestalt\Entry;` re-added to `delete.php` → rule 7
red, `api/entries/delete.php -> gestalt\Entry (module:content) outside
the alias seam`. Probe: index/panel 200, the five endpoint files 401,
no 500.

**Next instalments — the package-owned three, then the core-owned
eight.** Seam **11**: Page, Site, Collection need model surfaces or the
endpoint wave's own decision — and this instalment adds the measurement
order they take first: **case-insensitive** code-reference scans
(`entry::`, `instanceof entry`, the lowercase shapes), because the
case-sensitive tools are blind to them. Collection is the absorber
itself, its exit the deepest. Auth, Csrf, Events, JsonResponse, Locale,
RateLimiter, Request, Sanitizer may take the import path, endgame-scale,
each its own PR.

## Progress (2026-12-10, sixteenth instalment — Events, the first core-owned exit)

The plan had said "the package-owned three, then the core-owned eight"
— the measurement reordered it. The three package-owned names were
measured surface-by-surface before the cut, and none of them is cheap:
Page's ten code references need four model surfaces (a locale-reload
instance method, a create factory, blueprint-validation instance
delegators, a page-revision read absorber — its three statics delegate
to `Revision` with no seam-visible caller left); Site and Collection
each carry the instance-provisioning question — every endpoint writes
`new Site()` / `new Collection($name)`, and once the name leaves the
seam no endpoint may write it again, so the absorber has to be a class
the endpoints may still name. That is design work, and it gets its own
instalments.

Events is the cheapest verified exit, and it takes the import path —
instalments 3/6/9/11/12's route, the one rule 7 leaves open for a
core-owned name. Measured before the cut, instalment 15's way including
the case-insensitive scan (clean): 14 files mention `Events`, 16 code
references — every one an `Events::dispatch()` — and **four already
carried `use gestalt\Events;`** (entries/{create,delete,duplicate},
revisions/restore): imports the seam had excused but never required,
ride-along-complete the way instalment 9's five were. The other ten
files' references rode the alias; each gained the import line, no call
site changed, no wire message moved.

Bootstrap's own `use gestalt\Events;` stays: dead in that file — as
Cache's, Validator's, Updater's and the rest are, instalments 9/11/12
left them and no gate reads dead imports — and legal under rule 7
regardless, since rule 7 judges package classes only.

Red-first, the entry removed alone: pairing stale naming Events +
PHPStan red with **exactly 11 class.notFound** — the ten alias-riding
files (pages/delete carries two dispatch calls), **silent for the four
already-imported ones**: the per-name measurement instalment 9 taught,
proving four were ride-along-complete. With the imports in and the line
out: seam **10** — pairing, dead-weight, rule 7, static-analysis gate
green; suite unchanged **2270 / 6996 / 11**; PHPStan clean; Jest 560.
Two mutations red before reverting: `Events` re-added to the array
without a baseline line → *"Added without a decision: Events"*; the
import removed from `login.php` → 1× class.notFound. Mechanics note for
the second mutation: reverting it with `git checkout <file>` restores
HEAD, which for a file the instalment itself edited also wipes that
edit — restore the line, not the file. Probe: index/panel 200,
login.php 405 (POST-only), logout.php 403, six endpoints 401, no 500.

**Next instalments — the core-owned seven, cheapest first; the
package-owned three await the surface decision.** Seam **10**: Auth,
Csrf, JsonResponse, Locale, RateLimiter, Request, Sanitizer may take
the import path — Events' pattern, each its own PR, measured
file-by-file first (Locale's 16-file raw count is the smallest, but the
count is raw text; instalment 9's way measures code references and
already-imported files before any cut). Page, Site, Collection need the
surface design above — Page's four surfaces are the measured shortest
path, Site and Collection the instance-provisioning question first.

## Progress (2026-12-10, seventeenth instalment — Locale, and the guard that pointed at it)

The measurement instalment 16 announced, and the cheapest exit the row
has had: Locale is a pure dead-weight name. 16 files mention it and
the alias served nobody — FIFTEEN already carried `use gestalt\Locale;`
(collections/{index,show}, entries/{create,index,show,translate,update},
locales/{translations,ui}, pages/{bulk-translate,delete,index,show,
translate,update}), and the sixteenth, `locales/index.php`, spells its
three calls fully qualified — `\gestalt\Locale::init()`,
`\gestalt\Locale::detect()` — instalment 8's BackupCleanup shape: the
FQCN resolves through the autoloader, the alias was never in the path.
Zero endpoint edits. Bootstrap's own dead `use gestalt\Locale;` stays
(instalment 16's precedent).

Red-first, the entry removed alone: pairing stale naming Locale,
PHPStan silent — and the suite surfaced a third face the row had not
met: `ApiGlobalAliasTest` went red naming its own retirement. Its live
witness WAS Locale — the one seam name colliding with an extension
class (ext-intl ships the global `Locale`, bootstrap's `class_alias`
is skipped, and a bare call lands on the internal class: the
2026-09-15 E2E failure that file exists for). With the witness gone the
guard could no longer claim it proved anything, so the proof moved to
a fixture instalment 10's way: `collidingAliases()` gained the optional
`$path` seam, and
`testTheCollisionGuardBitesOnACollidingFixtureName` pins the mechanism
on a scratch seam naming Locale — collision found, bare call flagged,
import and FQCN accepted. The live guard stays pointed at the live
tree: a colliding name re-entering the seam is refused there.

The mutation told the collision story: with the name out of the seam,
removing `collections/index.php`'s import does NOT produce
`class.notFound` — ext-intl resolves the bare global name, and PHPStan
says `staticMethod.notFound` (the wrong class answers; `Locale::isAvailable()`
does not exist on it). The method layer is the net for this shape, and
the file's other test, `testUnqualifiedCoreClassCallsAreAliasedOrImported`,
is the second: a bare core-class call neither aliased nor imported
fails it, seam retired or not.

Suite **2271 / 6985 / 11** (+1 test — the fixture test; 11 assertions
fewer — the per-file live-witness asserts became 4 fixture asserts);
PHPStan clean; Jest 560; probe: locales/index.php (the FQCN file) and
four imported endpoints 401, no 500. Two mutations red: pairing
"Added without a decision: Locale"; import removed → `staticMethod.notFound`.

**Next instalments — the core-owned six, cheapest first; the
package-owned three await the surface decision.** Seam **9**: Auth,
Csrf, JsonResponse, RateLimiter, Request, Sanitizer take the import
path, each its own PR, measured file-by-file first — measured in this
instalment's planning pass, the endpoint edits each name still needs:
JsonResponse 16 files, Sanitizer 21, RateLimiter 23, Csrf 28, Request
32, Auth 41 (files without an import yet). Page, Site, Collection need
the surface design — Page's four surfaces are the measured shortest
path, Site and Collection the instance-provisioning question first.

## Progress (2026-12-10, eighteenth instalment — JsonResponse)

The cheapest of the remaining core-owned names as the planning pass
measured it, and instalment 16's import path applied unchanged. 29
files mention `JsonResponse`, 22 bare `JsonResponse::` sites sat in
sixteen alias-riding files — collections/{create,delete,duplicate},
entries/{bulk-translate,translate,update}, login, pages/{bulk-translate,
create,delete,translate,update}, trash/{delete,index,restore},
users/change-password — and thirteen already carried the import
(blueprints/update, collections/update, entries/{create,delete,
duplicate}, files/{delete,upload}, pages/blueprint, search, tokens/
{create,index,revoke,rotate}). Each of the sixteen gained
`use gestalt\JsonResponse;`; no call site changed, no wire message
moved. Case-insensitive scan (instalment 15's way): clean. Bootstrap's
own dead `use gestalt\JsonResponse;` stays (instalment 16's
precedent).

Red-first, the entry removed alone: pairing stale naming JsonResponse +
PHPStan red with **exactly 22 class.notFound** in exactly those sixteen
files — pages/create carries five sites, users/change-password three,
the rest one each — silent for the thirteen imported ones: the
per-name measurement. With the imports in and the line out: seam **8**
— pairing, dead-weight, rule 7, static-analysis gate green; suite
unchanged **2271 / 6985 / 11**; PHPStan clean; Jest 560. Two mutations
red before reverting: `JsonResponse` re-added to the array without a
baseline line → "Added without a decision: JsonResponse"; the import
removed from `trash/index.php` → class.notFound. Probe: index/panel
200, login 405, five of the touched endpoints 401, no 500.

**Next instalments — the core-owned five, cheapest first; the
package-owned three await the surface decision.** Seam **8**: Sanitizer
(21 files without an import), RateLimiter (23), Csrf (28), Request
(32), Auth (41) take the import path, each its own PR, measured
file-by-file first. Page, Site, Collection need the surface design —
Page's four surfaces are the measured shortest path, Site and
Collection the instance-provisioning question first.

## Progress (2026-12-10, nineteenth instalment — Sanitizer, and the
analyser as the measurement)

The import path, broad — and the instalment that turns instalment 14's
raw-text lesson into the rule: **the analyser counts, grep does not.**
The grep pass over `api/` said 21 files / 61 references; PHPStan with
the entry removed alone said **20 files / exactly 60 `class.notFound`**
— the difference was ONE comment (`tokens/create.php`, the QUALITY-35
note "this line used to be `trim(Sanitizer::string($name, 128))`"):
grep reads raw text, the analyser reads code. The twenty alias-riding
files — collections/{create,delete,duplicate}, entries/{bulk-translate,
show,translate,update}, login, pages/{bulk-translate,create,delete,
show,translate,update}, revisions/{index,show}, trash/{delete,index,
restore,show} — each gained `use gestalt\Sanitizer;`; a further
twenty-one already carried the import; the comment stays.

Red-first, the entry removed alone: pairing stale naming Sanitizer +
PHPStan red with exactly those 60 sites, silent for the imported
twenty-one. With the imports in and the line out: seam **7** —
pairing, dead-weight, rule 7, static-analysis gate green; suite
unchanged **2271 / 6985 / 11**; PHPStan clean. Two mutations red
before reverting: `Sanitizer` re-added without a baseline line →
"Added without a decision: Sanitizer"; the import removed from
`revisions/show.php` → 2× class.notFound. Probe: index/panel 200,
five show-endpoints 401, no 500.

**Next instalments — the core-owned four, cheapest first; the
package-owned three await the surface decision.** Seam **7**:
RateLimiter (23 files without an import), Csrf (28), Request (32),
Auth (41) take the import path, each its own PR, measured by the
analyser not by grep. Page, Site, Collection need the surface design —
Page's four surfaces are the measured shortest path, Site and
Collection the instance-provisioning question first.

## Progress (2026-12-10, twentieth instalment — RateLimiter)

The import path again; this time the analyser count and the grep count
agreed — 23 alias-riding files, exactly 25 `RateLimiter::` sites:
collections/{create,delete}, entries/{bulk-translate,translate,update},
extensions/{activate,deactivate,settings,show,user-state}, login,
pages/{bulk-translate,create,delete,translate,update}, rate-limit-stats,
trash/{delete,restore}, update/{apply,check,download,rollback}. The
extensions/* and update/* families enter the touched set — the
rate-limit guard reaches every write surface, not just content. Each
file gained `use gestalt\RateLimiter;`; no call site changed, no wire
message moved. Case-insensitive scan clean.

One first for the ratchet: bootstrap's own `use gestalt\RateLimiter;`
is **alive** — its global rate-limit block calls `RateLimiter::check/
applyHeaders/handleExceeded` — the first exited name whose bootstrap
import is load-bearing rather than dead weight; it stays either way,
legal under rule 7.

Red-first, the entry removed alone: pairing stale naming RateLimiter +
PHPStan red with exactly those 25 class.notFound, silent for the
imported files. With the imports in and the line out: seam **6** —
pairing, dead-weight, rule 7, static-analysis gate green; suite
unchanged **2271 / 6985 / 11**; PHPStan clean. Two mutations red before
reverting: `RateLimiter` re-added without a baseline line → "Added
without a decision: RateLimiter"; the import removed from
`update/check.php` → 1× class.notFound. Probe: index/panel 200, login
405, rate-limit-stats/update-check/extension-show/trash-restore 401,
no 500.

**Next instalments — the core-owned three, then the package-owned
three await the surface decision.** Seam **6**: Csrf (28 files without
an import), Request (32), Auth (41) take the import path, cheapest
first, each its own PR. Page, Site, Collection need the surface
design — Page's four surfaces are the measured shortest path, Site and
Collection the instance-provisioning question first.

## Progress (2026-12-10, twenty-first instalment — Csrf)

The import path with instalment 19's rule applied at once: the grep
pass said 28 files / 28 refs, the analyser with the entry removed
alone said **twenty-seven files with exactly 27 bare `Csrf::`
sites** — one grep hit was prose, the analyser is the measurement.
The twenty-seven — cache, csrf-token, collections/{create,delete,
duplicate}, entries/{bulk-translate,translate,update}, extensions/
{activate,deactivate,settings,user-state}, login, logout, pages/
{bulk-translate,create,delete,translate,update}, trash/{delete,
restore}, update/{apply,check,download,rollback,schedule},
users/change-password — each gained `use gestalt\Csrf;`. The whole
update/* family now carries the gate import — every mutation endpoint
reads as a mutation endpoint. Case-insensitive scan clean;
bootstrap's own dead `use gestalt\Csrf;` stays (instalment 16's
precedent).

Red-first, the entry removed alone: pairing stale naming Csrf +
PHPStan red with exactly those 27 class.notFound. With the imports in
and the line out: seam **5** — pairing, dead-weight, rule 7,
static-analysis gate green; suite unchanged **2271 / 6985 / 11**;
PHPStan clean. Two mutations red before reverting: `Csrf` re-added
without a baseline line → "Added without a decision: Csrf"; the import
removed from `update/schedule.php` → 1× class.notFound. Probe:
index/panel 200, csrf-token.php 200 (the public token endpoint — by
design, no 500), logout 403 (CSRF on GET), cache/update-schedule/
extension-activate 401.

**Next instalments — the core-owned two, then the package-owned
three await the surface decision.** Seam **5**: Request (32 files
without an import) and Auth (41) take the import path, cheapest
first, each its own PR. Page, Site, Collection need the surface
design — Page's four surfaces are the measured shortest path, Site and
Collection the instance-provisioning question first.

## Progress (2026-12-10, twenty-second instalment — Request)

The largest exit so far, and analyser and grep agreed again — the
analyser named **thirty-two alias-riding files with exactly 32 bare
`Request::` sites**: cache, collections/{create,delete,duplicate},
entries/{bulk-translate,show,translate,update}, extensions/{activate,
deactivate,settings,show,user-state}, files/thumbnail, login,
pages/{bulk-translate,create,delete,show,translate,update},
revisions/{index,show}, trash/{delete,index,restore,show},
update/{apply,check,download,rollback}, users/change-password. Each
gained `use gestalt\Request;`; no call site changed, no wire message
moved. Case-insensitive scan clean.

Bootstrap's own `use gestalt\Request;` is **dead weight** — grepping
bootstrap for `Request::` answers zero: it reads the superglobals
directly, only `Auth::blocksRequestForPendingPasswordChange` mentions
the word — and it stays (instalment 16's precedent).

Red-first, the entry removed alone: pairing stale naming Request +
PHPStan red with exactly those 32 class.notFound, silent for the
imported files. With the imports in and the line out: seam **4** —
pairing, dead-weight, rule 7, static-analysis gate green; suite
unchanged **2271 / 6985 / 11**; PHPStan clean; Jest 560. Two
mutations red before reverting: `Request` re-added without a baseline
line → "Added without a decision: Request"; the import removed from
`trash/show.php` → 1× class.notFound. Probe: index/panel 200, cache,
trash-show, files-thumbnail, revisions-index, extension-show all 401,
no 500.

**Next instalments — Auth alone on the import path, then the
package-owned three await the surface decision.** Seam **4**: Auth
(41 files without an import) takes the import path, its own PR,
counted by the analyser. Page, Site, Collection need the surface
design — Page's four surfaces are the measured shortest path, Site
and Collection the instance-provisioning question first.

## Progress (2026-12-11, twenty-third instalment — Auth)

The last core-owned name and the largest of them all: the analyser
named **41 alias-riding files with exactly 71 bare `Auth::` sites**
— analyser and grep agree. cache, collections/{create,delete,
duplicate}, entries/{bulk-translate,show,translate,update},
extensions/{activate,deactivate,settings,show,user-state}, files/
{thumbnail,usage,usage-index}, login, logout, pages/{bulk-translate,
create,delete,show,translate,update}, rate-limit-stats, revisions/
{index,show}, trash/{delete,index,restore,show}, update/{apply,
check,download,info,log,rollback,schedule}, users/{change-password,
index,me} — each gained `use gestalt\Auth;`, alphabetically first in
every use block. files/{usage,usage-index}, update/{info,log} and
users/{index,me} enter the touched set — first sightings of those
endpoints on this road. The auth guard now reads as a guard in every
endpoint file. Case-insensitive scan clean.

Bootstrap's own `use gestalt\Auth;` is **alive** — its boot sequence
calls `Auth::startSession/needsPasswordChange/
blocksRequestForPendingPasswordChange` — instalment 20's kind, not
instalment 22's; it stays either way, legal under rule 7.

Red-first, the entry removed alone: pairing stale naming Auth +
PHPStan red with exactly those 71 class.notFound, silent for the
imported files. With the imports in and the line out: seam **3** —
pairing, dead-weight, rule 7, static-analysis gate green; suite
unchanged **2271 / 6985 / 11**; PHPStan clean; Jest 560. Two
mutations red before reverting: `Auth` re-added without a baseline
line → "Added without a decision: Auth"; the import removed from
`users/me.php` → 2× class.notFound. Probe: index/panel 200, login
405, users-me, users-index, files-usage, update-info, update-log
all 401, no 500.

**Next instalments — only the package-owned three remain, and they
await the surface decision.** Seam **3**: Page, Site, Collection.
Page's four surfaces (locale-reload instance method, create factory,
blueprint instance delegators to PageBlueprint, page-revision read
absorber) are the measured shortest path; Site and Collection carry
the instance-provisioning question — every endpoint writes
`new Site()`/`new Collection()`, so their exit is a design act, not
an import sweep. The import-path era is over: with Auth gone, no
core-owned name is left in the seam.

## Progress (2026-12-11, twenty-fourth instalment — Page, the model-surface path)

The second package-owned exit (instalment 13's kind) and the bigger
one: **eleven endpoint sites in seven files**, absorbed by four
surfaces, every member pinned by tests before it existed —
`PageLocaleAndBlueprintSurfaceTest` + `SitePageSurfaceTest`, 8
tests, red-first in a shape worth recording: `Page::__call` is the
field-accessor magic and `Site extends Page`, so an undefined method
**answers a string instead of erroring** — the red was wrong values,
not missing methods.

| name | absorbing surface | the endpoints |
| --- | --- | --- |
| `Page` | `allowedBlueprintTypes`/`validateBlueprintFields`/`serializeSafeBlueprintFields` **converted static → instance** (the endpoint already held the page and already called `saveBlueprintFields()` by instance — the file's own docblock named all six members in instance shape; the statics had no other user, measured); `withLocale` (identity in, new locale, fresh content file, original untouched — `Site::loadPageWithLocale` had carried this construction privately all along); `Site::pageRevisionHistory`/`pageRevision` (riding **Site**, not Page: they answer from the revision store whether or not the page directory exists — the slug-keyed semantics instalment 7 recorded travels with the bodies); `Site::newPage` (create.php's factory — the endpoint owns gate, input and directory, the model owns the object) | `api/pages/{blueprint,create,show,update}.php`, `api/revisions/{index,show,restore}.php` |

Wire messages byte-identical. The raw `Page` mentions that remain
under `api/` are wire strings and prose — rule 7 reads code, and
`seamNameUses` counting raw text is why dead-weight stayed quiet
through the rewire: the removal is this instalment's decision, not
the reader's, and the pairing + rule-7 gates verify it.

One correction the gates forced, recorded against the instalment-16
"bootstrap import stays" habit: that precedent is for **Core**
imports. An unused import of a **package** class in bootstrap is
exactly the coupling rule 7 refuses — it only stayed invisible while
the name was in the seam. `use gestalt\Page;` left bootstrap with
the alias (instalment 2's EntryList/Field/PageList precedent, this
time gate-forced), and the length ratchet corrected page.php 714 →
708 — the exit deleted more than it added.

Red-first: the entry removed alone → pairing stale naming Page
(no PHPStan class.notFound is possible — PHPStan never saw the seam;
the rewire already stands). With the line out: seam **2** —
pairing, dead-weight, rule 7, static-analysis gate green; suite
**2279 / 7006 / 11** (+8 / +12); PHPStan clean; Jest 560. Three
mutations red before reverting: entry re-added → "Added without a
decision: Page"; `use gestalt\Page;` re-added to `blueprint.php` →
rule 7 red, `api/pages/blueprint.php -> gestalt\Page (module:content)
outside the alias seam`; `withLocale` mutated to in-place → the
surface test red. Probe: index/panel 200, six touched endpoints
401, no 500.

**Next instalments — Site and Collection, the instance-provisioning
pair.** Seam **2**. Every endpoint writes `new Site()` /
`new Collection()` and the static `Collection::` families; their
exit is the decision this row has deferred: what provisions the
model roots once the seam is gone (a request-scoped core surface, a
ModuleRegistry shape, an explicit factory module carries). Measure
the constructor/static inventory file-by-file before the decision,
then the surface, then the last line. ARCH-11 is **two names** from
its exit clause.

## Progress (2026-12-11, twenty-fifth instalment — the mechanism goes at zero; the row closes)

The exit act Decision [0047](../../decisions/0047-api-alias-seam-empty-and-retired-endpoints-bind-by-import.md)
records — **Site and Collection leave by explicit import and the alias
mechanism dies with its last names**, which is what this row's Notes had
always stated ("the alias mechanism itself … is removed with its last
name"). The instance-provisioning question the previous paragraph deferred
answered itself in measurement first: **41 unbound Site/Collection
references in 18 endpoint files** (23 more use sites already imported),
all plain `new Site()` / static-family calls the endpoints already own.
Provisioning them through ContentProvider was rejected as a second API
with one consumer — the provider shapes are read off what **Core** calls
(0031 § 2), not off the 40+ member shapes the endpoints call, and `api/`
is the domain's transport, not Core mechanics.

What was done: the 18 files take their `use gestalt\Site;/Collection;`
lines; `api/bootstrap.php` loses the array, the `class_alias()` loop and
its own dead package imports (a 46-call boot cost, now zero);
`tests/baselines/api-alias-seam.txt`, `ApiAliasSeamTest`, `CoreBoundaryTest`
rule 7 (collector, live test, both seam readers) and
`phpstan-api-aliases.php` are **deleted**, decision 0038 superseded.
Two guards retargeted, not deleted: `ApiGlobalAliasTest` now covers **all
root-namespace gestalt classes, bare `Name::` and `new Name(`** (core and
package), and its `Locale`/ext-intl collision witness — the wrong-class
hazard no analyser can see — survives the seam; `ApiEndpointContractTest`
reads each endpoint's own imports instead of the bootstrap list. (Two
artifacts fixed on the way: that test's failure message never named the
file — `substr((string) strrpos(…))` — and the collision scan is now
non-vacuity-counted instead of risky.)

Red-first: with the array emptied and the baseline lines standing, the
seam pairing reader went red naming the mechanism dead, not the names.
Measured at the empty-array step: **PHPStan reports 41 `class.notFound`
over exactly those 18 files, zero after the imports** — the reason 0038
kept `api/` unanalysed, and the reason 0043 built the seam reader, are
both gone with the mechanism. Suite **2271 / 7 031 / 11** (−8 tests = the
six seam tests + the parity test + the rule-7 test, exactly the tests of
the dead object; +25 assertions); PHPStan clean; Jest 560. Two mutations
red before reverting: `use gestalt\Collection;` stripped from
`api/trash/index.php` → binding guard red ("a runtime 'Class not found'
waiting for the branch"); `Site::searchTerm(` broken in `api/search.php`
→ contract test red ("…existiert nicht") and PHPStan red. Probe:
index/panel 200, the touched page/collection/entry/trash/revision
endpoints 401, no 500.

Seam **0**, mechanism removed, ARCH-11 **closed**. The binding contract —
every bare gestalt name imported or FQCN — is now what PHP, the autoloader
and PHPStan all resolve, and a future cap on api/→package edges would
need a new record (0047 § Consequences).
