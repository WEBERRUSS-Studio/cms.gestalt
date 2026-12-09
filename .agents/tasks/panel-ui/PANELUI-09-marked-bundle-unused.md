# PANELUI-09: the panel loads a third-party Markdown parser nothing uses

> **Priority:** 🟡 Low (dead weight + one unused third-party global) | **Status:** ✅ Done — 2026-12-09: dropped (the recommendation was made and re-measured; the tag and the bundle are removed — see the record below)
> **Created:** 2026-11-28 | **Found while:** fixing finding 7 of the [2026-11-28 security audit](../../audits/2026-11-28-security-audit-full-tree.md)
> **Branch:** `chore/panelui-09-drop-marked-bundle` | **Evidence base:** `3973b04`, re-measured at `9eab890b` before the change

After `3973b04` deleted the dead `window.insertMarkdown` handler (the panel's last place that
called the vendor Markdown parser), the panel still loads that parser on **every** panel page.

Measured at `3973b04`:

| Fact | Value |
| --- | --- |
| Load site | `panel/index.php:288` — `<script nonce="…" src="js/marked.min.js?v=<filemtime>">` |
| Bundle | `panel/js/marked.min.js`, **39 903 bytes**, identified as marked v15.0.12 |
| References in `panel/js/` | **zero.** `grep -rn "\bmarked\b" panel/js --include="*.js"` returns 3 hits, all inside prose (comments/JSDoc where "marked" is the English verb) |
| Shipped plugins using it | none (`plugins/password`, `plugins/hello-world` reference no `marked`) |

---

## The decision

**Recommendation: drop the `<script>` tag** (and, if nothing else wants it, the file).

- **What that costs:** a plugin that renders Markdown in the panel by reaching for the global
  loses an *undeclared* dependency it should never have had. No shipped plugin does this, and the
  panel has no documented contract offering `marked` to extensions — the supported way to render
  Markdown in the panel is `safeMarkdown()` in `panel/js/app.js`, which mirrors the site's
  `Str::markdown()` subset and escapes raw HTML.
- **What keeping it costs:** 40 KB fetched on every panel page load, one third-party HTML parser
  living in the panel's origin as a global, and one more dependency to track for advisories — in
  an audit round where the parser's own `parse()` output was the thing being removed.

## How to check it (the current state can be re-established in two commands)

```bash
grep -n "marked" panel/index.php
grep -rn "\bmarked\b" panel/js --include="*.js" | grep -v marked.min.js
```

Expected today: one `<script>` line, and no code reference. If the tag is dropped, the E2E panel
suite (`npm run test:e2e`) is the check that nothing rendered through it — the preview specs live
in `tests/e2e/specs/`, and `tests/panelBlockHelpers.test.js` already pins that no preview path in
`app.js` uses the vendor parser.

## Why it is a record and not a change in the audit branch

The audit branch (`fix/page-template-include-traversal`, PR #190) stays reviewable as a security
change. This is dead-weight removal with a compatibility question attached, so it belongs on the
panel board as its own one-line step.

## What was done (2026-12-09)

**The decision: drop** — the recommendation above, re-measured at `9eab890b` before
the change (the `3973b04` evidence base is stale) and confirmed by the nets after it.

What was measured before the change:

- the `<script>` tag is the **only** reference to the file in the whole repository
  (`grep -rn "marked.min.js"` — one hit, `panel/index.php:288`);
- zero code references in `panel/js/` — the three `marked` hits in `app.js` are
  English verbs in comments ("fields were marked", "errors are marked", "names
  marked instead of silently skipped");
- zero global usage — `window.marked`, `marked.parse`, `marked.parseInline`,
  `marked(`, `typeof marked`, `globalThis.marked`, `self.marked`: all empty across
  `panel/`;
- zero references in shipped plugins, `site/`, `panel/css/` (the one `admin.css`
  hit is a comment);
- no doc promises `marked` as a panel global (the row said so; confirmed).

What changed:

- `panel/index.php` — the `<script src="js/marked.min.js?...">` tag is removed (one line);
- `panel/js/marked.min.js` — deleted (39 903 bytes, marked v15.0.12).

Why it is safe — the compatibility question the row raised: the supported way to
render Markdown in the panel is `safeMarkdown()` in `panel/js/app.js` (it mirrors
`Str::markdown()` and escapes raw HTML); `tests/panelBlockHelpers.test.js` already
pins that no preview path uses the vendor parser (`app.js contains no raw
marked.parse call`, `the dead marked-based preview handler is gone`). A plugin
reaching for `window.marked` would lose an *undeclared* dependency — no shipped
plugin does this, and the panel has no documented contract offering it.

Verification (all measured; E2E on the isolated stack, the rest on the branch route):

| net | result |
| --- | --- |
| PHPUnit | OK — 2 197 tests, 6 714 assertions, 4 skipped (the change touches no PHP test) |
| Jest | 37 passed (the panel suites that touch `marked` in any form) |
| E2E (Playwright — the row's named check) | **136 passed, 2 skipped** — nothing rendered through the bundle |
| Smoke | `/` 200, `/panel/` 200 with **0** `marked` references in the served HTML; no 500 |
