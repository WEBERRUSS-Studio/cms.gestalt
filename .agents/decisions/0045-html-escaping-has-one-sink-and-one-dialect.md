# 0045 — HTML escaping has one sink, and its dialect is PHP's own default

**Date:** 2026-12-10
**Status:** accepted
**Deciders:** the agent chose the dialect from measurement (the language default is
the only dialect that survives both the malformed-input case and the Markdown
round trip) and implemented the conversion; the rule itself is the shape
`ApiGateCoverageTest` and `CoreBoundaryTest` already use
**Related:** QUALITY-33 (the HTML-escaping sink row on the quality board, ops zone),
Decision [0034](0034-sanitising-policy-is-single-and-dependency-free.md),
Decision [0035](0035-content-field-is-markdown-not-html.md),
`core/utils/html.php` (`Html::e`), `core/helpers.php` (`e()`),
`tests/core/HtmlEscapingSinkTest.php` (new)

## Context

Sanitising (which markup survives) is one policy, in one place — Decision 0034,
`Sanitizer`. Escaping (how a value becomes safe to print) was supposed to be one
sink too: `gestalt\Html::e()` exists, and `e()` in `core/helpers.php` is its
template-facing spelling.

Measured on `main` @ `68f9bf3c` (2026-12-10, token-level scan over `core/`,
`modules/`, `extensions/`, `api/`, `panel/`, `site/` and the checkout's own
top-level PHP files): **213 `htmlspecialchars()` calls in 28 first-party files** —
21 site files, 3 core files, 3 extension files, `panel/index.php`. `Html::e()`
itself had **one caller in the whole tree** (`e()`). So the sink existed and
nothing used it: the escaping policy was decided at every call site, and the call
sites disagreed. Five dialects measured:

