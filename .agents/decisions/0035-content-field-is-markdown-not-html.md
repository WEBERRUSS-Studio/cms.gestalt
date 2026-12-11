# 0035 — A content field is Markdown; it is not an HTML field

**Date:** 2026-12-07
**Status:** accepted
**Deciders:** user (product decision) + agent (measurement and record)
**Related:** `.agents/audits/2026-12-07-content-pipeline-sanitizer-markdown-render.md` (F5),
[0034](0034-sanitising-policy-is-single-and-dependency-free.md) (the sanitising policy this
decision stops relying on for content fields),
QUALITY-13 (`.agents/tasks/quality/QUALITY-13-sanitizer-single-policy.md`),
QUALITY-14 (`.agents/tasks/quality/QUALITY-14-editor-html-in-content-fields.md`),
`core/utils/str.php:195` (the escape that makes this decision true)

## Context

Two layers disagreed about what a `content` field is. `blueprint.php:963` sanitises the
`markdown`, `html` and `content` types with `Sanitizer::html()` — a tag allowlist that reads as
a promise that markup is supported. The renderer then escapes: `Str::markdown()` escapes raw HTML
before applying any inline rule (`str.php:195`), and `Field::html()` routes `markdown`/`content`
into it (`field.php:119-125`). Measured round trip on `main` @ `13795134`:

```
Eingabe         Absatz mit <strong>fett</strong> und <a href="…">Link</a>
nach Sanierung  Absatz mit <strong>fett</strong> und <a href="…">Link</a>
nach Render     <p>Absatz mit &lt;strong&gt;fett&lt;/strong&gt; …</p>
```

So the allowlist is not a capability, it is a lossy pass-through: it rewrites what an editor
typed, and the result is shown as literal text either way. The same promise existed in four more
places — `api/entries/create.php:98` (explicit `content` parameter), `api/entries/create.php:197`
(a **name-based** heuristic matching `html|content|body|markdown|richtext`), `entry.php:1202`
(`case 'content'`), and `api/pages/*` / `api/entries/update.php` — while `type: html` is declared
in no blueprint anywhere (`grep 'type: html'` over `content/`, `site/`, `modules/`: 0 hits).

The owner answered the question on 2026-12-07: a content field is Markdown.

## Decision

**`markdown` and `content` fields are Markdown. HTML markup is not a supported authoring
capability, and it is not silently rewritten on the way in.** `Sanitizer::html()` comes out of
every content-field path; the renderer stays the single place that decides what becomes markup,
and it decides by escaping.

The `html` type arm at `blueprint.php:963` goes with it: no blueprint declares that type, and a
switch arm that promises a capability nothing can use is the dead code the Zero-Debt rule
(`.agents/rules/00-prime-directive.md`) does not carry. Re-introducing a raw-HTML field type
needs its own decision and its own render path — `Field::html()` returns a stored string raw for
any type that is not `markdown`/`content` (`field.php:128`), so that combination must never be
created by accident.

## Consequences

- **What an editor can write does not change.** `<strong>` was never rendered as markup; from now
  on it is also no longer rewritten by the storage layer, so what is stored equals what was typed
  and what the renderer escapes is exactly that. The visible behaviour is the same; the surprise
  is gone.
- **Stored content may now contain markup-shaped text.** It is inert: `Str::markdown()` escapes
  before any inline rule, and `Field::__toString()` is raw by design (`field.php:110`) with every
  shipped template encoding at the call site (measured: 166 `htmlspecialchars(…, ENT_QUOTES)`
  calls in `site/templates`, 0 uses of `Html::e()`, no raw field echo). The round-trip test in
  QUALITY-14 is what keeps that true.
- **`Sanitizer::html()` stays alive, narrower.** It keeps one legitimate caller: `core/request.php:361`,
  where a caller *explicitly* asks for the HTML policy by typing a request field `html`. Content
  fields stop asking. QUALITY-13 still decides and repairs that one policy.
- **The name-based heuristic goes away.** `api/entries/create.php:197` decides by field *name*
  (`html|content|body|markdown|richtext`), which is how a field named `content_body` would have
  been treated differently from a blueprint-declared one. Type-driven behaviour stays type-driven.
- **Editor-facing help becomes true.** A `markdown` field's help text can now say what the field
  supports, which QUALITY-15 has to make measurable at the same time.

## Alternatives (briefly)

- **Introduce a real `html` field type** (raw render path on the repaired policy): rejected for
  now — it is a capability nobody asked for, it is the combination that turns an unwrapping defect
  in storage into a live stored-XSS, and it needs QUALITY-13 landed first. If it is ever wanted,
  it starts with a decision of its own.
- **Keep sanitising on write and stop escaping on render:** rejected — that moves the markup
  decision from one place (`Str::markdown()`) into every template, and encoding is currently a
  per-call habit with no test behind it.
