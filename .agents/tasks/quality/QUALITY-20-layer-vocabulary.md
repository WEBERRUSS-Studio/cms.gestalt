# QUALITY-20: Shipped copy must name the layer "Extensions" (decision 0031)

> **Priority:** 🟡 P3 | **Status:** ✅ Merged 2026-12-08 — branch `fix/layer-vocabulary-landing`, merge commit `c123b305` — the line had never been flipped; corrected 2026-12-10 against the board table
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `56bc87b7`
> **Source:** `.agents/audits/2026-12-08-pillars-and-panel-refactor-review.md` § 3 F5

Decision [0031](../../decisions/0031-name-the-layers-core-modules-extensions.md) renamed the
old plugin layer — `core/` mechanics, `modules/` domains, `extensions/` hook behaviour — and
deleted the marketplace machinery rather than leaving it disabled (§ 5). Two shipped strings
still carried the old word:

```
site/templates/landing.php:87      ['label' => 'Plugins', 'url' => '']
content/00.landing/index.md:172    {"label": "Plugins", "url": ""}
```

The second is the one a visitor sees: the content file overrides the template default, so the
footer of a fresh install read **Plugins** — a word for a mechanism this product does not have.
Copy is how an integrator learns the model; the panel already says "Extensions".

Measured on rendered pages (Apache routes, worktree vs main checkout):

```
before  GET /cms.gestalt/index.php        >Plugins<
after   GET /worktrees/…/index.php        >Extensions<
```

## Subtasks

- [x] 1. **Red first**: `RepoHygieneTest::testShippedCopyCallsTheLayerByItsName` scans the
      tracked user-facing tree (`site/`, `panel/`, `content/`) for `\bplugins?\b` — named
      exactly the two files above.
- [x] 2. Change both strings to `Extensions`.
- [x] 3. Keep the scope honest: `.agents/**` and migration notes may use the old word when
      describing the rename. A gate that forbids talking about history trains people to skip
      gates.
- [x] 4. Check the neighbours instead of assuming: the sibling links' empty `url` renders as
      `href="#"` for all four entries (Documentation / Changelog / License identical) — a
      placeholder, not a broken link, so it is **not** part of this row.
- [ ] 5. **Merge** PR #68 (decision [0004](../../decisions/0004-merge-into-main.md)).

## Definition of Done

- [x] No `plugin` in shipped user-facing copy, enforced by a test.
- [x] Rendered footer verified on both routes.
- [x] PHPUnit green (2 049 tests / 6 004 assertions / 4 skipped).
- [ ] Merged.

## Notes

- The word survives in code comments where it explains the rename (`extension-installer.php:17`,
  `api/extensions/upload.php:17,26` about the deleted marketplace) — that is history, not copy,
  and the test's scope deliberately leaves it alone.
