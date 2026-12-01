# PANELUI-09: the panel loads a third-party Markdown parser nothing uses

> **Priority:** 🟡 Low (dead weight + one unused third-party global) | **Status:** 🔴 Open — a decision, one line of markup
> **Created:** 2026-11-28 | **Found while:** fixing finding 7 of the [2026-11-28 security audit](../../audits/2026-11-28-security-audit-full-tree.md)
> **Branch:** none yet | **Evidence base:** `3973b04`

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
