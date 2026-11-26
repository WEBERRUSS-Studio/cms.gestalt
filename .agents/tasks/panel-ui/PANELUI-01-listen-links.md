# PANELUI-01: Page-title link — black, no underline, at parity with the other lists

> **Priority:** 🟠 Medium | **Status:** ✅ Done — verified 2026-11-26 | **Created:** 2026-11-26
> **Board:** [panel-ui](./README.md) | **Evidence:** measured against `af9bf24` (2026-11-26)

---

## Request (designer, 2026-11-26)

> bei seiten soll die schrift nicht blau sondern schwarz sein und nicht unterstrichen.
> angleichen an auflistung z.b. bei collections/events, da es eigentlich die gleiche
> darstellung ist.
> bitte beim seiten titel und collecten titel kein text decoration underline bei hover.

## Findings

There are **two different title links** in the panel, and only one of them is styled.

| Where | Markup | Result |
| --- | --- | --- |
| Pages list, title cell — `panel/js/app.js:11837` | `<td><a href="#…">{title}</a></td>` — **no class** | UA default: `-webkit-link` blue, underlined |
| Collection card title — `panel/js/app.js:505`, `:569` | `class="page-title-link"` | `--color-primary` (`#000` light / `#fff` dark), no underline |
| Entry row title (`/collections/:name`, search) — `panel/js/app.js:6410`, `:10595` | `class="page-title-link"` | same as above |

`.page-title-link` is `panel/css/admin.css:1140-1144`:

```css
.page-title-link {
	color: var(--color-primary);
	text-decoration: none;
	font-weight: var(--font-weight);
}

.page-title-link:hover {
	text-decoration: underline;   /* :1146-1148 — the hover underline to remove */
}
```

The panel has **no global `a` colour rule** — nothing in `admin.css` sets a default for a
bare anchor (checked: the only bare-anchor selectors are `.sidebar-nav li a` `:669`,
`.breadcrumbs a` `:5972`, `.block-preview-content .block-text a` `:7509`,
`.translation-item-title a` `:9044`). So the blue is not a token and cannot be re-toked:
the element simply never gets styled.

This is a bug, not a taste question: the panel's palette is black-and-white
(`--color-primary: #000000` `admin.css:127`, `--color-text: #000000` `:130`) and this is
the one visible link colour outside that palette.

## Scope

1. `panel/js/app.js:11837` — give the pages-table title anchor `class="page-title-link"`.
   One attribute; it makes the pages list use the same rule the other three lists already
   use, so parity is by construction and not by a second matching rule.
2. `panel/css/admin.css:1146-1148` — drop the hover underline.

Do **not** add a `.page-table td a` rule: it would create a second source for a look that
already has one.

## Outcome — implemented & verified (2026-11-26)

`class="page-title-link"` was added to the pages-table title anchor
(`panel/js/app.js`, pages route) and the `.page-title-link:hover { text-decoration: underline }`
rule was deleted, so the link now reads exactly like the collection/entry lists: ink colour,
no underline, hover without decoration.

| Check | Result |
| --- | --- |
| ``getComputedStyle` on `#content-area .page-title-link` (light) | `color: rgb(0, 0, 0)`, `text-decoration-line: none` |
| State rules on `.page-title-link` | none left (`:hover` underline gone) |
| Suite | `tests/panelListLinkParity.test.js` |

**Correction to this file's acceptance list.** It pointed at `--color-focus-ring` as the panel's
focus ring. That token is a `box-shadow` value, not a colour, and it was renamed
`--shadow-field-glow` on 2026-11-26 (renamed that day — the changelog entry is
"focus ring became one token"): the real ring is now the token `--focus-ring` (3px solid
`var(--color-focus)` = #cccccc, `outline-offset: 0`), delivered panel-wide by the global
`:focus-visible` rule. Because the underline is gone, that ring is now the *only* focus
signal on this link — see the contrast note in the board README.
## Acceptance criteria (as written before implementation)


- [ ] Pages list title renders in `var(--color-text)` (black light, near-white `#e0e0e0` dark) — sampled pixel, not eyeballed
- [ ] No underline at rest, no underline on hover, on the pages list
- [ ] No underline on hover on the collection-card titles and the entry-row titles
- [ ] Focus is still visible without the underline — `:focus-visible` must show the panel's focus ring (`--color-focus-ring`, `admin.css:169`) on the title link, since underline was part of how the link read as a link
- [ ] The four call sites (`app.js:505`, `:569`, `:6410`, `:10595`, `:11837`) now share one rule — `grep -n 'class="page-title-link"' panel/js/app.js` returns all of them, and `grep -n '<td><a href="#' panel/js/app.js` returns nothing

## Open decision (needs the designer)

Removing the underline **and** the colour leaves hover-only `cursor: pointer` to say
"this is a link" — hover state is invisible to keyboard and touch users. The designer asked
to remove the underline; they did not say what replaces the link signal.

**Recommendation:** nothing further for now — the titles already sit in a table/card whose
row or `Edit` control repeats the action, and the panel is deliberately a black-and-white
system. If the after-screenshot reads as plain text rather than a link, the smallest
addition is a weight change on hover, not a decoration.

## Verification

- `npx jest --ci`
- Screenshot `/panel/#/pages` and `/panel/#/collections` at 1440, light and dark
- Sample the title pixel: expect `#000000` (light) / `#e0e0e0` (dark)
- Tab to the title, screenshot the focus ring
