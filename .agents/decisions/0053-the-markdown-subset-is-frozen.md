# 0053 — The Markdown subset is frozen: tables, fenced code, blockquotes and nested lists stay refused

**Date:** 2026-12-11
**Status:** accepted
**Deciders:** agent (measurement and record, under the operator's standing autonomy mandate;
the criterion below is the one QUALITY-47 named, and the operator may supersede this record
explicitly at any time)
**Related:** [0035](0035-content-field-is-markdown-not-html.md) (a content field is Markdown,
not HTML — this record does not move that), [0045](0045-html-escaping-has-one-sink-and-one-dialect.md)
(the escape-first discipline every construct would have to sit behind), QUALITY-15 (the boundary
pinned as behaviour), QUALITY-47 (the row this record decides), `core/utils/str.php` (the parser
whose surface is frozen)

## Context

The content field is a documented subset. The panel names it (`field.markdown_help`, rendered for
every `markdown`/`content` field without blueprint help, `panel/js/app.js`), the guide lists it
(`docs/user-guide.md` § "What a Markdown field supports"), and QUALITY-15 pins each refusal
construct by construct (`tests/core/utils/StrTest.php:759-790`, each under a "Documented limit"
comment). The open question was product-shaped, not parser-shaped: is the subset the product
boundary, or does it grow one construct at a time?

Measured 2026-12-11 on `main` @ `470f954b`, not assumed:

- **Demand in the shipped content: zero.** 5 `.md` files under `content/`; zero hits for table
  rows (`^|`), fenced code (`^```), blockquotes (`^> `) or nested lists (`^  -`).
- **The WordPress import path lands the constructs inert, visibly.** `WxrImporter` passes
  `content:encoded` — WordPress **HTML** — through unchanged (`modules/content/src/imports/wxr-importer.php:96`),
  and `Str::markdown()` escapes before any inline rule (`core/utils/str.php:224`, Decision 0045's
  sink). Measured round trip: an imported `<table>…</table>` renders as `&lt;table&gt;…` — literal
  text the author sees, not a silent loss. The same holds for the Markdown syntaxes: a typed table
  renders as pipes, a fence as backticks, a `>` as a quote mark (StrTest pins each).
- **The three names of the subset are one subset.** Parser block grammar: headings `#`–`######`,
  horizontal rules (`---`, `***`, `___`), paragraphs, flat `-`/`1.` lists; inline: bold (`**`/`__`),
  italic (`*`/`_`, word-boundary bound), strikethrough, inline code, links, images (with the
  `javascript:`/`data:text/html` refusal, `str.php:238,250`). Refused: nested lists (flattened),
  tables, blockquotes, fenced code blocks, raw HTML. The guide and the panel help (en + de) name
  the same supported and refused sets. One asymmetry, recorded: the guide's horizontal-rule example
  (`---`) is narrower than the parser's acceptance (`---`, `***`, `___`) — an example, not a
  boundary claim; the subset named is identical in all three places.

The authors are therefore not left in the dark: the refusal is documented where the typing happens
and in the guide, and it is test-pinned. What was missing is the decision that says the boundary is
a boundary — so that a future row supersedes it explicitly instead of drifting past it.

## Decision

**The subset is the product boundary. Tables, fenced code blocks, blockquotes and nested lists are
refused constructs, each as it behaves today:** a typed table renders as literal pipes, a fence as
literal backticks (only inline code exists), a `>` as a literal quote mark, and a nested list item
flattens into its list. Raw HTML stays refused (Decision 0035) regardless.

The parser surface stays hand-rolled and bounded. Every refused construct is an attack surface not
built — attribute breaks in table cells, URL schemes in fenced bodies, nesting in blockquote cells —
and the escape-first discipline (Decision 0045) keeps the one sink honest.

## The criterion — the door that stays open

A construct joins the subset only when **all three** hold:

1. **A job, not a habit.** An editor job in `docs/user-guide.md` needs it — a documented authoring
   task, measured, not a hypothetical one.
2. **Red-first in both directions.** Its rendering test and its hostile-input tests (attribute
   break, `javascript:` URL, nested markup in a cell) are writable red-first — escape removed →
   red, the QUALITY-15 mutation pattern.
3. **One PR, all names updated.** The guide, the panel field help (both locales) and the
   QUALITY-15 boundary tests land in the same PR as the parser change.

Absent all three, a future row must **supersede this record explicitly** — not drift past it.

## Consequences

- **Nothing changes for authors today.** The subset, the docs and the tests already say the same
  thing; this record makes the agreement a decision instead of a coincidence.
- **The WXR path keeps landing imported HTML as inert escaped text** (measured above). A future
  HTML→Markdown conversion at import time is its own decision — an importer feature, not a parser
  growth — and it is the first place table/code demand would be measured. Even there, the
  criterion applies before a construct joins.
- **No dependency.** A Markdown library would need its own documented reason and would have to
  beat the current escape-before-syntax property on evidence, not habit (Prime Directive 1: the
  `composer.json` requires PHP and nothing else).
- **The refusal stays cheap to keep.** QUALITY-15's boundary tests are the gate: if a future change
  starts rendering one of the four, the tests go red and the record has to be superseded on purpose.

## Alternatives (briefly)

- **Grow construct by construct, tables first:** rejected on the measured zero demand, the honest
  documentation (authors are told, not surprised), and the surface cost of every construct. The
  criterion above keeps the door open for the day a job exists.
- **Adopt a Markdown library:** rejected — no dependency without a documented reason (Prime
  Directive 1), and it would have to beat the escape-before-syntax property on evidence. The row
  was deliberately framed as "freeze or grow", not "adopt a library".
- **Convert WXR HTML to Markdown at import time:** a separate product decision (an importer
  feature with its own mapping questions — what does a WordPress widget become?); recorded here so
  the demand, when it appears, is measured where it appears.
