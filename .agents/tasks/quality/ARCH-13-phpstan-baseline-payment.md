# ARCH-13: the phpstan baseline pays its debts — batch by batch

> **Priority:** 🟠 P1 | **Status:** ✅ Merged — batches 1–6 all landed 2026-12-10 (PR #149 `54566aa5`, #150 `60d957a4`, #151 `2ac12a3b`, #152 `b2aded88`, #153 `87d8c822`, #154 `23c5e23c`); **the baseline is empty — all 87 entries paid**
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `917de67d` —
> `phpstan-baseline.neon` carried **87 entries**; ARCH-12 subtask 5 named the two files batch 1
> pays "so nobody baselines them into silence".

## Why

ARCH-12 subtask 5 put 29 real findings into the baseline when `api/` joined the analysis
surface, under the rule "new error fails, stale entry fails, the file only shrinks". Two of
them were named as **contract-looking** — `api/extensions/activate.php` and
`api/trash/show.php` — meaning: baselining them was the stopgap, not the resolution. A
baseline entry is a debt record; this task is the payment schedule. Batch 1 pays the five
entries those two files carry, at the contract level rather than at the suppression level.

## Batch 1 — the five entries, both fixes at the root

### `api/extensions/activate.php` — 2 entries (`isset.offset` × 2)

The endpoint branches on `unmet_dependencies` and `conflicts` to pick **422 over 400** —
the keys are real; `ExtensionManager::activate()` returns them on those very paths
(`core/extensions/extension-manager.php:430/441`). What the analyser could not see was the
method's own promise: `@return array{success: bool, message: string}` — a shape narrower
than every path it takes. The blindness was the docblock, so the fix is the docblock plus a
net that refuses the drift:

- **Net first:** `tests/core/extensions/ExtensionActivateFailureShapeTest.php` (2 tests)
  pins both failure shapes at runtime — a dependency on an uninstalled slug surfaces
  `unmet_dependencies`, an activated conflicting extension surfaces `conflicts`, both with
  the message prefixes the endpoint's comments promise. Mutation-measured: removing the two
  keys from the return turns both tests red ("Failed asserting that an array has the key").
- **Then the contract:** the docblock widens to
  `array{success: bool, message: string, unmet_dependencies?: array<int, string>, conflicts?: array<int, string>}`
  and says why the shape is wide (the endpoint's status branching). No runtime change — the
  method already returned these shapes; now the type says so.

### `api/trash/show.php` — 3 entries (`instanceof.alwaysTrue`, `instanceof.alwaysFalse`, `booleanAnd.alwaysFalse`)

`TrashedEntry::getAllTrashed()` declares `array<int, self>` and builds every element with
`self::fromArray()` (`modules/content/src/entries/trashed-entry.php:394`) — so in the
endpoint's lookup loop the `instanceof TrashedEntry` guard was **always true** and the
`instanceof entry` fallback branch **always false**: dead from the type level down to the
runtime. The dead branch carried a `TrashedEntry::find()` fallback that could never run.
The fix is the deletion, not a guard: the loop is the slug match alone. The proof is
PHPStan's own control-flow analysis — the same shape as ARCH-12 subtask 4's 57 `exit;`
deletions ("PHPStan's report is the proof"). `TrashedEntry::find()` keeps three other
callers (`api/trash/index.php`, `collection.php`, `entry.php`) — no orphan, nothing else
touched.

### The payment, measured

- **Red first:** the five baseline entries removed *before* any code change → PHPStan red
  with **exactly** those five errors (2 × `isset.offset` in `activate.php`, the 3 in
  `trash/show.php`) — the gate's own report names the debt.
- After the fixes: PHPStan **No errors**, `phpstan-baseline.neon` **87 → 82**;
  `StaticAnalysisGateTest` green (the config/baseline pairing and the seam-reader pinning
  are unchanged); suite **2 261 tests / 6 965 assertions / 11 skipped** (+2 tests, +8
  assertions vs. `main` — the new shape test is the only addition).
- Worktree-route probe: `api/trash/show.php` and `api/extensions/activate.php` answer
  **401** (auth gate live, no 500).
- `core/extensions/extension-manager.php` grew 972 → 977 lines (the docblock). The
  file-length ratchet's rule is that the listed number tracks the measurement
  (`FileCohesionRuleTest`: "a listed file … whose number no longer matches the measurement
  also fails, naming the line to fix") — `tests/baselines/file-length.txt` corrected to
  977. The entry stays: the file is still over the ceiling, and the QUALITY-08 row carries
  its splits.

## Batch 2 — the `modules/content/src/entries/` cluster (22 entries, 27 errors)

The task file's own batch order put this cluster first: the largest single-file debt
(`entry.php` alone carried 9 entries). Red-first measured: the 22 entries removed before any
code change → PHPStan red with **exactly 27 errors** over the six files (some entries count
>1). Fixes, per file:

| file | entries | what the fix was |
| --- | --- | --- |
| `search-results.php` | 8 | the `?? null`/`?? 0` on offsets the declared shape (`array{entry: Entry, score: float, collection: Collection}`) always carries, and the `instanceof` guards on types that shape guarantees — all dead weight, **net first**: new `SearchResultsTest` (4 tests) characterizes `toFlatArray`/`highestScore`/`lowestScore`/`groupByCollection` against real `Entry`+`Collection` fixtures before the guards moved |
| `entry.php` | 9 | six dead comparisons (`$fieldName !== ''` on a `\w+` match; `$this->directory !== null` on `protected string $directory`; `$transVal !== false` on `string\|null`; `$oldPath !== null` already implied by `$nameChanges`; `$collectionName === null` on `getCollectionName(): string`; the slug check's `!== '' && !== null` already eliminated by the required-field `continue` above it), the `?? config(...)` on `locale()`'s `string\|self` (never null), `new static` → `new self` (Entry is subclassed nowhere — measured), and one docblock that lied about its own punctuation: `@return array<string,string> [] for a file…` — the `[]` after the type parses as array-of, which is exactly the `array<array<string,string>>` the error quoted |
| `search.php` | 3 | `usort` callback returned `$b['score'] - $a['score']` — a **float** to a callback that must answer int; `<=>` is the canonical form (same ordering for finite scores). `!$entry instanceof Entry` on a typed `Entry` parameter — dead. `@param …\|null $collections` against the native non-null `array` — the docblock promised what PHP refuses |
| `blueprint.php` | 3 | `new static` → `new self` ×2 (Blueprint subclassed nowhere — measured), `@param blueprint` → `@param Blueprint` (case) |
| `collection.php` | 1 | `is_array($parsed)` on `parseYaml(): array` — the return type enforces it |
| `query-parser.php` | 2 | `parseFilter()` never returns null (three `return array` paths) → `: array` + the caller's dead `!== null` check removed **in the same breath** (leaving it would have traded one error for a new always-true one); `findAndExtractValue()` — private, **zero callers in the whole tree** (measured, tests included) — deleted, not baselined (ARCH-12 subtask 4's shape) |

**Measured:** baseline **82 → 60**, PHPStan `No errors`, suite **2 265 / 6 979 / 11 skipped**
(+4 tests / +14 assertions — the `SearchResultsTest` net is the only addition),
worktree-route probe: search/entries/collections/blueprints endpoints all **401**, no 500.
`entry.php` 1053 → 1048 and `collection.php` 830 → 828 — both listed debt files, both still
over the ceiling, the file-length baseline's numbers corrected to the measurements
(`FileCohesionRuleTest`'s prescribed correction, batch 1's pattern).

**Recorded, not fixed:** the row's own status. Batch 1's post-merge flip set the row to
✅ Merged, but the task spans batches — with 60 entries left the honest status is
🟡 Partial (ARCH-11's instalment-row precedent), and this batch restores it. A row's status
describes the row, not its last merged piece.

## Batch 3 — the `core/` family (35 entries, 46 errors)

The family is larger than batch 2's table said (33 → measured **35**; the prefix
`core/` also covers the singleton files template/response/i18n/files/entries). Red-first
measured: the 35 entries removed before any code change → PHPStan red with **exactly 46
errors** over 24 files. The fixes, by shape:

| shape | sites | what the fix was |
| --- | --- | --- |
| dead guards on guaranteed shapes | ~20 | `is_array()` on a config that `normalizeLocaleConfig` typed, `is_string()` on a `string` hook path, `is_scalar`/`is_array` on an `is_object`-narrowed value (`cache.php`), the `\w+`-match-vs-`''` test (`helpers.php`, the batch-2 pattern again), `strlen($basePath) > 0` next to `$basePath !== '.'`, `is_array($messages)`-adjacent `array_values()` on a `list`, `is_string('')` and the dead `is_numeric` ternary ×2 (`validator.php` — past the `!is_numeric` return the value *is* numeric), `?? ''` on `json_encode(…JSON_THROW_ON_ERROR)` (`sanitizer.php` — the throw contract, and the file sits at exactly 600 lines, so the explanation lives here, not in a comment), `?? false`/`?? DEFAULT_CHANNEL` on `checkForUpdates()`'s declared shape ×7 (`update-checker.php`, `update-applier.php`), `$parts[0] ?? 0` on `explode()`'s never-empty list ×3 (`extension.php`, `manifest-validator.php`, `version-comparator.php`), `array_values()` after `usort` — usort reindexes, the call was a no-op (`arr.php`), the `?? ''` on an offset `array_merge` always carries (`renderer.php`) |
| dead branches with a proof | 3 | `$sourceDestroyed` (`file.php`) — assigned `false` once, never set: the guard always fired; `spl_autoload_register([self::class, 'load'])` — `load(): bool` against a `(string): void` contract, now a static closure; `$applied === 0` after `if ($failed || …)` (`update-applier.php`) — `$failed` false means the loop completed, and every completed iteration incremented (the count guard above proved the list non-empty) |
| `?->` on a proven non-null | 6 | `router.php`: the `=== null` guard at the top of dispatch retires the nullsafe on the repeated call (the provider resolves once per registry and is cached); in `renderPage()` the `$page === null` return proves the provider non-null, because `page()` answers a non-null `ProviderPage` |
| a docblock lie | 1 | `path-validator.php`: `@var array<string, string>` on `$allowedRoots` — `init()` only ever appends with `[]=`, so the keys are sequential integers; the declaration contradicted the class's only write path |
| an analyser blind spot, paid by restructuring | 3 | `str.php`: the four inline flush closures capture state **by reference**; PHPStan types a capture at closure creation and cannot see the loop's mutations into it, so the emptiness checks read as always-false. The closures became reference-parameter helpers (`flushPara`/`flushList`/`flushOrder`/`flushAll`) — same state, same order, visible to the analyser; the 60 `Str::markdown` assertions in `StrTest` are the net |
| boundary enforcement ×2 | 2+2 | the only observable changes, both on malformed data only: `ApiTokenManager::load()` now drops non-array records (six callers; the two `is_array` guards at their call sites became dead — and `getUserTokens()`/`create()`/`rotate()` stop meeting garbage they could not use anyway), `Auth::effectiveResourceBlock()` now drops non-array block values (the two call-site `is_array` guards became dead; a malformed type reads as "not configured" — closed, exactly what the guards decided). **Both nets mutation-proven red**: removing the filter turns `testMalformedStorageRecordsAreCleanedOnTheNextWrite` and `testAMalformedBlockEntryIsDroppedAndStaysClosed` red. The QUALITY-35 note ("a credential store is not the place to be strict about availability") rejected *name-content* validation at load — this drops only records that were already unusable; valid tokens are untouched |
| a runtime truth the analyser idealised | 1 | `platform-client.php`: `$http_response_header ?? []` — the http wrapper sets the variable when a response arrives, a transport failure leaves it unset; the `?? []` moved to an initialisation before the call, so the loop reads a defined variable and the unset case still answers status 0 |

**Measured:** baseline **60 → 25**, PHPStan `No errors`, suite **2 267 / 6 985 / 11 skipped**
(+2 tests / +6 assertions — the two boundary nets), worktree-route probe: `index.php` and
`panel/` **200** (the router dispatch renders), `api/login.php` **405**, entries/search
**401** — no 500. Length ratchets corrected to the measurements:
`file.php::generateThumbnail` 116 → 113 (code-length), `helpers.php` 811 → 809 and
`auth.php` 1261 → 1272 (file-length); `sanitizer.php` stays at exactly 600 — the ceiling.

## Batch 4 — `api/entries/` (9 entries, 12 errors)

The endpoint side of the families batch 2 paid on the producer side. Red-first measured:
the 9 entries removed before any code change → PHPStan red with **exactly 12 errors** over
the three files. Every fix rests on a signature measured in `modules/content/src/`:
`Collection::blueprint(): Blueprint`, `Collection::create(): Entry`,
`Blueprint::fields(): array`, `Blueprint::validate(): array`, `Entry::slug(): string` —
none nullable.

| file | errors | what the fix was |
| --- | --- | --- |
| `create.php` | 5 | the `if ($blueprint)` wrapper ×2 (an object is always truthy) and the `is_array($declared)`/`is_array($validationResult)` guards ×2 around `fields()`/`validate()`'s `array` contracts — the `array_key_exists('valid', …)` guard stays: `validate()` answers a bare `array`, so the key check is the shape guard that remains meaningful. `if (!$entry)` after `create()` — the method throws on failure (the catch above reports it as 400) and answers `Entry`, so the 500 branch was dead |
| `update.php` | 5 | the same two wrapper/guard pairs; the validation block's `$blueprint = $collection->blueprint()` re-resolution folded into the one at the top (the wrapper made it redundant). `$existingSlugField !== null` after `?? ''` — a string is never null (the batch-2 `entry.php` pattern). `$collection !== null` after the `if (!$collection)` 404 guard |
| `duplicate.php` | 2 | `slug() ?? 'untitled'` — `slug(): string`, the tail was dead. `if (!$newEntry)` after `create()` — same dead 500 branch as create.php |

**Measured:** baseline **25 → 16**, PHPStan `No errors`, suite **2 267 / 6 985 / 11 skipped**
(unchanged — pure guard removal against measured contracts), worktree-route probe: all five
`api/entries/` endpoints **401**, no 500. No endpoint file is listed in the length
baselines; none moved over the ceiling.

## Batch 5 — the `api/` singletons + trash/update (11 entries, 12 errors)

Red-first measured: the 11 entries removed before any code change → PHPStan red with
**exactly 12 errors** over the eleven endpoint files.

| file | errors | what the fix was |
| --- | --- | --- |
| `login.php`, `site.php`, `update/schedule.php` | 3 | `?? false` on `checkForUpdatesCached()`/`checkForUpdates()`'s declared `update_available: bool` — the batch-3 shape proof, endpoint side; the `?? null` on `latest_version` stays (nullable in the shape) |
| `trash/delete.php`, `trash/restore.php` | 2 | `$trashed instanceof TrashedEntry` — `getAllTrashed(): array<int, self>` yields the class only; the batch-1 `trash/show.php` proof, here too |
| `search.php`, `trash/index.php` | 2 | `$limit > 0 ? … : 0` — `$limit = min(100, max(1, …))` clamps to `int<1, 100>`, the zero branch was unreachable |
| `extensions/upload.php` | 1 | `is_array($result) ? $result : [fallback]` around `installFromZip()`'s declared shape — the non-array fallback was dead |
| `locales/translations.php` | 2 | `?? ''` on the `status` offset the grouping shape always carries |
| `pages/update.php` | 1 | `?? ''` on `content('blocks')` — the concrete `Page::content()` answers `Content\|string`, never null |
| `update/apply.php` | 1 | `$result['warnings'] ?? []` inside `array_merge` — `applyUpdate()`'s shape (`array{success: bool, message: string, backup?: string}`) carries no `warnings` key, so the left side was always `[]`; the direct assignment is the whole story |

**Measured:** baseline **16 → 5**, PHPStan `No errors`, suite **2 267 / 6 985 / 11 skipped**
(unchanged — pure guard removal against measured contracts), worktree-route probe: all
eleven endpoints **401** (login.php **405** — the method gate), no 500.

## Batch 6 — the last five: `modules/content/` (4) + the `password` singleton (1)

Red-first measured: the 5 entries removed before any code change → PHPStan red with
**exactly 5 errors** over the four files. Three judgment calls, each with its measurement:

| file | errors | what the fix was |
| --- | --- | --- |
| `content.php` | 3 | `new static` → `new self` in `cloneToLocale()` — Content has **zero subclasses** (measured), and the method's `: self` return type already bound to Content, so `new self` is what `new static` always meant. `is_array($fmData)` around `YamlParser::parse()`'s declared `array` — the batch-2 pattern, dead. The `fieldsOnDisk()` docblock lie: the prose `[] for a file that does not exist yet.` was parsed by PHPStan as a **type suffix**, declaring `array<array<string,string>>` against the body's `array<string,string>`; the reworded parenthetical is the fix |
| `page.php` | 1 | `new static` → `new self` in `cloneToLocale()` — the twist: Page's one subclass, `Site`, declares a constructor that takes **no arguments**, so `new static` on a Site would have silently dropped the locale argument; the four callers (pages translate / bulk-translate) reach the path on named pages, never on the root (measured). `new self` is the method's actual contract |
| `password/settings.php` | 1 | `!empty(…) && (string) … !== '0'` — `!empty()` already excludes `'0'` (it is falsy), so the second clause could never flip the result for any value (measured across the form-value space: `''`, `'0'`, null, false, 0, `'1'`, 1, arrays) |

**Measured:** baseline **5 → 0** — the file stays, empty: the ratchet's floor where any
new error fails the run. PHPStan `No errors` at zero entries; suite **2 267 / 6 985 /
11 skipped** (unchanged — guard removal and two `new self` substitutions against
measured subclass facts); `page.php` length ratchet corrected 627 → 632 (the added
comments); worktree-route probe green. `phpstan.neon.dist` records the milestone and the
level revisit: **the level stays 5** — the missingType debt (~380 errors at the level-6
measurement) is type documentation on its own schedule, and the gate's stated value —
contracts, seams, boundaries — is fully carried at level 5.

## The schedule is complete

87 entries at creation (2026-12-10, `917de67d`), paid in six batches the same day:
**87 → 82** (batch 1, the contract-looking pair) **→ 60** (batch 2, the entries
cluster) **→ 25** (batch 3, the `core/` family) **→ 16** (batch 4, the entries
endpoints) **→ 5** (batch 5, the endpoint singletons + trash/update) **→ 0** (batch 6,
the judgment calls). Every batch was red-first measured — entries removed before the
fix, PHPStan naming exactly the errors — and the staleness test refused any half-removal
on the way. The baseline file stays as the ratchet's floor; regenerating it is the
conscious act `phpstan.neon.dist` describes.

## Recorded observations (not fixed here)

- `.agents/tasks/README.md`'s quality row carries a corrupted history cell — it begins
  "**41 ro** (2026-12-10: ARCH-12, …)" with the same three 2026-12-09 parentheticals
  repeated — and its per-status numbers said "4 Partial, 1 Open" against a table with
  5 Partial and 0 Open. No gate reads either: `TaskBoardCountsTest` checks the row *count*
  ("50 rows:") and the board's own header, not the index's per-status cell. The count cell
  is corrected here (it is this row's obligation); the corrupted history cell is left as
  found — reconstructing it would mean inventing history. Whoever owns the board index
  should rewrite that cell from the merge log.

