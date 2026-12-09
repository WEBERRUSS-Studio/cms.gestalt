# QUALITY-25: Two writers for the `=== field` format, and only one of them encodes arrays

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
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

- [ ] 1. Give the write side what the read side already has: one
      `renderBlockFields(array $fields): string` next to `parseBlockFields()` in
      `core/helpers.php`, using `Entry::encodeFieldValue()`'s rule (nested → JSON,
      scalars → comma list) — the rule that round-trips is the one to keep.
- [ ] 2. Make `Entry::renderFields()` and `Content::renderFields()` both call it; the two
      inline copies go away. Signatures and public behaviour of both classes unchanged.
- [ ] 3. Resolve `Content::setI18nHashes()`: it is uncalled, so deleting it is the house
      answer (Zero-Debt); if it is kept, it must encode like the others. Say which was done,
      with the measured caller count.
- [ ] 4. Test both classes' output bytes for a scalar array and a nested array (the current
      suites put no array into `Content` at all, which is exactly why this is invisible in
      CI — say so in the test comment), plus the static tripwire that no `implode(', ')`
      writer remains in either class. Mutation proof: restore `Content`'s inline `implode`
      and the Content-side test must go red.
- [ ] 5. Prove it end-to-end where it would actually hurt: one real page save carrying a
      `structure` field through `api/pages/update.php`, bytes on disk asserted to be JSON.

## Definition of Done

- [ ] One `=== field` writer in the tree, used by both classes, enforced by a test that
      reads both files (the pattern `ExtensionTrustStatementTest` and the other static
      tripwires use).
- [ ] The array rule pinned through **both** classes, with the mutation proof measured.
- [ ] `setI18nHashes()` either gone or correct, and the reason recorded.
- [ ] A page save carrying nested data leaves JSON on disk — measured, not inferred.

## Notes

- The two copies agree for every value type the test suite produces today (`['a','b']`
  renders identically in both). A duplicate that only differs on the case nobody writes
  is precisely the kind of debt a ratchet cannot see.
- `parseBlockFields()` is also the reason a shared writer is cheap: the field-name
  normalisation (`strtolower`) and the block grammar are already settled in one place.
