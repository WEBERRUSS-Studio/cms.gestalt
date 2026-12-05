# PILLAR-04: Core hardening — remove domain logic from `core/`

> **Priority:** 🟠 P1 | **Status:** 🔵 Open — blocked by PILLAR-02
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
- [ ] 2. **Move in vertical slices, never in one sweep.** One domain per commit, each commit
      leaving the suite green. The first slice is the PILLAR-02 pilot module, not a new one.
- [ ] 3. **Touch the three wiring points every move needs**, and name them in the commit:
      `core/autoloader.php` (custom PSR-4 with lowercase-file support), `api/bootstrap.php`
      (class aliases — endpoints use no `use` statements), and the test mirror under
      `tests/core/`. A move that misses `bootstrap.php` shows up as a class-not-found in the
      panel, not in PHPUnit — the classic failure here.
- [ ] 4. **Compatibility:** class names in the `gestalt\` namespace are part of the plugin
      API surface (shipped plugins and third-party code call them). PILLAR-01's compatibility
      rule decides whether the FQCN changes; if it does, an alias with a deprecation note is
      the cheaper path before `0.1.0` (Decision
      [0023](../../decisions/0023-first-public-release-is-0-1-0.md)).
- [ ] 5. **No behaviour change in a move commit.** Pure moves; any fix found while moving is
      a separate commit, so `git log --follow` keeps proving the move.

## Definition of Done

- [ ] The classification table is committed (`.agents/notes/` is the right place) and the
      moves that were done match it.
- [ ] `php vendor/bin/phpunit` green after every commit in the branch (not just at the end).
- [ ] HTTP smoke on the worktree route: `/`, `/panel/`, one `api/` endpoint per touched
      resource — all as before, no URL changed.
- [ ] `git grep -n` for a moved class shows no second copy and no leftover `require`.
- [ ] PILLAR-05's boundary test passes with the new shape; the two counts (`core/` files,
      `core/` lines) are recorded before and after, so the reduction is visible.

## Deliberate limit

This task does **not** rewrite the classes it moves. Size reduction (`blueprint.php` at
1 313 lines, `auth.php` at 1 288, both above the 50-line-method rule's natural reach) is
separate work with its own tests; a move and a rewrite in one branch makes the review
impossible.
