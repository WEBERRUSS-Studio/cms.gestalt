# QUALITY-25: Two writers for the `=== field` format, and only one of them encodes arrays

> **Priority:** 🟡 P2 | **Status:** ✅ Merged — PR #103, run 5413 green on all four jobs (PHPUnit, Coverage, Jest, E2E); subtask 5 (the E2E endpoint proof) landed in the same PR
> **Created:** 2026-12-09 | **Evidence base:** measured 2026-12-09 on `main` @ `8424fe9a` —
> `modules/content/src/entries/entry.php:900` + `:768`, `modules/content/src/content/content.php:509`
> + `:219`, `core/helpers.php` (`parseBlockFields()`); both writers rendered through
> reflection with the same field set (script and output below)
> **Source:** seam analysis for QUALITY-08's next `entry.php` cut — the cut was not made
> because the seam is not clean, and why it is not clean is this row

The `=== field` block format has **two writers** in `modules/content/`. The **reader** was
unified long ago — `parseBlockFields()` in `core/helpers.php` exists precisely so the
grammar lives once, and its comment says so ("A writer that has to merge onto what is on
disk needs those fields without touching an object's already-loaded state, so the read
lives here once"). The writer never got the same treatment, and the two copies do not
encode the same values.

## Measured

| class | method | array rule |
| --- | --- | --- |
| `Entry` | `renderFields()` + `encodeFieldValue()` | nested array/object → **JSON**, scalar array → `implode(', ')` |
| `Content` | `renderFields()` (`content.php:509`) | **any** array → `implode(', ')` — there is no JSON branch |

Same field set through both (`ReflectionMethod`, so the objects are otherwise untouched):

```
input ['tags'   => ['a','b']]
  Entry::renderFields()    === tags\na, b\n\n
  Content::renderFields()  === tags\na, b\n\n          <- identical today

input ['blocks' => [['id'=>'hero'],['id'=>'cta']]]
  Entry::renderFields()    === blocks\n[{"id":"hero"},{"id":"cta"}]\n\n
  Content::renderFields()  PHP Warning: Array to string conversion in …/content.php on line 514  (twice)
                           === blocks\nArray, Array\n\n
```

`Array, Array` is what lands in the file; reading it back yields that string, so the
structure is **gone**, not merely mis-typed. `Content::renderFields()` is the writer behind
every `Page::save()`.

## How reachable is it, honestly

Nothing in the shipped tree corrupts today, and the row says so instead of inflating it:

- both live `Content` write sites encode before `set()` — `set('___i18n_hashes', json_encode(…))`
  at `content.php:472` and `:247`;
- `api/pages/update.php` keeps `structure`/`blocks` as a **JSON string** (`:105`-`:136`,
  `Sanitizer::json` for the fallback at `:158`), and the panel JSON-stringifies arrays
  on the way (`panel/js/api.js` `post()`, recorded in
  [`panel-array-fields-travel-as-json`](../../memory/panel-array-fields-travel-as-json.md)).

So the safety of page content rests on an **unstated, untested convention**: *every* caller
of `Content::set()` must pre-encode arrays. Two concrete things make that worth closing:

1. `Content::setI18nHashes(array $hashes)` (`content.php:219`) is a public setter whose
   parameter **is an array**, and it hands it to that writer. Measured: it has **no callers**
   anywhere (`grep` finds the definition and nothing else) — dead API one call away from
   data loss.
2. Page blueprints do declare `structure` fields, and `Page::save()` writes through this
   writer. The only thing between a page structure field and `Array, Array` is that the
   endpoint happens to encode first.

## Why this blocks part of QUALITY-08

`entry.php` (1 239 lines) is the next class on that row, and its write grammar
(`parseContentFile()`, `fieldsOnDisk()`, `renderFields()`, `encodeFieldValue()`) is the
obvious seam. Cutting it **before** the two writers agree would freeze the difference into
a new class and make the second copy's fix harder. Fix the writer first, then the cut is a
move of one shared thing instead of two similar ones.

## Subtasks

- [x] 1. Give the write side what the read side already has: one
      `renderBlockFields(array $fields): string` next to `parseBlockFields()` in
      `core/helpers.php`, using `Entry::encodeFieldValue()`'s rule (nested → JSON,
      scalars → comma list) — the rule that round-trips is the one to keep.
      — added together with `encodeBlockFieldValue()`, the array rule extracted from
      `Entry` so it can be named once (`core/helpers.php:449-495`). `Entry`'s
      `encodeFieldValue()` is gone: measured, `renderFields()` was its only caller.