| shape | calls |
| --- | --- |
| `ENT_QUOTES`, no charset | 191 |
| `ENT_QUOTES \| ENT_HTML5, 'UTF-8'` | 14 |
| `ENT_QUOTES \| ENT_HTML5`, no charset | 5 |
| `ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8'` | 2 |
| `\ENT_QUOTES \| \ENT_SUBSTITUTE, 'UTF-8'` (the `password` gate's own `$e` closure) | 1 |

The dialects are not cosmetic, and the dominant one is a **downgrade from the
language default**. Since PHP 8.1 the default flags are
`ENT_QUOTES | ENT_SUBSTITUTE` with charset `UTF-8`; writing `ENT_QUOTES` by hand
drops `ENT_SUBSTITUTE`, and without substitution `htmlspecialchars()` answers an
empty string for a malformed byte sequence. Measured:

```
htmlspecialchars("\xC3")                              => "\u{FFFD}"   (PHP default)
htmlspecialchars("\xC3", ENT_QUOTES)                  => ""           (191 call sites)
```

So on 191 of 213 sites a title, an `alt` text, a filename or a product name with
one broken byte **disappears from the page** — no error, no log line, no failing
test. That is the failure mode the sink is supposed to make impossible, and a
second defect came out of the same measurement: `Str::markdown()` escaped with
`ENT_HTML5` (which spells the apostrophe `&apos;`), then decoded with
`htmlspecialchars_decode(…, ENT_QUOTES)` — which does **not** decode `&apos;` —
and re-escaped. Result, measured on `main`:

```
Str::markdown("Read [it's here](/x)")  =>  <a href="/x">it&amp;apos;s here</a>
```

a double-encoded entity in link labels and alt text on every rendered page that
carries an apostrophe inside Markdown.

## Decision

**One sink, one dialect, and the dialect is PHP's own default.**

1. **`gestalt\Html::e()` is the only escaping call in first-party PHP.** No file
   outside `core/utils/html.php` may call `htmlspecialchars()`; inside that file
   there is exactly one such call and it sits inside `Html::e()` — the rest of
   the class escapes through `self::e()` like any other caller. Templates write
   `e($value)`, PHP classes write `Html::e($value)`; two spellings, one policy.
2. **The sink is `htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`**
   — the PHP default written out, with the single quote added. The pin is
   `Html::e($s) === htmlspecialchars($s)` for every sample, so the rule a reader
   has to remember is: *the sink does what PHP does*, and the only thing the sink
   adds is that the decision is in one place.
3. **`ENT_HTML5` is deliberately not part of the policy.** It is what broke the
   Markdown escape→decode→re-escape round trip; `&#039;` (the default) survives
   that round trip, `&apos;` does not.
4. **The rule is a test, not prose**: `tests/core/HtmlEscapingSinkTest.php`
   scans at token level (`token_get_all()`), so a docblock that *names* the
   function — `core/security/sanitizer.php:20` does — is not a call, and neither
   is a string containing it. It also pins the behaviour: malformed input comes
   back with U+FFFD instead of an empty string, and `e()` and `Html::e()` agree.

## Rejected alternatives — recorded with the cost

- **A baseline list of the 207 outside-sink calls, ratcheting like
  `file-length.txt`.** Cost: the dialect stays per call site, so the 191
  `ENT_QUOTES` sites keep deleting malformed values. The ratchet shape is right
  for size (where "today's number" is the honest record) and wrong for a policy
  question that has one correct answer. The conversion is mechanical and ran
  mechanically: 207 calls rewritten by a token-level script, nothing hand-edited.
- **`ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5` — the summary this row started from
  named that flag set.** Cost, measured: `ENT_HTML5` changes `'` to `&apos;`
  everywhere in the rendered output and breaks `Str::markdown()`'s decode step
  (the `&amp;apos;` defect above). Rejected on measurement, not taste.
- **Adding `htmlspecialchars()` calls with correct flags at every site instead of
  a sink** (the "just fix the flags" reading). Cost: 207 places to re-fix, and
  nothing refuses the 208th. This is exactly the failure class Decision 0034
  closed for sanitising.

## Consequences

- **Rendering did not change.** Proof, not assumption: an isolated instance of
  each tree (`tests/e2e/lib/instance.js` harness, seeded through the panel's own
  endpoints), the frontend crawled from `/` one link-level deep, and the
  responses compared byte for byte — **55 routes, 55 byte-identical**, zero PHP
  notices, zero double-encoded entities on either side. Where a site used
  `ENT_HTML5` its values contained no apostrophe on those routes; the
  `Str::markdown()` change from `&amp;apos;` to `&#039;` is a visible *fix* in
  content that carries an apostrophe in a link label or alt text.
- **A new first-party `htmlspecialchars()` call is red CI**, naming file and line.
  Mutation-proven both ways: one raw call put back into `site/components/head.php`
  → red, naming the site; a second call inside the sink file → red ("exactly one");
  the sink's `ENT_SUBSTITUTE` removed → red on two behaviour tests.
- **Extensions follow the same rule**: `extensions/img-alt` and
  `extensions/password` now escape through `\gestalt\Html::e()`; the gate's three
  private `$e` closures (a fourth dialect spelling) are gone. An extension that
  wants its own escaper is restating the product's policy — the sink is Core, and
  Core is loadable from a package (Decision 0031).
- **The panel's JS escaper is a separate sink and stays one** (`panel/js/app.js
  escapeHtml()`): it escapes `& < > "` and `'` on purpose because panel markup
  lands in single- *and* double-quoted attributes. PHP's `ENT_QUOTES` matches
  that intent for the PHP side; `ENT_HTML5`'s `&apos;` is legal in HTML5 but is
  not what `htmlspecialchars_decode()` reads back, which is another reason it is
  out of the policy.
- The number stays in this record so the next escaping question starts from a
  measurement: 213 calls / 28 files / 5 dialects at `main` @ `68f9bf3c`, 207
  converted, one call left, in `core/utils/html.php`.
