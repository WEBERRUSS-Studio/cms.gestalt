# QUALITY-32: the hook registry described a vocabulary that is not the one the software fires

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-10 — PR #134, merge commit `348d8ddc`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `68f9bf3c` —
> a scan of every hook call site in `core/`, `modules/`, `extensions/`, `api/`, `site/` and the
> root entry points (215 PHP files): **42 call sites spelling their event as a string literal,
> covering 26 names, 21 of them declared nowhere**, while **17 of the 32 names declared in
> `core/events/hook-names.php` are dispatched and listened to by nothing at all**
> **Source:** architecture/codebase assessment 2026-12-10; Decision
> [0044](../../decisions/0044-hook-registry-lists-only-names-that-fire.md) records the choice

`core/events/hook-names.php` states its own job: *"Central registry of event/hook names used
throughout gestalt CMS. Using constants prevents typos and enables IDE autocompletion."* It is
also the only catalogue that exists — `grep -rl entry.updated docs/` and
`grep -rl entry.afterSave docs/` are both empty, so an extension author who wants to know what
they can subscribe to reads that one file. Measured, it was wrong in both directions at once.

## The two failures, measured

| direction | count | worst case |
| --- | --- | --- |
| fired or subscribed, **declared nowhere** | 21 names, fired at 42 call sites by string literal | `entry.created` (`api/entries/create.php:256`), `page.updated` (`api/pages/update.php:188`), `auth.login` (`api/login.php:66`), `update.applied` (`core/update/update-applier.php:364`), `entry.duplicated`, `entry.restored`, `entry.revisionRestored`, `entry.translated`, `entry.translation_deleted`, `page.translated`, `page.translation_deleted`, `extension.activated/deactivated/uninstalled`, `cms.extensions_loaded`, `update.checked`, `update.failed` |
| declared, **never fired, never listened to** | 17 of 32 | `ENTRY_AFTER_SAVE = 'entry.afterSave'`: the constant appears exactly once in the whole tree — its own declaration — while `entry.updated`, which is not in the registry at all, is what actually runs |

The second row is the one that bites. An author who reads the registry and writes
`Events::on(HookNames::ENTRY_AFTER_SAVE, …)` gets a listener that never wakes up, and `Events`
has no complaint about a name nobody dispatches: **no error, no log line, no test**. The ten
near-duplicates are the dangerous subset — `entry.beforeSave`/`afterSave`/`beforeDelete`/
`afterDelete` next to a real `entry.created`/`updated`/`deleted`, `extension.beforeActivate`/
`afterActivate` next to a real `extension.activated`, `page.beforeSave`/`afterSave` next to a
real `page.created`/`updated`.

The literal half is what made the split possible: a name typed at the call site never has to
exist anywhere, and a misspelling (`Events::dispatch('entry.upated', …)`) is a silent no-op.
`CoreBoundaryTest`'s rule 5 already refuses that inside `modules/` and `extensions/` — but it
scans those two layers only, so `api/`, where most of these events fire, was ungoverned.

## Subtasks

- [x] 1. **Red first** — `tests/core/HookNameRegistryTest.php` (new, 5 tests). On the untouched
      tree both contract rules are red, listing the 42 literal sites and the 17 unfired names.
- [x] 2. **Rule 1 — no hook call site spells its event as a string literal.** 42 sites converted
      to `HookNames::…` constants across `api/` (16 sites, 13 endpoints), `core/` (23),
      `modules/content` (3). The 13 endpoints get an explicit `use gestalt\HookNames;` —
      `HookNames` is deliberately **not** added to the `api/bootstrap.php` alias seam, which
      0038/ARCH-11 keep as shrinking debt; an explicit import is also where ARCH-11 ends up.
- [x] 3. **Rule 2 — every declared name fires.** The 17 unfired names are **deleted**, not
      baselined: `ENTRY_/PAGE_/EXTENSION_*` near-duplicates (10), `COLLECTION_*` create (2),
      `BLUEPRINT_*_PARSE` (2), `CMS_BOOTSTRAP`/`CMS_SHUTDOWN` (2), `FILE_BEFORE_UPLOAD` (1).
      Provable inertness: each appears in the whole tree exactly once — its own declaration —
      and in no extension, template, doc or panel file. Re-adding one needs a dispatch.
