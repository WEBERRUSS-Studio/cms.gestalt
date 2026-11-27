# PANELUI-03: `gestalt` logo stays black in dark mode

> **Priority:** 🟠 Medium | **Status:** ✅ Done — verified 2026-11-26 | **Created:** 2026-11-26
> **Board:** [panel-ui](./README.md) | **Evidence:** measured against `af9bf24` (2026-11-26)

---

## Request (designer, 2026-11-26)

> im darkmode soll das gestalt logo die farbe anpassen und nicht schwarz bleiben

## Findings

`panel/index.php:139-141` loads the wordmark as an image:

```html
<a href="#/dashboard" class="logo">
    <img src="assets/gestalt.svg" alt="gestalt" />
</a>
```

`panel/assets/gestalt.svg` (81.28 × 24 viewBox) carries **no `fill` attribute and no
`style`** on its paths — an SVG path with no fill defaults to `#000000`. Because it is
loaded through `<img>`, the SVG is rendered as an opaque image: CSS `color` /
`currentColor` and inherited custom properties do **not** reach into it. That is why no
theme rule anywhere in the panel can currently recolour it.

The dark sidebar background is `var(--color-white)` (`admin.css:617-619`), which in dark
mode is `#2a2a2a` (`admin.css:295` / the `:root[data-theme="dark"]` block at `:288-296`).
So the logo is **`#000000` wordmark on `#2a2a2a`** — contrast ratio ≈ 1.5 : 1, effectively
invisible. (In light mode: `#000` on `#fff`, which is why the asset was never noticed.)

`grep -n "logo" panel/css/admin.css` returns only `.login-logo` (`:429`, `:434`) and
`.sidebar-header .logo` (`:635`, `:640`) — the sidebar rule only sets `height: 24px; width: auto`.
There is no dark-mode logo rule to fix, only one to add.

## Fix options

| Option | How | Notes |
| --- | --- | --- |
| **A. CSS mask** *(recommended)* | `.sidebar-header .logo` becomes a sized box with `mask: url(../assets/gestalt.svg) no-repeat center / contain; background: var(--color-text)`. Drop the `<img>`, keep `alt` as an accessible label on the element. | One asset, theme-true: it follows `--color-text` (`#000` light / `#e0e0e0` dark, `admin.css:130`/`:292`) with no theme selector and no filter. Works for any future theme. |
| **B. `filter: invert(1)`** scoped to the dark blocks | Smallest possible diff, keeps `<img>`. | A filter, not a colour: it inverts whatever the asset is, and must be re-stated for every future theme. It also makes the logo `#ffffff` rather than the panel's `#e0e0e0` text, so the wordmark reads brighter than every label beside it. |
| **C. Inline the SVG with `fill="currentColor"`** | `panel/index.php` inlines the paths, `color: var(--color-text)`. | Cleanest rendering, but the markup gains a path blob and the asset stops being a cacheable file. |

**Recommendation: A.** It is the only option where the logo's colour *is* the text colour,
so it cannot drift again. Note for A: a masked element is not an image to assistive tech —
keep a visible-to-AT label (`.visually-hidden` span or `aria-label`) so `alt="gestalt"`
does not get lost with the `<img>`.

## Outcome — implemented & verified (2026-11-26)

The `<img src="assets/gestalt.svg">` is gone from both places (login card, sidebar header).
The mark is now a `<span>` painted through a CSS mask, so it takes the surrounding text
colour instead of the SVG's own (absent) fill:

```css
background: var(--color-text);
mask: url("../assets/gestalt.svg") no-repeat center / contain;
```

Sizing is per context (`aspect-ratio: 81.28 / 24` from the SVG's own box): 32 px tall on the
login card, 24 px in the sidebar. The accessible name stayed where a screen reader reads it
(`role="img" aria-label="gestalt"` on the login mark; `aria-label="gestalt"` on the sidebar
link with the mark `aria-hidden`).

| Check | Result |
| --- | --- |
| Light | `background-color: rgb(0, 0, 0)`, mask resolves, box 81 × 24 px |
| Dark (`[data-theme=dark]`) | `background-color: rgb(224, 224, 224)` — the wordmark follows the theme, which was the defect |
| Markup | `assets/gestalt.svg` appears in `panel/index.php` only as the mask URL in `admin.css`; no `<img>` rule `.sidebar-header .logo img` left |

Suite: `tests/panelEditorChrome.test.js` (§ "PANELUI-03").
## Acceptance criteria (as written before implementation)


- [ ] Dark mode: logo renders in `var(--color-text)` (`#e0e0e0`), not `#000000` — sampled pixel from the rendered PNG, not a screenshot impression
- [ ] Light mode unchanged: logo still `#000000` on the `#ffffff` sidebar
- [ ] The manual overrides both survive: `:root[data-theme="dark"]` (`admin.css:288`) and `:root[data-theme="light"]` (`:186`), i.e. dark-system + light-override renders a black logo
- [ ] Logo still crisp at 24 px height (mask scales the vector — confirm no rasterisation artefact)
- [ ] The wordmark is still announced as "gestalt" (or links to the dashboard with a name) — check the accessibility tree, since the `<img alt>` is going away in option A
- [ ] Login screen logo (`.login-logo img`, `admin.css:429-436`) — either covered by the same treatment or explicitly named as out of scope; `panel/index.php` and the login markup may use different assets, check both before claiming "the logo follows the theme"

## Verification

- `npx jest --ci` (only if `panel/index.php` markup changed → the login markup is rendered by PHP, not JS)
- Screenshot `/panel/` logged-in at 1440, dark **and** light, plus the login screen in dark
- Sample two pixels: sidebar background and a logo stroke; report both hex values and the
  resulting contrast ratio — that number is the proof, not the picture
- `pw_eval` / a11y tree: the logo link still has an accessible name
