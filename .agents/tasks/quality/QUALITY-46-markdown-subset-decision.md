# QUALITY-46: The Markdown subset gets a decision — freeze or grow, construct by construct

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 — the content field is a
> documented subset (`docs/user-guide.md` § "What a Markdown field supports"): headings, bold,
> italic, strikethrough, inline code, links, images, flat lists, rules. **No tables, no
> blockquotes, no fenced code blocks, no nested lists** — they render as typed text.
> QUALITY-15 pinned exactly this boundary as behaviour; Decision 0035 settled that a content
> field is Markdown, not HTML
> **Source:** third multi-role pass, redactor lens (`.agents/notes/revision-plan-2026-12-11.md`
> § 6)

The subset is honest — the panel names it, the guide lists it, the tests pin it. The open
question is product-shaped, not parser-shaped: documentation and editorial sites reach for
tables and fenced code first, and today those authors silently get literal text. Either the
subset is the product boundary (then it deserves a decision record saying so, with the
reason — hand-rolled parser surface, escaping discipline, no dependency by principle 1) or
it grows one construct at a time, each behind Decision 0045's single escaping sink.

This row is the decision plus, if the answer is grow, the sequence. It is deliberately not
"adopt a Markdown library": `composer.json` requires PHP and nothing else (Prime Directive
1); a dependency needs its own documented reason and would have to beat the current
escape-before-syntax property (`Str::markdown()`, `core/utils/str.php:224`, pinned by
QUALITY-15's bare-payload tests) on evidence, not on habit.

Non-goals: raw HTML in content fields stays refused (Decision 0035) regardless of outcome;
no construct lands without its rendering *and* its refusal/escaping tests.

## Subtasks

- [ ] 1. **Decision record** (next free number at writing time; decisions are never edited in
      place): freeze vs. grow, per construct (tables, fenced code, blockquote, nested lists),
      with the criterion named — e.g. "a construct joins when an editor job in
      `docs/user-guide.md` needs it and its escape tests are writable red-first". If freeze:
      the record is subtask 1's whole product and subtasks 3–4 close as decided-against.
- [ ] 2. **Inventory the demand honestly:** which of the four missing constructs appear in the
      shipped content and in the WordPress import path (WXR bodies carry tables/code
      today — measured where they land now). Evidence over instinct: count, don't vibes.
- [ ] 3. **Grow path (only if decided):** one construct per PR — parser in `Str::markdown()`
      behind the escape-first rule, tests per construct in both directions (renders
      correctly; hostile input — attribute break, `javascript:` URL, nested table cell
      markup — stays inert), the QUALITY-15 boundary table updated *by the test change*,
      user-guide + panel field help updated in the same PR.
- [ ] 4. **Freeze path (only if decided):** guide and panel help already name the subset —
      verify they name the *same* subset as the parser (measure, don't trust), and record
      the rejection of tables/code as a product boundary a future row must supersede
      explicitly, not drift past.

## Definition of Done

- [ ] A decision record states freeze or grow, per construct, with its criterion.
- [ ] Guide, panel help and parser behaviour name one identical subset (measured equality,
      test-pinned where the boundary is asserted today).
- [ ] If grow: each landed construct has render + hostile-input tests, red-first proven by
      mutation (escape removed → red, the QUALITY-15 pattern).