- [x] 4. **The values are pinned separately from the names.** `tests/core/events/HookNamesTest.php`
      rewritten (it was 29 per-constant asserts, in German, naming the deleted constants): the
      complete **name → string map** is asserted as one array, because the string is what an
      extension binds to — renaming one is a compatibility act and must show up as an edit to a
      map, not as a renamed constant. Plus: no two constants may answer the same string, and the
      `{domain}.{action}` shape rule is kept.
- [x] 5. **Two values keep their older spelling** — `cms.extensions_loaded`,
      `entry.translation_deleted`, `page.translation_deleted` use `_` where the pattern says
      camelCase. Named in the class docblock, not renamed: that rename is a wire-contract change
      and needs its own decision record (pre-1.0, but the extensions `img-alt` already binds to
      `content.markdown`, so the vocabulary is live for third parties before the first release).
- [x] 6. **Non-vacuity, four measurements** (all red, all reverted): one literal call put back in
      `core/entries/field-registry.php` → rule 1 red; `ENTRY_AFTER_SAVE` declared again with
      nothing firing it → rule 2 red; `PAGE_UPDATED = 'page.saved'` → the map pin red; two
      constants answering `'api-token.created'` → the duplicate-string test red. The scanner's own
      shape coverage is pinned by a fixture (`testTheScannerSeesEveryCallShapeTheCodeUses`):
      static `Events::`, `ExtensionManager::instance()->dispatchEvent/filterEvent`, a fully
      qualified `\gestalt\HookNames::`, a multi-line argument list, a listener registration — and
      it must **not** invent a hook site from `preg_match('/on/', $x)`.
- [x] 7. **The registry is now pointed at from the developer guide** (Extensions section): where
      the vocabulary lives, that both directions are tested, the subscribe example with the
      constant, and that a package may add its own names through its manifest `hooks` key
      (Decision 0037, enforced by `CoreBoundaryTest` rule 5).

## Definition of Done

- [x] The registry and the fired vocabulary are the same set: **36 names, all fired, zero literal
      call sites in first-party PHP** (`core/events/hook-names.php` = 15 kept + 21 added, 17 deleted).
- [x] `php vendor/bin/phpunit` green — 2 220 tests (29 old value asserts replaced by one map pin,
      +5 registry tests), and PHPStan is clean, which it must be: PHPStan sees `core/` where the
      constants are used.
- [x] Full panel E2E green on the branch (the specs drive `login`, `entry`, `page`, `trash`,
      `revision` and `extension` endpoints — the very files whose dispatch calls changed).
- [x] Decision [0044](../../decisions/0044-hook-registry-lists-only-names-that-fire.md) recorded;
      changelog entry; board row and both count sentences true against the table.

## Limits of this row

- The registry describes **where events fire today**: most content lifecycle events are fired by
  the **endpoints**, not by the domain (`api/entries/update.php:283` fires `entry.updated`;
  `Entry::save()` fires nothing). Moving a lifecycle event to the layer that owns the operation
  is real behaviour work with a double-dispatch risk and belongs with the row that moves domain
  policy out of `api/entries/create.php` — it is named here so nobody mistakes the current
  placement for the intended one.
- The unfired names are **deleted, not implemented**. Some describe genuinely useful seam points
  (`entry.beforeSave`, `cms.shutdown`, `file.beforeUpload`, `collection.afterCreate`). Deleting
  them says: we do not advertise a contract we do not keep. Implementing one means firing it at
  the place that owns the operation, behind a test, and adding it back to the pinned map.
- The scanner reads call shapes (`Events::`/`ExtensionManager` methods), not data flow. A hook
  fired through a variable name — a genuinely dynamic name — is invisible to it, and the test says
  so instead of pretending otherwise.
- The three snake_case values stay as they are.
