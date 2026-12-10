# QUALITY-15: Give the Markdown parser a measured boundary — and stop it mangling `_`

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-08 — branch `fix/quality-15-markdown-parser-boundary`, merge commit `3e311951` — the line had never been flipped; corrected 2026-12-10 against the board table
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `13795134`
> **Source:** `.agents/audits/2026-12-07-content-pipeline-sanitizer-markdown-render.md` F6

`Str::markdown()` (`core/utils/str.php:116-237`) is a hand-written subset parser, and it is the
render path of every `markdown` and `content` field — the only two call sites outside Core are
`modules/content/src/content/field.php:119-125` (`Field::html()`, both branches) and
`modules/content/src/content/content.php:547-551` (`Content::markdown()`). Measured in this tree,
what it does to ordinary editorial text:

| Eingabe | Ausgabe |
| --- | --- |
| `Der Feldname heisst entry_name und page_slug.` | `entry<em>name und page</em>slug` |
| `1. erster` / `2. zweiter` | one `<p>` — no ordered lists |
| `\| a \| b \|` | literal text — no tables |
| `> ein Zitat` | `&gt; ein Zitat` — no blockquotes |
| fenced code block | paragraph — no code blocks, inline backticks only |
| `- a` / `  - b` | two flat `<li>` — nesting lost |

The first row is a defect, not a limitation: the `_`-emphasis rule (`:199`) has no word-boundary
condition, so it rewrites every identifier with an underscore — in a CMS whose vocabulary *is*
slugs (`entry_name`, `page_slug`, `field_name`). The other five are undeclared limitations:
`tests/core/utils/StrTest.php` asserts headings, `<hr>`, `**` and `*`, and none of the six cases
above either way, so CI cannot see the boundary.

XSS-wise the parser is sound and must stay as careful as it is: it escapes HTML before any
inline rule (`:195`), and it decides image and link schemes on the control-char-stripped form
(C16, `:211`, `:226`).

## Subtasks

- [ ] 1. **Red test for the mangling**: `Der Feldname heisst entry_name und page_slug.` must
      render without `<em>`. Add the neighbouring shapes too (`snake_case_case`, a lone `_`,
      `__bold__` which must still become `<strong>`, and `*emphasis*` which must keep working).
- [ ] 2. **Bind `_`-emphasis to word boundaries** (`str.php:199`) without touching the `*` rule
      or the escape-first order at `:195`. Prove non-vacuity by reverting the regex and watching
      subtask 1 fail.
- [ ] 3. **Assert the boundary as behaviour**, one test per construct from the table: ordered
      list, table, blockquote, fenced code, nested list. Each test states either the supported
      output or the literal-text output — the point is that CI now knows which it is.
- [ ] 4. **Decide and record the shape** (this is the part with a choice in it):
      - **Keep the subset** → name the six constructs and their behaviour in `docs/user-guide.md`
        under the field-type reference, and add panel field help for `markdown` fields naming what
        is not supported. Ordered lists and nested lists are the two most likely to be worth
        implementing rather than documenting; price them before deciding.
      - **Replace the parser** → one library, declared in `composer.json`, and then the release
        question becomes real: `vendor/` is in no scope of `bin/publish-paths.txt`, so a released
        installation runs dependency-free today. A replacement needs a decision about the release
        boundary first — this is the same fork QUALITY-13 and decision 0034 settled for the
        sanitizer, and the answer there was "stay dependency-free".
- [ ] 5. **Keep the extension point and its consumer.** `Str::markdown()` wraps the rendered HTML
      in `HookNames::CONTENT_MARKDOWN` (`str.php:122-126`); `extensions/img-alt` rewrites the
      `<img>` tags this function emits (`extensions/img-alt/extension.json`). Any change must keep
      emitting tags the existing extension can find — the extension's test is the proof.

## Definition of Done

- [ ] `entry_name`, `page_slug` and friends survive rendering; a reverted regex makes a test fail.
- [ ] One test per construct in the table above, whichever answer each gets.
- [ ] `docs/user-guide.md` (and panel field help) say what a `markdown` field supports — no
      construct is unsupported by accident.
- [ ] `extensions/img-alt` still functions; its test green.
- [ ] No new runtime dependency unless a decision record changed the release boundary first.

## Notes

- `core/utils/str.php` is Core. Per `AGENTS.md` § Extensions System and decision 0031, a core
  change a feature wants is **its own core PR** — do not fold this into a template or module task.
- `Str::markdown()` is three functions spanning `:116-237`, each inside the 50-line rule today
  (no `core/utils/str.php` entry exists in `tests/baselines/code-length.txt`, measured
  2026-12-07). If subtask 4 grows the grammar, split the block parser from the inline parser
  rather than adding a baseline entry — the baseline may only shrink.
