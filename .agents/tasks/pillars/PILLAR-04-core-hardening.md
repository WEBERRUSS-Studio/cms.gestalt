# PILLAR-04: Core hardening — remove domain logic from `core/`

> **Priority:** 🟠 P1 | **Status:** ✅ Complete — 2026-12-06. Both move slices landed and merged (slice 0 = shop, PR #22; slice 1 = content bundle → `modules/content/`, PR #36, `b3f8686f`); the exit clause — PILLAR-08 emptying the boundary-test allow-list — is discharged (Group A PR #50; Groups B+C on branch `refactor/pillar-08-groups-bc`, content-provider contract via ModuleRegistry). The `auth.php` split stays deferred per 0031 § 3 — recorded under "Remaining", not a DoD clause of this row.
> **Created:** 2026-12-03 | **Evidence base:** `2e77516` | **Depends on:** PILLAR-02

`project.md` wants the Core to hold parsing, routing, discovery, registry and the event bus,
and nothing else. Measured at `2e77516`, `core/` is **64 tracked files / 25 294 lines** and
the largest classes in it are feature domains, not infrastructure:

| File | Lines | Character |
| --- | --- | --- |
| `core/update/updater.php` | 1 402 | domain (self-update) |
| `core/entries/blueprint.php` | 1 313 | domain |
| `core/security/auth.php` | 1 288 | infrastructure + domain (panel users) |
| `core/entries/entry.php` | 1 235 | domain |
| `core/plugins/plugin-manager.php` | 1 163 | infrastructure (extension layer) |
| `core/entries/collection.php` | 774 | domain |
| `core/entries/search.php` | 607 | domain |
| `core/pages/page.php` | 571 | domain |
| `core/content/content.php` | 565 | domain |

Reproduce:

```bash
git ls-files core | xargs wc -l | sort -rn | head -14
```

---

## Subtasks

- [x] 1. **Classify before moving.** One table, one row per file in `core/`, marked
      *infrastructure* / *domain* / *split*. The test of "infrastructure" is concrete: it
      would be useful to a system with different content types. `utils/`, `security/`,
      `cache/`, `events/`, `log/`, `i18n/`, `autoloader` mostly pass; the `entries/` and
      `pages/` trees mostly do not.
      **Landed 2026-12-05:** `.agents/notes/pillar-04-core-classification.md` — 48 infra /
      15 domain (the content bundle → `modules/content/`) / 1 split (`auth.php`, deferred per
      0031 § 3). The board's "first slice = the PILLAR-02 pilot module" is already satisfied:
      shop moved whole in PR #22, so the remaining move wave is the bundle.
- [x] 2. **Move in vertical slices, never in one sweep.** One domain per commit, each commit
      leaving the suite green. The first slice is the PILLAR-02 pilot module, not a new one.
      **Landed:** slice 0 = shop (PILLAR-02, PR #22); slice 1 = the content bundle — 15 files /
      8 078 lines in one commit (`d6870b1e` on `pillars/PILLAR-04`, PR #36), suite green
      (1 720 / 5 100 / 4 skipped). No move wave remains in the classification table; the
      residue is wiring (subtask 3 + "Remaining after slice 1").
- [x] 3. **Touch the three wiring points every move needs**, and name them in the commit:
      `core/autoloader.php` (custom PSR-4 with lowercase-file support), `api/bootstrap.php`
      (class aliases — endpoints use no `use` statements), and the test mirror under
      `tests/core/`. A move that misses `bootstrap.php` shows up as a class-not-found in the
      panel, not in PHPUnit — the classic failure here.
      **Landed in `d6870b1e`:** (1) autoloader Fallback 3 — a manifest-discovered module's
      `src/` tree resolves its classes by basename, keyed by file shape, never by module name;
      core resolution still runs first, pinned by `tests/core/AutoloaderTest.php` (new).
      (2) `api/bootstrap.php` needed **no change** — the aliases trigger `class_exists()`,
      which the autoloader now resolves from the module; verified on the worktree route, not
      assumed (all eight API endpoint families answer their envelopes — HTTP smoke below).
      (3) Test mirror: 20 files → `tests/modules/content/` (namespace
      `gestalt\tests\modules\content`); `FieldRegistryTest`/`FieldGroupRegistryTest` stay —
      the registries they test stay in Core. (4) `bin/publish-paths.txt`: `release modules`
      already present (PILLAR-02) — verified. (5) `CoreBoundaryTest` allow-list: the 8
      measured wiring references listed with `removedBy: PILLAR-04` and a per-entry why.
- [x] 4. **Compatibility:** class names in the `gestalt\` namespace are part of the plugin
      API surface (shipped plugins and third-party code call them). PILLAR-01's compatibility
      rule decides whether the FQCN changes; if it does, an alias with a deprecation note is
      the cheaper path before `0.1.0` (Decision
      [0023](../../decisions/0023-first-public-release-is-0-1-0.md)).
      **Decided and landed:** FQCNs stay `gestalt\` — the move is pure (git records the 15
      source files as 100% renames). `0.1.0` is unreleased (Decision 0023), so the class names
      are not yet a public contract; a namespaced rewrite, if ever, is a post-`0.1.0` decision
      with deprecation aliases. Recorded in the classification note's slice-1 decisions.
- [x] 5. **No behaviour change in a move commit.** Pure moves; any fix found while moving is
      a separate commit, so `git log --follow` keeps proving the move.
      **Landed:** the two fixes the move required landed before it as separate commits —
      `89bef5db` (the three site-path fallbacks anchored at BASE_PATH/constants instead of
      `__DIR__`) and `d4c6aa6e` (URL tests made order-independent of the process-wide
      `BASE_URL`). The move commit itself changes no behaviour: 100% renames for the source
      files, suite green before and after.

## Remaining after slice 1 (follow-up — the row stays open)

The allow-list carries 8 measured core→domain **wiring** references: `router.php` ×4
(Page, Site, Collection, Entry), `template/renderer.php` ×3 (Page, Site, Collection),
`events/bootstrap.php` ×1 (Site). They are not domain logic living in Core — they are the
front-controller and renderer still naming the domain model directly. Removing them needs a
mechanism that does not exist yet (module-registered routes, or a dependency the renderer
accepts instead of the `Page` type). Per
`.agents/memory/core-boundary-test-measures-pillar-04-moves.md` the entries carry
`removedBy` naming the row that removes them (`PILLAR-04` at slice 1; `PILLAR-08` since
the row opened 2026-12-06) and leave when the decoupling lands; the stale-entry test keeps them
honest until then — an entry may not stay listed once its violation is gone.
**Landed 2026-12-06:** the decoupling is its own board row —
[PILLAR-08](PILLAR-08-wiring-decoupling.md) — and the 8 allow-list entries are
re-pointed to `removedBy: PILLAR-08` in the same commit that creates the row file: the
expiry glob in `testAllowListEntriesNameTheirRemovingTask` resolves
`.agents/tasks/*/PILLAR-08*.md`, so a re-point without the file fails the suite. This row
closes when PILLAR-08 empties the allow-list. Also still deferred per
0031 § 3: the `auth.php` split — it stays on this row, not on PILLAR-08.

**Closed 2026-12-06:** PILLAR-08 discharged the closure clause — the allow-list
is empty (Group A removed the dead events-bootstrap reference, PR #50;
Groups B+C moved the router's four and the renderer's three references
behind the `gestalt\ContentProvider` contract the content module declares in
its `module.json`, branch `refactor/pillar-08-groups-bc`). The `auth.php` split
remains deferred per 0031 § 3 — this row's "Deliberate limit" puts rewrites out
of scope, so a future row should claim it if it is ever picked up.

## Definition of Done

- [x] The classification table is committed (`.agents/notes/` is the right place) and the
      moves that were done match it. — Table landed via PR #29; slice 1 moved exactly the 15
      files it names, following its slice plan.
- [x] `php vendor/bin/phpunit` green after every commit in the branch (not just at the end).
      — `2cbc63e7` 1 718/5 062; `89bef5db` 1 718/5 062 (re-measured 2026-12-06 in a detached
      worktree); `d4c6aa6e` 1 718/5 062; `d6870b1e` **1 720/5 100/0 failures/4 skipped**
      (+2 AutoloaderTest).
- [x] HTTP smoke on the worktree route: `/`, `/panel/`, one `api/` endpoint per touched
      resource — all as before, no URL changed. — Worktree Apache route: `index.php` 200
      (real HTML through Router → Page/Site/Content), `panel/` 200 (CSRF meta injected), and
      pages / entries / collections / search / revisions / trash / blueprints / site each
      answer 401 with the house JSON envelope unauthenticated. No URL changed.
- [x] `git grep -n` for a moved class shows no second copy and no leftover `require`. —
      Every moved file exists exactly once under `modules/content/src/`; no `require` of an
      old path remains. (Basename collisions with pre-existing `api/` endpoints —
      `api/search.php`, `api/site.php`, `api/pages/blueprint.php` — are distinct files.)
- [x] PILLAR-05's boundary test passes with the new shape; the two counts (`core/` files,
      `core/` lines) are recorded before and after, so the reduction is visible. —
      Boundary test green with the 8-entry allow-list (`removedBy: PILLAR-04`). Counts:
      **67 files / 25 902 lines → 52 files / 17 824 lines** (`d4c6aa6e` → `d6870b1e`); the
      15-file delta is exactly the bundle. Recorded in the classification note too.

## Deliberate limit

This task does **not** rewrite the classes it moves. Size reduction (`blueprint.php` at
1 313 lines, `auth.php` at 1 288, both above the 50-line-method rule's natural reach) is
separate work with its own tests; a move and a rewrite in one branch makes the review
impossible.
