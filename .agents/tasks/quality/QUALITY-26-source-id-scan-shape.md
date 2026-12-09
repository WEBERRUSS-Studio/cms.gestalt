# QUALITY-26: The secondary source_id scan searches for a string the CMS never writes

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-09 | **Evidence base:** measured 2026-12-09 on `main` @ `098e33a5`
> (found while doing QUALITY-08 split 4 — the scan body moved verbatim into
> `EntryFilename::scanByStableId()`, and the test written for it could only pass
> against a hand-made literal, which is how the finding surfaced)

Both locale scanners carry a **secondary scan**: when an entry has a stable id
(`___id`), they walk the directory looking for files that reference it as
`source_id`, so translations survive a slug/filename change. The comment says
what it is for:

```php
// Secondary scan: If this entry has a stable ID, search for any file that references it as source_id.
// This prevents "orphaned" translations if the slug/filename changed.
```

Both copies search for the literal string `"source_id: {$id}"` — YAML shape.
**The CMS never writes that shape.**

## Measured

| what | where | shape on disk |
| --- | --- | --- |
| The search | `EntryFilename::scanByStableId()` (moved from `Entry::getAvailableLocales()`, QUALITY-08 split 4) and `Content::findLocalesBySourceId()` (`content.php:156`) | `str_contains($content, "source_id: {$id}")` |
| Writer 1 — `Entry::cloneToLocale()` | `entry.php:195` → `set('source_id', …)` → block format | `=== source_id\n{id}\n` |
| Writer 2 — `Content::cloneToLocale()` | `content.php:231` → same | `=== source_id\n{id}\n` |
| Writer 3 — the i18n hash line | `___i18n_hashes` JSON | `"source_id":"{id}"` — no space, quoted |
| A shipped translation | `content/01.home/index.de.md:78` | `=== source_id` block, plus the JSON hash line |
| Any writer of `"source_id: "` | `grep -rn` over `api/`, `panel/js/`, `modules/`, `core/` | **none** |

So the scan can only react to content that happens to carry the literal string
by hand or from outside the CMS. For every file the CMS itself wrote, the
secondary scan finds nothing — the protection its comment promises has never
worked.

## Why it matters (the real path)

`Entry::saveAs()` renames an entry: new file written, old file removed, and
every `{oldslug}.{locale}.md` translation is now orphaned — it no longer
matches the primary scan (different slug) and the secondary scan cannot find
it either (block shape). The locale list under-reports, and the panel's
translation UI shows fewer languages than exist on disk. Same for a page whose
directory is renamed.

## Why this is its own row, not part of split 4

The fix **changes behaviour** — the scan would start finding files it never
found before, which changes `getAvailableLocales()` output on real content.
QUALITY-08's rule is pure moves: behaviour found during a move is pinned
as-is and filed. `EntryFilenameTest::testAvailableLocalesFindsOrphanedTranslationsByStableId`
pins the current (broken-for-CMS-files) behaviour explicitly, with the finding
written into the test comment, so this row's fix has a named test to flip.

## Subtasks

- [ ] 1. Decide the search shape: the block grammar (`=== source_id\n{$id}`
      with trailing-whitespace tolerance) or parse-then-compare via
      `parseBlockFields()` — the reader that already exists. The parse route is
      the house answer if the cost is equal: one grammar, no string luck.
- [ ] 2. Fix **both** copies in one change (`EntryFilename::scanByStableId()`
      and `Content::findLocalesBySourceId()`), or unify them into the shared
      location first — two scanners with one bug is two fixes waiting to drift.
- [ ] 3. Flip the pinned test: a block-shape `source_id` file must be found by
      the secondary scan; keep the literal-shape case only if the chosen fix
      still answers to it (it should, if the search covers both shapes — say
      which was chosen and why).
- [ ] 4. End-to-end: rename an entry with translations (`saveAs()`), assert
      `getAvailableLocales()` still reports the translation locales. This is
      the path the comment always claimed and never had.

## Definition of Done

- [ ] A renamed entry's translations are still reported by `getAvailableLocales()` — measured, both classes.
- [ ] The pinned-as-is test flipped, with the reason recorded.
- [ ] One search shape (or two deliberate ones), stated in the code where the scan lives.
