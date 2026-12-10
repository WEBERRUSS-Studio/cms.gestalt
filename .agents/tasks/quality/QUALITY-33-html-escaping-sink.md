# QUALITY-33: HTML escaping has one sink — 213 `htmlspecialchars()` calls become one policy

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-10 — PR #135, merge commit `08611139`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `68f9bf3c` —
> token-level scan of `core/`, `modules/`, `extensions/`, `api/`, `panel/`, `site/` and the
> top-level PHP files: **213 `htmlspecialchars()` calls in 28 first-party files**
> (21 in `site/`, 3 in `core/`, 3 in `extensions/`, `panel/index.php`), `Html::e()` has
> **one** caller (`e()`, `core/helpers.php:179`), five flag dialects in use
> **Source:** architecture/codebase assessment 2026-12-10, output-encoding consistency item;
> continues the single-policy line of Decisions 0034/0035

`gestalt\Html::e()` exists so that "how does a value become safe to print" has one answer.
It had none: 207 of the 213 escaping calls in the product restate the policy at the call
site, and the restatements disagree.

| dialect (measured) | calls |
| --- | --- |
| `ENT_QUOTES`, no charset | 191 |
| `ENT_QUOTES \| ENT_HTML5, 'UTF-8'` | 14 |
| `ENT_QUOTES \| ENT_HTML5`, no charset | 5 |
| `ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8'` | 2 |
| `\ENT_QUOTES \| \ENT_SUBSTITUTE, 'UTF-8'` (the `password` gate's private `$e` closure) | 1 |

Since PHP 8.1 the *language default* is `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8, so the
dominant house shape is a downgrade from the default: it drops `ENT_SUBSTITUTE`, and
without substitution `htmlspecialchars()` returns an **empty string** for a malformed byte
sequence. Measured on the dev PHP 8.2:

```
htmlspecialchars("\xC3")                     => "\u{FFFD}"   (PHP default)
htmlspecialchars("\xC3", ENT_QUOTES)         => ""           (191 call sites)
```

A title, an `alt` text, a filename with one broken byte **vanishes from the page** — no
error, no log entry, no failing test. Two further measured facts:

- `core/utils/html.php` itself restates the flags at five more sites besides `Html::e()`
  (`attributes()`, the `textarea` tag, the list helpers) — the policy drifts inside the sink.
- `Str::markdown()` escapes with `ENT_HTML5` (apostrophe → `&apos;`), decodes with
  `htmlspecialchars_decode(…, ENT_QUOTES)` — which does **not** decode `&apos;` — and
  re-escapes: measured output on `main` is `<a href="/x">it&amp;apos;s here</a>`, a
  double-encoded entity in link labels and alt text.

## Subtasks

- [x] 1. **Red first** — `tests/core/HtmlEscapingSinkTest.php`, written before the change.
      Token-level scan (`token_get_all()`, so the docblock mention at
      `core/security/sanitizer.php:20` and string mentions are not calls), rules: no call
      outside `core/utils/html.php`; exactly one call in that file and it sits inside
      `Html::e()`; `Html::e($s) === htmlspecialchars($s)` for every sample; malformed input
      keeps its value and shows U+FFFD; `e()` and `Html::e()` agree. Non-vacuity pinned twice:
      the file walker must see >150 PHP files and all four of `core/`, `site/`, `panel/`,
      `extensions/`; a scratch fixture with one real call, one docblock mention and one string
      mention must yield exactly the real call's line. Red on the base tree: **4 failures,
      207 named call sites** (measured before any edit).
- [x] 2. **Fix the sink** — `Html::e()` becomes `htmlspecialchars($value ?? '', ENT_QUOTES |
      ENT_SUBSTITUTE, 'UTF-8')` with the decision written into its docblock (why
      `ENT_HTML5` is *out*: the `Str::markdown()` round trip), and the five other flag
      restatements inside the file go through `self::e()`.
- [x] 3. **Convert the call sites mechanically** — token-level rewriter
      (`/tmp/opencode/html_convert.php`, not committed): call → `Html::e(...)` in
      `gestalt`-namespaced code, `\gestalt\Html::e(...)` in package namespaces, `e(...)` in
      `site/` templates (the helper they already call `url()` from); an explicit `(string)`
      cast is kept where the old call relied on `htmlspecialchars()`'s implicit conversion; a
      call whose second argument is not an `ENT_*` set is **refused and reported**, not
      guessed. 207 calls in 27 files rewritten, `php -l` clean on every file.
- [x] 4. **The extensions follow** — `extensions/img-alt` one call, `extensions/password`
      three private `$e` closures (the fourth spelling) collapse onto `\gestalt\Html::e()`.
- [x] 5. **Behaviour proof that nothing else changed** — isolated instance per tree through
      the E2E harness (`tests/e2e/lib/instance.js`, seeded via the panel's own endpoints),
      frontend crawled from `/` one link level deep, bodies saved and compared:
      **55 routes, 55 byte-identical**, no PHP warning/notice/deprecated in any body, no
      double-encoded entity on either side.
- [x] 6. **Mutation-proven gates** (each red, each reverted): one raw call put back into
      `site/components/head.php` → the scan test fails naming `site/components/head.php`;
      `ENT_SUBSTITUTE` removed from the sink → two behaviour tests fail; a second raw call
      added inside the sink file → "exactly one" fails; all three restored green.
- [x] 7. **Decision record** — [0045](../../decisions/0045-html-escaping-has-one-sink-and-one-dialect.md)
      states the dialect, names the rejected alternatives (a ratchet baseline; the
      `ENT_HTML5` set this row first assumed; fixing flags per site) and keeps the measured
      numbers. `docs/developer-guide.md` § Conventions that bite gains the rule for anyone
      writing templates or packages.
- [x] 8. **The Markdown round trip pinned where Markdown lives** — `tests/core/utils/StrTest.php
      ::testMarkdownApostropheSurvivesTheEscapeDecodeReEscapeRoundTrip`: link label and alt
      text carry exactly one layer of escaping. Red on `main` naming the body
      (`<a href="/x">it&amp;apos;s here</a>`), green here (`>it&#039;s here</a>`), and
      `&amp;apos;`/`&amp;#039;` refused.

## Definition of Done

- [x] One `htmlspecialchars()` call in first-party PHP, inside `Html::e()`; the gate refuses a
      second one anywhere and is proven to see one.
- [x] The sink answers exactly what `htmlspecialchars($s)` answers — the policy is the language
      default, not an invented one, and malformed input is substituted, not deleted.
- [x] Rendered frontend unchanged: 55 crawled routes byte-identical against `main`.
- [x] PHPUnit **2 247 / 6 825 / 11 skipped**; E2E (panel, Playwright) **137 passed, 2
      skipped**; `php -l` clean on all 28 touched PHP files; no JS touched, so Jest is the
      unchanged 46 suites.
- [x] `changelog.md` entries, board row and board counts true against the table
      (`TaskBoardCountsTest` green).

## Limits of this row

- The rule covers **first-party PHP**. The panel's JS escaper (`panel/js/app.js
  escapeHtml()`) is a second, separate sink for a different context (single- *and*
  double-quoted attributes) and is already pinned by QUALITY-29's scan; unescaped attribute
  contexts recorded there (`app.js:4030`/`:4035`, `:5334`, `site/components/head.php:30-31`)
  are **not** closed here — they need context-aware escaping, not a flag change.
- `ENT_SUBSTITUTE` changes what a *malformed* value prints (U+FFFD instead of nothing). That
  is the point, but it means a site whose content already carries broken bytes now shows them.
  No such content exists in the tracked default content (55-route diff is empty).
- `api/` has zero escaping calls — JSON transport — so the row's scan surface covers `api/`
  for future calls only.
