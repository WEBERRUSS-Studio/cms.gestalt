# 0044 — The hook registry lists only names that fire; a hook name is spelled by a constant, not a string

**Date:** 2026-12-10
**Status:** accepted
**Deciders:** agent (scoped session autonomy, reasons recorded) — the maintainer may
re-open; the record then gets a successor, not an edit
**Related:** QUALITY-32
(`.agents/tasks/quality/QUALITY-32-hook-name-registry-is-the-vocabulary.md`), Decision
[0037](0037-module-manifests-may-declare-hook-names.md) (a package may add names through its
manifest `hooks` key), Decision [0031](0031-name-the-layers-core-modules-extensions.md) (the
three pillars — hooks are how extensions deliver behaviour), Decision
[0023](0023-first-public-release-is-0-1-0.md) (the vocabulary ships with the first public
release, so what it promises is decided before then);
`tests/core/HookNameRegistryTest.php`, `tests/core/events/HookNamesTest.php`,
`CoreBoundaryTest` rule 5 (the package-layer half of the same rule, already in place)

## Context

`core/events/hook-names.php` describes itself as the *"Central registry of event/hook names used
throughout gestalt CMS"*. It is also the only catalogue that exists: `grep -rl entry.updated docs/`
and `grep -rl entry.afterSave docs/` are both empty, so an extension author asking "what can I
subscribe to?" reads that file and nothing else.

Measured 2026-12-10 on `main` @ `68f9bf3c`, scanning every hook call site in `core/`, `modules/`,
`extensions/`, `api/`, `site/` and the root entry points (215 PHP files):

- **42 call sites spell their event as a string literal**, covering 26 distinct names; **21 of
  those names are declared nowhere** — `entry.created` (`api/entries/create.php:256`),
  `page.updated` (`api/pages/update.php:188`), `auth.login` (`api/login.php:66`),
  `update.applied` (`core/update/update-applier.php:364`), plus `entry.duplicated`,
  `entry.restored`, `entry.revisionRestored`, `entry.translated`, `entry.translation_deleted`,
  `page.translated`, `page.translation_deleted`, `extension.activated/deactivated/uninstalled`,
  `cms.extensions_loaded`, `update.checked`, `update.failed`.
- **17 of the 32 declared names are never dispatched and never subscribed to** by any first-party
  file. The worst case is `ENTRY_AFTER_SAVE = 'entry.afterSave'`: the constant occurs exactly once
  in the whole tree — its own declaration — while `entry.updated`, which the registry does not
  contain, is what actually runs.

The second fact is the one with teeth. `Events` does not complain about a name nobody dispatches,
so subscribing to a declared-but-dead hook produces no error, no log line and no failing test —
silence. Ten of the seventeen are near-duplicates of a name that does fire under a different
spelling (`entry.beforeSave`/`afterSave`/`beforeDelete`/`afterDelete` beside the real
`entry.created`/`updated`/`deleted`; `extension.beforeActivate`/`afterActivate` beside the real
`extension.activated`; `page.beforeSave`/`afterSave` beside the real `page.created`/`updated`),
which is worse than an absent name: the registry invites the wrong choice.

The first fact is how the split happened at all: a name typed at the call site never has to exist
anywhere, and a misspelling is a silent no-op. `CoreBoundaryTest` rule 5 already refused that
inside `modules/` and `extensions/` — against exactly this registry — but it scans those two
layers only, so `api/`, where most of these events fire, was ungoverned.

## Decision

**Two rules, both enforced by `tests/core/HookNameRegistryTest.php`:**

1. **A hook name is spelled by a constant, never by a string literal.** Every
   `Events::`/`ExtensionManager` call site in first-party PHP passes
   `HookNames::SOMETHING` (or a variable, where the name is genuinely dynamic and the rule says it
   cannot judge it). The 42 existing literals are converted; the scan covers `core/`, `modules/`,
   `extensions/`, `api/`, `site/` and the root entry points — the complement of rule 5's surface,
   so the two together cover the tree.
2. **The registry advertises only names that fire.** A declared name that nothing dispatches and
   nothing subscribes to is a broken contract, not a roadmap item: the 17 are **deleted**, not
   baselined, not kept "for later". Adding such a name back is refused by the test; keeping one
   requires firing it.

Supporting choices:

- **The values are pinned separately from the constant names.** `HookNamesTest` asserts the
  complete *constant → string* map as one array. The string is what an extension binds to; a
  rename must appear as an edit to that map, never as a side effect of tidying a PHP constant
  name. No two constants may answer the same string.
- **Values that drift from `{domain}.{action}` stay as they are** — `cms.extensions_loaded`,
  `entry.translation_deleted`, `page.translation_deleted`. They are named in the class docblock
  instead of renamed, because the wire name is the third-party contract and `img-alt` already
  shows the vocabulary is live for packages before the first release. A rename needs its own
  record, with the compatibility story written down.
- **The endpoints import the class explicitly** (`use gestalt\HookNames;` in 13 files).
  `HookNames` is deliberately *not* added to the `api/bootstrap.php` alias seam: 0038 keeps that
  seam as counted, shrinking debt, and ARCH-11's direction is explicit imports anyway.
- `docs/developer-guide.md` now points at the registry, states both guarantees, and gives the
  subscribe example with the constant — the catalogue is only useful if someone is told it exists.

## Consequences

- The registry is **36 names, every one fired, zero literal call sites**. What an author reads is
  what the software does, and the suite refuses both ways of losing that again.
- Seventeen advertised-but-dead seam points are gone: `entry.beforeSave`/`entry.afterSave`/
  `entry.beforeDelete`/`entry.afterDelete`, `collection.beforeCreate`/`collection.afterCreate`,
  `blueprint.beforeParse`/`blueprint.afterParse`, `extension.beforeActivate`/`afterActivate`/
  `beforeDeactivate`/`afterDeactivate`, `page.beforeSave`/`page.afterSave`, `file.beforeUpload`,
  `cms.bootstrap`, `cms.shutdown`. Any of them may come back **as a dispatch**: firing
  `entry.beforeSave` in the operation that saves an entry is a legitimate change, and this record
  is the place that says the current placement — most content lifecycle events fired by the
  endpoints, not by the domain — is described, not endorsed. That move belongs with the row taking
  domain policy out of `api/entries/create.php`.
- Deleting pre-release constants is compatible here because nothing referenced them: each occurred
  once in the whole tree (its own declaration) and zero times in `extensions/`, `site/`, `docs/`,
  `panel/`. A third-party extension that had subscribed to one of these names was already
  receiving nothing; it now gets a fatal on the constant, which is louder than silence and is the
  point.
- The rule has a stated blind spot: the scanner reads call shapes, not data flow, so a hook fired
  through a variable name is invisible to it. The test says so rather than pretending the
  vocabulary is fully machine-checked.
