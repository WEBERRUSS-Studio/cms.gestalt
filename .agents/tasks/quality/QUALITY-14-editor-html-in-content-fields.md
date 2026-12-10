# QUALITY-14: Carry decision 0035 — a content field is Markdown, not HTML

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-08 — branch `fix/quality-14-content-field-markdown`, merge commit `e4cc4126` — the line had never been flipped; corrected 2026-12-10 against the board table
> **Created:** 2026-12-07 | **Decision:** [0035](../../decisions/0035-content-field-is-markdown-not-html.md) (owner, 2026-12-07)
> **Evidence base:** measured 2026-12-07 on `main` @ `13795134`
> **Source:** `.agents/audits/2026-12-07-content-pipeline-sanitizer-markdown-render.md` F5

The question is answered: **a `markdown` or `content` field is Markdown.** HTML markup is not a
supported authoring capability and is not silently rewritten on the way in. What remains is the
work that makes the tree say so — five call sites treat content as markup-capable today, and one
of them does it by field *name*.

Measured on `main` @ `13795134`, the paths that sanitise content as if it were HTML:

| Path | Shape |
| --- | --- |
| `modules/content/src/entries/blueprint.php:963` | type switch `'markdown', 'html', 'content' => Sanitizer::html($value)` |
| `api/entries/create.php:98` | explicit `Sanitizer::html($request->post('content', ''))` |
| `api/entries/create.php:197-199` | **name-based** heuristic: `preg_match('/\b(html\|content\|body\|markdown\|richtext)\b/i', $key)` |
| `api/entries/update.php:43,188` | same two shapes on the update side |
| `api/pages/create.php:43`, `api/pages/update.php:156` | same, for pages |
| `modules/content/src/entries/entry.php:1202` | `case 'content': Sanitizer::html(...)` |

`type: html` is declared in no blueprint (0 hits over `content/`, `site/`, `modules/`), so the
`html` arm of the type switch promises a capability nothing uses.

## Subtasks

- [ ] 1. **Red test first**: a round-trip test stating the decision — a content field stores what
      the editor typed and `Str::markdown()` escapes it, so no probe payload (`<img src=x
      onerror=…>`, `<script>`, `javascript:`) reaches the rendered output as live markup. Run it
      before touching the call sites; it must fail where the storage layer rewrites input.
- [ ] 2. **Remove the HTML policy from the content paths**: `blueprint.php:963` (drop the
      `'markdown'`/`'content'` arms; the `'html'` arm goes with decision 0035 — no blueprint
      declares it), `api/entries/create.php:98` and `:197-199`, `api/entries/update.php:43,188`,
      `api/pages/create.php:43`, `api/pages/update.php:156`, `entry.php:1202`. Text fields keep
      `Sanitizer::string()`; `excerpt` keeps its 500-character cap.
- [ ] 3. **Delete the name-based heuristic** (`api/entries/create.php:197`). Type-driven behaviour
      stays type-driven: a field named `content_body` is a text field unless its blueprint says
      otherwise.
- [ ] 4. **Keep the one legitimate caller**: `core/request.php:361` — a caller that *explicitly*
      types a request field `html` still gets `Sanitizer::html()`, on the policy QUALITY-13
      repairs. No content field asks for it any more.
- [ ] 5. **Say it where typing happens**: field help for `markdown`/`content` in `panel/js/i18n.js`
      and `site/translations`, in one sentence — Markdown is supported, HTML is shown as typed.
      Coordinate the wording with QUALITY-15, which decides what the parser supports.

## Definition of Done

- [ ] No content-field path calls `Sanitizer::html()`; the only caller left is `core/request.php:361`.
- [ ] The round-trip test asserts the decision in both directions: typed markup stays typed, and
      no probe payload renders as live markup.
- [ ] `docs/user-guide.md` states the capability in one sentence and matches the field help.
- [ ] No field type exists whose value is stored raw and rendered raw with no decided policy —
      that combination is what `field.php:128` would create by accident.
- [ ] Suite green; `95-security.spec.js` (output escaping, panel and frontend) still green.

## Notes

- Do **not** fix this by escaping inside `Field::__toString()` (`field.php:110`): templates encode
  at the call site (measured: 166 `htmlspecialchars(…, ENT_QUOTES)` calls in `site/templates`, 0
  uses of `Html::e()` there), so escaping in the accessor would double-escape every one of them.
- The stored shape of existing content does not change: what was sanitised on write stays
  sanitised in the file. Nothing migrates, and nothing needs to.
- Decision 0035 also fixes the ordering: a raw-HTML field type, if ever wanted, comes **after**
  QUALITY-13 lands — before that, raw storage plus an unwrapping defect in the fallback is a live
  stored-XSS.
