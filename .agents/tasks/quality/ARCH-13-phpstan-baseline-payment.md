# ARCH-13: the phpstan baseline pays its debts — batch 1, the two contract-looking files

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-10 — PR #149, merge commit `54566aa5` (batch 1; the remaining 82 entries keep the ratchet's two-way bite)
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `917de67d` —
> `phpstan-baseline.neon` carries **87 entries**; ARCH-12 subtask 5 named the two files this
> batch pays "so nobody baselines them into silence".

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

## Remaining batches — the other 82 entries

Re-measured 2026-12-10 after batch 1, by file family:

| entries | where | what the identifiers say |
| --- | --- | --- |
| 22 | `modules/content/src/entries/` (`entry.php` 9, `search-results.php` 5, `search.php` 3, …) | `nullCoalesce.offset`, `function.alreadyNarrowedType` — response shapes narrower than their producers |
| 9 | `api/entries/` (`update.php` 4, `create.php` 3, …) | same family, endpoint side |
| 33 | `core/` (utils 6, security 6, update 5, extensions 4, cache 2, singletons 6+) | `notIdentical.alwaysTrue` 9, `new.static` 4, `return.type` 3 — guards and shapes |
| 8 | `api/` + `api/update/` + `api/trash/` + `api/pages/` + `api/locales/` + `api/extensions/` | the endpoint side of the same two families |
| 3 | `modules/content/src/content/` | — |
| 7 | `extensions/password/`, `core/template/`, `core/response/`, `core/i18n/`, `core/files/`, `core/entries/` | singletons |

The batch order that respects the ratchet in both directions: pay a family where one
producer's shape correction retires several entries at once (`entry.php`'s 9 are the
largest single-file cluster), and never remove an entry without the fix that empties it —
the staleness test refuses either half alone, exactly as ARCH-12 designed it.

## Recorded observations (not fixed here)

- `.agents/tasks/README.md`'s quality row carries a corrupted history cell — it begins
  "**41 ro** (2026-12-10: ARCH-12, …)" with the same three 2026-12-09 parentheticals
  repeated — and its per-status numbers said "4 Partial, 1 Open" against a table with
  5 Partial and 0 Open. No gate reads either: `TaskBoardCountsTest` checks the row *count*
  ("50 rows:") and the board's own header, not the index's per-status cell. The count cell
  is corrected here (it is this row's obligation); the corrupted history cell is left as
  found — reconstructing it would mean inventing history. Whoever owns the board index
  should rewrite that cell from the merge log.