- [x] 2. Make `Entry::renderFields()` and `Content::renderFields()` both call it; the two
      inline copies go away. Signatures and public behaviour of both classes unchanged.
      — `entry.php` 1 239 → 1 216, `content.php` 565 → 550 (the deleted `setI18nHashes`
      and the docblocks). Byte-equality through both classes is asserted by the test, not
      by argument.
- [x] 3. Resolve `Content::setI18nHashes()`: it is uncalled, so deleting it is the house
      answer (Zero-Debt); if it is kept, it must encode like the others. Say which was done,
      with the measured caller count.
      — **deleted.** Caller count measured twice (before and after): the definition only, in
      `modules/`, `core/`, `api/`, `tests/`. The live path is unchanged and unaffected:
      `content.php:472` and `:247` pass `json_encode(generateI18nHashes())`, and
      `BlockFieldWriterTest` asserts `generateI18nHashes()` still returns an array.
- [x] 4. Test both classes' output bytes for a scalar array and a nested array (the current
      suites put no array into `Content` at all, which is exactly why this is invisible in
      CI — say so in the test comment), plus the static tripwire that no `implode(', ')`
      writer remains in either class. Mutation proof: restore `Content`'s inline `implode`
      and the Content-side test must go red.
      — `tests/modules/content/BlockFieldWriterTest.php` (6 tests). The tripwire got
      stronger than asked: an `implode(', ')` ban over whole files is too broad
      (measured: `content.php:536` renders an array value as markdown for OUTPUT, not for
      the file), so it counts the block builders instead — **every** file under `core/`,
      `modules/`, `api/` and `site/` that contains `'=== ' .` is collected and must be
      exactly `['core/helpers.php']`. `Entry::encodeFieldValue` is asserted by
      `method_exists()`.
- [x] 5. Prove it end-to-end where it would actually hurt: one real page save carrying a
      `structure` field through `api/pages/update.php`, bytes on disk asserted to be JSON.
      — `tests/e2e/specs/55-structure-storage.spec.js`, one case: create a page through
      `/api/pages/create.php`, declare a `structure` field in the instance's own `_fields.yml`
      (setup, not the claim), save the field as a **JSON request body** — a real array, which
      is the only shape that reaches the writer's array branch, since the panel JSON-stringifies
      everything through `FormData` — then read `index.md` off disk and read it back through
      `/api/pages/show.php`.
      **It fails without the fix**: with `Content::renderFields()`'s inline `implode` restored,
      the case dies on `the structure field must not be written as Array`
      (`Expected pattern: not /^=== blocks\nArray/m`). That is the proof the unit tests could
      not give, and the reason this case lives in the E2E suite.

## Definition of Done

- [x] One `=== field` writer in the tree, used by both classes, enforced by a test that
      reads both files (the pattern `ExtensionTrustStatementTest` and the other static
      tripwires use). — enforced tree-wide: measured, the block-builder pattern now exists in
      exactly one file, `core/helpers.php`.
- [x] The array rule pinned through **both** classes, with the mutation proof measured. —
      `testEntryAndContentProduceIdenticalBytes` + `testAPageSaveStoresNestedFieldDataAsJson`;
      four mutations measured red (see the implementation section below).
- [x] `setI18nHashes()` either gone or correct, and the reason recorded. — gone, measured
      zero callers, reason in subtask 3.
- [x] A page save carrying nested data leaves JSON on disk — measured, not inferred.
      — at the writer layer (`Content::save()`, the writer `Page::save()` writes through);
      the endpoint layer is subtask 5 and stays open.

