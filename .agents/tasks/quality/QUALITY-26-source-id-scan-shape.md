# QUALITY-26: The secondary source_id scan searches for a string the CMS never writes

> **Priority:** 🟡 P2 | **Status:** ✅ Merged — fix PR #106 (run 5420 green on all four jobs); the follow-up removal of the redundant content-side scan: PR #107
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

- [x] 1. Decide the search shape: the block grammar (`=== source_id\n{$id}`
      — **Parse route chosen** (the house answer, the row's own words): both
      scanners now run every candidate file through `parseBlockFields()` — the
      reader `Entry::load` itself uses — and compare `source_id`; the reader
      trims, so trailing-whitespace tolerance comes free. The literal shape is
      deliberately NOT answered to any more: keeping `str_contains` beside it
      would keep a second, weaker grammar alive for files the CMS never writes.
      The JSON hash line is not scanned either: `cloneToLocale()` always writes
      the block, so a reference file always carries it — a second shape there
      would be a second grammar for a case that does not occur on the path.
- [x] 2. Fix **both** copies in one change (`EntryFilename::scanByStableId()`
      — **Both copies fixed in one change**, both through `parseBlockFields()`.
      No new shared class: the duplicated, buggy part is the DETECTION, and
      detection is now the one reader; the part that legitimately differs is
      the locale EXTRACTION (entry filename grammar vs. `index.*` patterns),
      which stays with each scanner. Measured while fixing: the content-side
      scan can never add a locale the primary scan missed — it extracts with
      the same `index.*` patterns — so its result is always a SUBSET. That
      redundancy is why the content-side bug was invisible; removing the scan
      is a follow-up decision, recorded below, not this fix.
- [x] 3. Flip the pinned test: a block-shape `source_id` file must be found by
      — Flipped: `testAvailableLocalesFindsOrphanedTranslationsByStableId`
      now demands `['de']` from a BLOCK-shape reference and `[]` without a
      stable id. The literal-shape file (`legacy-literal.en.md`, the id only
      inside an HTML comment) is the measured casualty of the parse route: it
      contributed `'en'` before the fix and nothing after — the pin's
      `assertSame(['de'], ...)` is red on the old scan (`['en']`) and green on
      the new. The decision is stated in the test comment and in both
      scanners' docblocks.
- [x] 4. End-to-end: rename an entry with translations (`saveAs()`), assert
      — `EntryLocaleBehaviourTest::testSaveAsKeepsTheTranslationsReported`:
      save → cloneToLocale('de') → saveAs('breaking-news.md') →
      `getAvailableLocales()` must still report `['de']`. Red before the fix
      (the set was empty), green after. The content side is measured at the
      unit level (`ContentSourceIdScanTest`, reflection into the protected
      method) because its public path is the redundant subset the control
      test pins — stated, not hidden.

## Definition of Done

- [x] A renamed entry's translations are still reported by `getAvailableLocales()` — measured, both classes.
      — Entry: the saveAs test (public path). Content: the reflection unit test + the
      public-path control (the subset finding means the public path cannot show the
      fix — recorded on the row, not hidden).
- [x] The pinned-as-is test flipped, with the reason recorded. — See subtask 3; the
      test comment carries the decision.
- [x] One search shape (or two deliberate ones), stated in the code where the scan lives.
      — One: the block grammar via `parseBlockFields()`. Stated in the docblocks of
      `EntryFilename::scanByStableId()` and `Content::findLocalesBySourceId()`.

## The fix (2026-12-09, branch `fix/quality-26-source-id-scan`)

Red-first, then the fix, then mutations:

| step | result |
| --- | --- |
| Flipped pin + saveAs E2E + content unit, against the unfixed scans | **3 red** (pin: `['en']` vs `['de']`; E2E and content unit: `[]` vs `['de']`), the public-path control green |
| Both scanners → `parseBlockFields()` comparison | 18 tests / 45 assertions green across the three files |
| M1: entry scan back to the literal search | 2 red (pin + E2E) |
| M2: content scan back to the literal search | 1 red (content unit) |
| M3: entry detection weakened to a bare `str_contains($content, $id)` | 2 red (the literal file's locale reappears — the pin catches it) |
| HTTP on the branch route | `/`, `/about/`, `/news/` 200; `api/entries/`, `api/search`, `api/cache` 401; no 500 |

The fix changes behaviour by design — that is what the row is for: a file whose
BLOCK fields carry `source_id = {id}` is now a reference. On real content the
effect is the one the comment always promised: a renamed entry's orphaned
translations are reported again. The literal-shape search is gone on purpose
(subtask 1): hand-made files that only carried it are no longer references.

## Follow-up decision (2026-12-09): the content-side scan is REMOVED

The fix recorded a measured finding: the content-side secondary scan
extracts with the same `index.*` filename patterns as the primary scan, so
its result is always a SUBSET — it can never add a locale the primary
missed. Evaluated as a decision (this section is the record):

- **Keep** would buy drift insurance that is not insurance: a divergence
  between two scans of one directory is a latent second behaviour, not a
  safety net. It also costs a full directory walk — reading every file —
  on every `getAvailableLocales()` call, and `hasTranslation()` calls that.
- **Remove** is behaviour-preserving, and the preservation is proven, not
  argued: the public-path pin was green before the fix, green after the
  removal, and the "references do not change what a page reports" pin holds
  on both sides — a scan that can only ever return a subset cannot change
  the set. Mutation: break the primary pattern, the pin goes red.
- The hiding-place argument: a broken scan that can never fail visibly
  lived here for as long as it did. Dead-but-live code is what these rows
  hunt; the clean end state is one scan, where it earns its keep.

**Decision: remove.** `Content::findLocalesBySourceId()` and its gated call
are gone (56 lines; both stacked docblocks leave with the method — the fix
had stacked its docblock onto the stale one, a cosmetic defect that leaves
with the code); `Content::getAvailableLocales()` states the
filename-is-the-signal rule in its docblock. The ENTRY side keeps its
secondary scan — entry filenames vary, and there the orphans are real
(pinned by `EntryFilenameTest` and
`EntryLocaleBehaviourTest::testSaveAsKeepsTheTranslationsReported`).

Tests: `ContentSourceIdScanTest` became `ContentLocaleReportingTest` — two
pins: the locale set comes from filenames alone (a reference changes
nothing), and `hasTranslation()` agrees with the report. Mutations: primary
locale pattern broken → red; the `index.md` default-locale arm silenced →
red. content.php 568 → 512 lines.
