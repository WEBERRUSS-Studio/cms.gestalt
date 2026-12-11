# 0055 — The storage seam stays open for a database driver; identity is not a path

**Date:** 2026-12-11
**Status:** accepted
**Deciders:** maintainer (the request, planning conversation 2026-12-11) + agent
(measurement, gate implementation, record)
**Related:** [0031](0031-name-the-layers-core-modules-extensions.md) (the three
pillars; Core knows shapes, never names), [0036](0036-same-field-concurrency-is-last-write-wins.md)
(dirty-field merge semantics), [0050](0050-content-format-is-yaml-frontmatter.md)
(the canonical content format), `project.md` (the database-hook promise),
`tests/core/ScaleTripwireTest.php` (the measured ceiling), issue #61

## Context

`project.md` promises that a database can attach *"as an extension hook without
altering the core"* when flat files outgrow their shape, and the tripwire test
names the trigger: bounds at 300 entries, failing means the promise is due to
be reopened — measured, not assumed. The question put to this record is
whether keeping that path open requires work *now*, and what it may cost.

Measured on `main` @ `4d5ccfb7` (2026-12-11): the Core side of the seam is
already real — router and renderer reach content only through the
`ContentProvider` shapes (`core/modules/content-provider.php`), and a second
provider declaration is refused at discovery. Inside `modules/content/src`,
however, the file store is woven into the domain classes: 30 matching
`scandir` lines across nine files (activity feed, revisions, trash, entry
filenames, page listing, the migrator), `CONTENT_*` constants spelled in the
store classes, and `Entry` loading/saving its own file in its constructor and
`save()`. Outside the module, eight measured leak sites reach paths directly:
`api/collections/duplicate.php` copies a collection directory,
`api/pages/create.php` and `api/pages/delete.php` build page/translation
paths, `api/collections/index.php` and `cli/commands/make-collection-command.php`
read `->directory()`, `api/trash/show.php` and the content-migrate command
spell `CONTENT_*` constants. Total measured coupling: 34 baseline entries,
96 matching lines (`tests/baselines/storage-coupled-sites.txt`).

Identity is likewise half-decided: the slug is parsed from the filename, the
locale from its suffix, cache keys hang on `mtime` — while a stable `___id`
already exists per entry/page and `save()` already merges only dirty fields
under one lock (Decision 0036's semantics, which a versioned DB update maps
to one-to-one). Left alone, every new feature that keys on a path or lists a
directory makes the later driver more expensive in exact proportion to how
useful the feature was.

## Decision

1. **Identity is not a path.** A content item *is* (collection, slug, locale,
   `___id`). Filename, directory and `mtime` are serialisation details of the
   current file driver. `Entry::getFilePath()` and the `directory()` accessors
   are marked as such in their docblocks; new features address content by
   collection/slug/locale and never key behaviour on a path or an mtime.

2. **Markdown stays canonical; a database is an optional driver inside the
   content module.** No DB is built now. When the tripwire trigger fires, the
   driver lands in `modules/content` (SQLite first, then PDO-backed stores),
   Core stays untouched and dependency-free, and export back to Markdown
   remains part of the seam — the portability that motivated flat files is
   not traded away. The trigger remains measured: `ScaleTripwireTest` bounds
   failing, or a concrete multi-writer requirement — never a calendar date.

3. **The measured coupling is frozen under a shrinking ratchet.**
   `tests/core/StorageBoundaryTest.php` + `tests/baselines/storage-coupled-sites.txt`
   pin every site above, per file and marker (`scandir`, `glob` inside the
   module, `content-const`, `path-accessor`). A new or grown site fails the
   suite naming the file; a shrunk site with a stale baseline line fails too,
   so a removal lands in the same change that removes it. Exceptions are
   baseline lines with a reason — a debt record, not an approval. The two
   files that define the constants (`api/bootstrap.php`, `cli/bootstrap.php`)
   are the gate's exempt entry points.

4. **Extraction is opportunistic and capped.** Whoever touches `Entry`,
   `Collection`, `Page`, `Search`, `Revision` or the activity feed pulls the
   touched file access into an internal file-store seam in the same PR —
   behaviour identical, public API unchanged, at most one seam per PR. There
   is no dedicated store-refactor project and no public store API until a
   second driver actually exists to shape it.

5. **New list-shaped features are queries, not callbacks.** New listing/search
   surfaces take a query description (collection, locale, status, period,
   limit/offset) with an in-memory implementation today, so a driver later
   translates them to SQL instead of inheriting `filter(callable)` chains.
   The existing `EntryList` callback surface is not retrofitted under this
   record.

## Consequences

- The database extension, if it ever comes, costs one driver behind an
  extracted seam instead of an operation across six classes and every
  endpoint that learned a path. Until it comes, the total price was one
  gate, one baseline and this page.
- The ratchet is the enforcement, not goodwill: `StorageBoundaryTest` runs
  in the canonical suite and bites in both directions, mutation-proven at
  introduction (planted `scandir` in an endpoint → red naming it; dropped
  baseline entry → red).
- `getFilePath()`/`directory()` keep working — templates and endpoints in
  the baseline depend on them — but they are documented as serialisation
  details, so new code treats them accordingly.
- If the baseline shows no shrink across three content-touching PRs, the
  extraction habit (point 4) is dropped and only the freeze (point 3)
  stays: 90 % of the protection for 10 % of the cost.
- Nothing in this record authorises DB code, a schema, dual-write, or a
  widening of the Core `ContentProvider` contract, which stays a read shape
  for router and renderer.

## Alternatives (briefly)

- **Build the database driver now:** rejected — the tripwire has not fired,
  and a driver built against today's access patterns would freeze yesterday's
  filesystem verbs into a public API.
- **Freeze a public store interface now:** rejected for the same reason; the
  seam earns its shape from a second implementation, not from a planning
  conversation. Internal extraction only.
- **Do nothing:** rejected — the eight outside leaks and 30 listing lines are
  the measured rate at which the future driver grows more expensive.
- **Hybrid read-index (Markdown writes, SQLite reads) pre-emptively:**
  rejected as a standing design; it is a legitimate *first* driver shape
  when the trigger fires, not preparation worth paying for in advance.
