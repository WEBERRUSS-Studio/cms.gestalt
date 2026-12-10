# QUALITY-38: An attribute is a place where a value becomes markup — and eight of them took content straight in

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-10 — PR #142, merge commit `9858bf28`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `82db95a3` —
> 101 `<?= … ?>` echoes inside quoted attributes over every PHP file under `site/`, classified by
> hand and by the gate in `tests/core/AttributeContextEscapingTest.php`; `url()` read at
> `core/helpers.php:47`; the eight sites listed below
> **Source:** the residual QUALITY-33 named and left. That row gave HTML escaping one sink and one
> dialect and converted the 213 `htmlspecialchars()` calls that existed — it could not see output
> that is **never** escaped, because a call-site scan has nothing to convert

Decision 0045 (QUALITY-33) settled *how* a value is escaped: one sink, `gestalt\Html::e()`,
spelled `e()` in templates, one dialect — PHP's own default written out. It settled it for the
calls that existed. It did not reach the templates that echo without escaping at all, and those
are invisible to a scan for `htmlspecialchars()`: the tree reports clean while an attribute is
open.

## Measured

101 echoes inside quoted attributes under `site/`:

| class | count | what it is |
| --- | --- | --- |
| through the sink | 28 | `e(…)` / `Html::e(…)` |
| developer literal | 23 | `url('/')`, `url('panel/')`, `Locale::urlFor('/about')` |
| **content-derived, emitted** | **8** | `url($x->get('image'))` inside `<img src="…">` |
| everything else | 41 | `__('…')` UI strings, locale codes, `$collection->url()`, site-config text, class modifiers decided by a comparison |

The eight are the finding, and they are one shape:

```php
<img src="<?= url($entry->get('image')) ?>" alt="<?= e($entry->title()) ?>">   // event.php:40
```

`url()` is `BASE_URL . '/' . ltrim($path, '/')` (`core/helpers.php:47`) — it encodes nothing. The
argument is a **content field**: an editor-entered image path. A quote in it closes the attribute
and everything after it is markup on a public page. Measured directly:

```text
value      x.jpg" onerror="alert(1)
url()      /x.jpg" onerror="alert(1)      ← two quotes reach the attribute
e(url())   /x.jpg&quot; onerror=&quot;alert(1)
```

The same template already escapes its `alt` with the sink — the `src` next to it did not. That is
the shape a row like QUALITY-33 leaves behind: the policy is right, and one call site in eight
never learned about it.

A ninth site matched the getter heuristic and is **not** a defect: `product.php [class]` decides
between two constant class names from `$entry->get('inStock') === 'true'`. The rule below therefore
counts a getter as content-derived only when its value is *emitted*, not when it only decides.

## What this row changes

- **Eight sites** wrapped in the sink: `<?= e(url($entry->get('image'))) ?>` (event, events,
  portfolio, portfolio-item, product, products, team, team-member).
- **`tests/core/AttributeContextEscapingTest.php`** — the gate, in two shapes because the two
  classes of site are not the same question:
  1. *A content-derived value in an attribute goes through the sink. Always.* No baseline, no
     allow-list. **Red first: eight failures on the shipped tree**, naming each site.
  2. *Everything else that is neither escaped nor a literal is recorded, and the record only
     shrinks* — `tests/baselines/attribute-context-echoes.txt`, 44 lines over 37 sites in five
     classes (UI strings, entity URLs, locale/router, site config, modifiers), each class with its
     reason in the header. A new site fails naming the line to add; a recorded one that is gone or
     has come to the sink fails as stale. That is the ratchet shape every other debt list here
     uses, and the reason for a baseline instead of a blanket rule: `__('pagination-older')` is not
     the same question as an editor's image path, and a gate that cannot tell them apart gets
     turned off.
- **Nothing else.** No product behaviour change, no template restructure, no new helper.

## Proof

- **Four mutations, each red:** a fixed site reverted → `event.php [src]` named; a new
  well-formed content attribute planted → `team.php [data-avatar]` named; a baseline line deleted →
  `blocks.php [class] $langClass — measured 1×, recorded 0×`; a new unescaped non-content echo →
  `head.php [data-new] $siteTitle — measured 1×, recorded 0×`. Restored → green (3 tests, 5
  assertions).
- **The fix is a no-op for ordinary values, measured:** the eight routes of an isolated instance
  crawled twice in the same tree — once with `site/` stashed, once with the fix — **byte-for-byte
  identical** (`diff -r`, 8 routes). The output changes only for a value carrying `& < > " '`,
  which is exactly the case the row exists for.
- **The blind spot is measured, not assumed.** Planting the new attribute *inside* an existing one
  produced `src="<?= e(…) ?> data-avatar="<?= url(…) ?>""`; the scanner read `src` as ending at
  the next quote, never saw the second echo, and the suite stayed green. A malformed plant is
  invisible by construction, and the gate's docblock now says so — a well-formed plant is caught.

## What stays open, measured

- **The panel's attributes are a separate scan.** Measured over `panel/js`: 202 attribute
  interpolations, 157 through `escapeHtml(`, 45 raw-looking. Spot-checked, two of the 45 are fine —
  `fieldsJson` is escaped at its assignment (`app.js:4356`) and `value="${code}"` is a locale code
  from config (`app.js:4831`) — so a regex gate would need to follow assignments, which is a
  parser's job and the lesson QUALITY-36 just paid for. Recorded here, not built: a panel gate
  would baseline the 45 with reasons, the same shape as this row's.
- **The 41 recorded sites keep their classes.** Each is acceptable for the reason in the baseline
  header (developer-trusted translations, model-built URLs from filename-validated slugs, locale
  codes from config, admin-set site text, constant class modifiers). The list may only shrink; if
  one of those reasons stops holding, the site moves to the sink in the same commit.
- **`$description` and `$pageTitle` in `head.php`** are admin-set site config echoed into
  `content="…"` and `<title>`. Recorded, not escaped: the panel that sets them is the same
  privilege level as the template, and escaping them would change the page for every site without
  closing a boundary. If that reasoning is ever wrong, the baseline line is the place to fix it.

## Definition of Done

- [x] Red first on the shipped tree: eight named sites, no baseline involved.
- [x] Four mutations proven red, restored green.
- [x] Byte-identical render proof over 8 routes, same tree, fix stashed vs applied.
- [x] The gate's blind spots written down where a reader of the test meets them.
- [ ] The row flips in table **and** file in the follow-up docs pass (board convention).