## Notes

- The two copies agree for every value type the test suite produces today (`['a','b']`
  renders identically in both). A duplicate that only differs on the case nobody writes
  is precisely the kind of debt a ratchet cannot see.
- `parseBlockFields()` is also the reason a shared writer is cheap: the field-name
  normalisation (`strtolower`) and the block grammar are already settled in one place.

## Implementation (2026-12-09, in review)

`core/helpers.php` gained the writer half of the grammar:

| what | where |
| --- | --- |
| `encodeBlockFieldValue(mixed $value): string` — the array rule | `core/helpers.php` next to `parseBlockFields()` |
| `renderBlockFields(array $fields): string` — the block writer | same file, right after it |
| `Entry::renderFields()` | `return renderBlockFields($fields);` |
| `Entry::encodeFieldValue()` | deleted (measured: `renderFields()` was its only caller) |
| `Content::renderFields()` | `return renderBlockFields($this->fields);` |
| `Content::setI18nHashes()` | deleted (measured: zero callers) |

Baselines follow the code: `core/helpers.php` 754 → **807** (+53, the shared rule) and
`entry.php` 1 239 → **1 216** (−23, its own encoder deleted). `content.php` 565 → 550 (the deleted
`setI18nHashes`) stays under the 600 ceiling, so it is not listed.

Measured, all of it:

| check | result |
| --- | --- |
| red-first | 5 of 6 tests failed before the fix (2 undefined-function errors, 3 assertions about bytes) |
| round trip | `parseBlockFields(renderBlockFields($fields))` returns the flat list and the JSON block |
| no warning | a nested value through the writer raises **zero** warnings (the old path raised two) |
| byte equality | `Content::renderFields()` and `Entry::renderFields()` produce identical bytes for the same fields |
| on disk | `$content->save()` with a nested field leaves `[{"id":"hero"},{"id":"cta"}]` in `index.md`, never `Array, Array` |
| mutation: `Content`'s inline `implode` restored | **3 red** + 1 warning |
| mutation: `Entry` keeps a private encoder | 1 red (`method_exists` tripwire) |
| mutation: a second file builds the block grammar | 1 red (the tree-wide builder count) |
| mutation: the shared writer drops the JSON branch | **3 red** |
| local suite | PHPUnit **OK — 2 156 tests, 6 577 assertions, 4 skipped**; Jest 40 suites / 501 tests |
| HTTP on this branch's own route | `/`, `/about/`, `/news/` → 200; `api/entries`, `api/search`, `api/cache` → 401; **no 500** |
| mutation at the transport level (E2E): `Content`'s inline `implode` restored | `55-structure-storage.spec.js` **fails** on the `Array` assertion; the same case passes with the fix |

The behaviour change is exactly the case that was broken: scalar arrays render identically to
before (`['a','b']` → `a, b`), only nested data changes — from `Array, Array` + warnings to
JSON, which is what `Entry::toArray()` already decodes on read.

## What the row found on its way out (added after subtask 5)

The convention the row called *unstated* is stated in exactly one place — and it is a
workaround for this bug, written as if it were a design choice.
`api/pages/update.php:123-126`:

```php
// Structure fields are stored as JSON strings — the page content format is
// '=== field' text and Content::save() implodes arrays — while the blueprint
// validates a list of blocks. Validate the decoded list; storage keeps the
// string. …
```

That comment is load-bearing: the endpoint decodes structure fields **to validate** and
keeps the **string** to store, precisely because the writer could not take an array. It is
now redundant in the way that matters (the writer round-trips arrays), but changing it
would change the storage format of every structure field, so it stays as it is and is
recorded here: the next reader should not mistake it for a decision.

Reachability, measured while writing the E2E case: `$bp->sanitizeEntryData()` passes a
non-string value through untouched (`Blueprint::sanitizeField()` returns early for
`!is_string($value)`), and the structure validation only decodes strings — so a JSON request
body really does deliver an array all the way to `Content::set()`. That is the path the E2E
case walks.
