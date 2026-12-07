# QUALITY-14: Decide whether editors may write HTML in a content field

> **Priority:** 🟡 P2 | **Status:** 🔴 Open — **decision, not implementation**
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `7dd974ee`
> **Source:** `.agents/audits/2026-12-07-content-pipeline-sanitizer-markdown-render.md` F5
> **Owner:** designer / product owner (design authority, per `.agents/skills/gestalt-workflow/SKILL.md`)

`blueprint.php:963` runs `Sanitizer::html()` over the `markdown`, `html` and `content` field
types — a tag allowlist that promises an editor may write markup. The renderer then escapes
everything: `Str::markdown()` escapes raw HTML before applying any inline rule (`str.php:195`).
Measured round trip:

```
Eingabe         Absatz mit <strong>fett</strong> und <a href="…">Link</a>
nach Sanierung  Absatz mit <strong>fett</strong> und <a href="…">Link</a>
nach Render     <p>Absatz mit &lt;strong&gt;fett&lt;/strong&gt; …</p>
```

So an editor sees their own markup as literal text. The sanitising step buys no safety on this
path and costs formatting. `type: html` is handled by the `match` but declared in no blueprint
(`grep 'type: html'` over `content/`, `site/`, `modules/`: 0 hits) — the promise exists only in
a switch arm.

The two answers are mutually exclusive, and the product must pick one. This row is the decision;
the implementation belongs to QUALITY-13 (sanitizer) and whichever row the decision names.

## Subtasks

- [ ] 1. **Answer the question in one sentence**, in `docs/user-guide.md` and in `project.md`:
      either "content fields are Markdown; HTML markup is not supported and is shown as typed",
      or "content fields may carry HTML; here is the element set".
- [ ] 2. **If "no":** remove `'markdown', 'html', 'content' => Sanitizer::html($value)` from the
      `match` for the two shipped types (`blueprint.php:963`) and keep it for any future raw type.
      The stored string then equals what the editor typed, and the renderer stays the single place
      that decides markup. Check the two `api/pages/*` and `api/entries/*` call sites of
      `Sanitizer::html()` for the same reason (`api/entries/create.php:98,199`,
      `api/entries/update.php:43,188`, `api/pages/create.php:43`, `api/pages/update.php:156`).
- [ ] 3. **If "yes":** introduce a real `html` field type with a render path that does **not**
      escape (`Field::html()` already returns raw for non-Markdown types, `field.php:128`), on top
      of a sanitizer that QUALITY-13 has repaired first. Order matters: an `html` field type
      landed before QUALITY-13 inherits the stored-payload defect of F2 as a live XSS.
- [ ] 4. **Pin the answer with a test either way.** A round-trip test — `Str::markdown(
      Sanitizer::html($input))` for "no", or the new type's render output for "yes" — asserting
      the chosen behaviour. A future change of mind must fail a test, not quietly change output.
- [ ] 5. **Tell the editor.** One line of help text on the affected field types (`panel/js/
      i18n.js` + `site/translations`), so the loss is visible at the point of typing rather than
      after publishing.

## Definition of Done

- [ ] `docs/user-guide.md` and `project.md` say the same thing, in one sentence each.
- [ ] A test asserts the round trip for a shipped content field; it cannot pass both answers.
- [ ] No field type exists whose value is stored raw and rendered raw with no decided policy
      (that combination is the loaded gun this row exists to defuse).
- [ ] The panel field help matches the decision.

## Notes

- This is design authority, not engineering: the question is "what may an editor write", and the
  answer changes user-visible behaviour on every content field.
- `Field::__toString()` is raw by design (`field.php:110`) — templates are expected to encode at
  the call site. Measured 2026-12-07: `site/templates` encodes through **166** direct
  `htmlspecialchars($value, ENT_QUOTES)` calls (the Core helper `Html::e()` is used **0** times
  there), and no raw echo of a stored field value was found. That is a per-call habit, not a
  gate — `HtaccessSyntaxTest` has no equivalent here. Do not "fix" this row by escaping inside
  `__toString()`: that would double-escape every place that already encodes.
