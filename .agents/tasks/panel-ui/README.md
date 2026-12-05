# panel-ui — Panel UI Board

> **Created:** 2026-11-26 | **Branch:** `panel-ui`
> **Source:** designer's request, 2026-11-26 (7 items, recorded verbatim per task)
> **Evidence base:** all findings measured against `af9bf24` on 2026-11-26.
> Re-measure a `file:line` before implementing — this stylesheet is 10 315 lines and moves.

Seven panel-UI changes the designer asked for. Each is its own task file: the designer's
request is quoted, the code finding names the exact rule that causes it, and where the
change has a consequence the request does not cover, it is written down as an open
decision instead of being decided here (design authority stays with the designer —
`../../skills/gestalt-workflow/SKILL.md` § Phase 1).

## Task index

| ID | Task | Priority | Status | Type |
| --- | --- | --- | --- | --- |
| [PANELUI-01](./PANELUI-01-listen-links.md) | Page-title link: black, no underline — at parity with the collection/entry lists | 🟠 Medium | ✅ Done | bug + style |
| [PANELUI-02](./PANELUI-02-blueprint-cards-locale.md) | Blueprint cards: actions overflow the card; `Blueprint` labels ignore the panel language | 🟠 Medium | ✅ Done | bug (2 defects) |
| [PANELUI-03](./PANELUI-03-logo-darkmode.md) | `gestalt` logo stays black in dark mode | 🟠 Medium | ✅ Done | bug |
| [PANELUI-04](./PANELUI-04-editor-borderlos.md) | Editor: drop the container, header and locale-tab borders | 🟠 Medium | ✅ Done | style |
| [PANELUI-05](./PANELUI-05-form-section-1200.md) | Form sections capped at 1200 px, fields full width | 🟠 Medium | ✅ Done | style |
| [PANELUI-06](./PANELUI-06-accordion.md) | Form sections collapse / expand (accordion) | 🟡 Low | ✅ Done | feature |
| [PANELUI-07](./PANELUI-07-inputs-1200.md) | Inputs outside a form section: 1200 px max, as large as possible | 🟡 Low | ✅ Done | style |
| [PANELUI-08](./PANELUI-08-page-save-drops-fields.md) | **Found while verifying:** a page save can wipe blueprint fields the form did not submit | 🔴 High | ✅ Fixed 2026-12-05 — `fix/panelui-08-…` branch, PR pending (content API) | bug, data loss |
| [PANELUI-09](./PANELUI-09-marked-bundle-unused.md) | **Found while fixing the 2026-11-28 audit:** the panel loads a 39 903-byte third-party Markdown parser that no panel code references any more | 🟡 Low | 🔴 Open — a one-line decision, recommendation to drop it | dead weight, supply surface |

**Suggested order.** PANELUI-04 / -05 / -07 all touch the same editor form geometry — do
them in one sitting, in that order, and screenshot between them; PANELUI-01 / -02 / -03
are independent small fixes; PANELUI-06 depends on PANELUI-05 (the accordion wraps the
field container whose width -05 changes).

## Amendments the designer made during implementation (2026-11-26)

The seven requests were quoted before the code was touched; the designer then refined the
design while looking at the result. All of these are the designer's calls, recorded here so
the board stays the place where the final state can be read:

| Follow-up | What changed | Where it is written up |
| --- | --- | --- |
| Container frame back | `PANELUI-04` asked to drop the `editor-container` border; the A/B/C/D separation question was answered by **restoring the 1px frame** and removing only the inner lines. No tone or shadow was introduced. | PANELUI-04 § Outcome |
| Chrome lines gone | `.sidebar` `border-right`, `.top-bar` `border-bottom`, `.breadcrumbs` border → removed; `.content-area` padding → `var(--space-16px)` | PANELUI-04 § Outcome |
| Form measure padding | `.form-stack` padding → `var(--space-24px)` | PANELUI-05 § Outcome |
| Locale tabs padding | `.locale-tabs` padding → `var(--space-16px) var(--space-24px)` | PANELUI-04 § Outcome |
| Cards bigger, one measure for both kinds | `.collection-grid` → `minmax(280px, 1fr)`, card `min-height: 168px` + `display: flex`, actions bottom-pinned by `margin-top: auto`. **The gutter stayed `var(--space-16px)` — it was never changed** — and the card's inner padding stayed `8px 12px`, the shipped value (an interim `16px 20px` was reverted on request). The `.blueprint-grid` modifier this board first added was **deleted**: collections and blueprints share one card, so they share one rule. Measured 360×185 → 372×189 at 1440 px. | PANELUI-02 § Outcome |
| Section heading font | `.form-section-title` must read as a heading, not body mono → `Geist / 500 / 18px` | PANELUI-06 § Outcome |
| Focus ring one token | `--color-focus: #cccccc`, `--focus-ring: 3px solid`, `--focus-ring-offset: 0`; 13 focus rules re-pointed | changelog |
| Content fades under the top bar | `.top-bar::after`: 24 px `linear-gradient(var(--color-white), transparent)`, `pointer-events: none` | changelog |
| Breadcrumb moved | no strip above the content area; the trail sits **under the page title** in the top bar; crumb hrefs normalised to `#/…` | changelog |
| Editor dividers partly back | a second amendment restored `border-bottom` on `.editor-header` and `.locale-tabs` ("die border so wie zuvor"). `.editor-fields` was not named and is still without a line — **open**, and visible on `#/site` | PANELUI-04 § Outcome |
| Structure editor spacing | six values set explicitly (wrapper padding `0`, no block border, header `8/12/0/12`, content `12/24/16/12`, add-button `16px` padding + `12px` margin, `.form-field label` `margin-top: 12px`), plus a trailing `margin-top` that was silently overriding the shorthand | `tests/panelStructureSpacing.test.js` |

## Panel-wide changes this board caused (not owned by one task)

- **Focus ring token.** Before: 13 focus rules drew 13 different rings (1 px / 2 px / 4 px
  black, offsets −2 / 0 / 1 / 2 px). Now: one token set (`--color-focus` / `--focus-ring` /
  `--focus-ring-offset`) in `admin.css`'s `:root`, referenced everywhere, verified live as
  `3px solid rgb(204, 204, 204)` at `outline-offset: 0px`.
  ⚠️ **Open accessibility consequence, the designer's to accept or reject:** #cccccc against
  the panel's white surface is ≈ 1.6:1. A focus indicator is usually held to 3:1
  (WCAG 2.4.11/2.4.13). On a dark surface (#2a2a2a) the same token is ≈ 9:1. For
  `PANELUI-01` the ring is now the *only* focus signal on the page-title link, since the
  underline was removed there. Options: keep as asked and accept it in light mode, or make
  `--color-focus` theme-dependent (e.g. a darker gray in light). Recommendation: theme the
  token, not the components — one line, no rule changes.
- **Token rename.** `--color-focus-ring` was a `box-shadow` value (`0 0 0 3px
  rgba(99, 102, 241, …)`), named as if it were the panel's focus ring — which the new token
  now is. Renamed to `--shadow-field-glow` (4 sites, value deliberately unchanged, so the
  indigo field glow still looks as it did). Its off-palette indigo is a **design question this
  board did not decide**.
- **`setBreadcrumbs` rewritten** to build DOM nodes instead of an `innerHTML` string (the
  static-analysis sink), and to route crumb links through the panel's hash router — they were
  root-absolute (`/pages`), which leaves the panel in a subdirectory install.

## Verification actually run (2026-11-26, worktree route `http://127.0.0.1:8099`)

| Check | Result |
| --- | --- |
| `npx jest --ci` | 24 suites / **340 tests passed** (baseline was 18 / 277; +6 suites, +63 tests) |
| `php vendor/bin/phpunit` | 1505 tests, 3734 assertions, 1 skipped — same as baseline |
| `php -l panel/index.php` | no syntax errors |
| `node --check` on `app.js`, `components/formSections.js` | clean |
| Console errors, `/panel/` (login, dashboard, pages, page editor, blueprints) | **0** |
| Live computed-style + pixel checks | see each task's § Outcome |
| Screenshots | pages list, page editor, blueprints — light and dark, 1440 px and 420 px |

## Three defects are recorded here but not owned by a task

They surfaced while measuring and are cheap to note now:

1. **Dead accordion CSS.** `.form-section-body` and `.form-section-body.collapsed`
   (`panel/css/admin.css:5216`, `:5220`) are never rendered — every generator emits
   `.form-section-fields` (`panel/js/app.js:6139`, `:6208`,
   `panel/js/components/entryEditor.js:70`). So the `cursor: pointer` header at
   `admin.css:5201` promises a click that nothing implements. PANELUI-06 builds on the
   markup that actually exists and deletes the dead pair.
2. **Duplicate `.form-section` / `.form-section-header` blocks.** Defined twice
   (`admin.css:4881` + `:5194`, headers `:4888` + `:5201`). The cascade wins
   **per property**, so the effective value is the union of both blocks — which is the trap:
   the later header block does **not** restate `border-bottom`, so the header's border comes
   from the *earlier* block at `:4892` and is in force today. PANELUI-04 and PANELUI-05
   each touch these rules — collapse them to one pair while in there, or state in the PR
   which block is authoritative. Full per-property table in
   [PANELUI-05](./PANELUI-05-form-section-1200.md).
3. **Settings inputs missed the radius token.** `.config-field input/select/textarea` use
   `border-radius: var(--space-4px)` (`admin.css:3235`) while every other select control
   moved onto one radius token in commit `9fac2a2` ("one radius token for every select
   control (E41)"). Named in [PANELUI-07](./PANELUI-07-inputs-1200.md) § Out of scope; a
   small task of its own.

## Verification (applies to every task in this board)

Per `../../skills/gestalt-workflow/SKILL.md` § Phase 3, on the **worktree's** route —
never `$DEV_URL`, which serves the main checkout:

| Stage | Command | Required for |
| --- | --- | --- |
| Panel JS | `npx jest --ci` | all tasks (markup/JS touched) |
| HTTP smoke | `curl -sf <worktree-route>/panel/` | all tasks |
| Console errors | Chrome API `/function` (AGENTS.md § Verification Workflow) on `/panel/` | all tasks |
| Visual | screenshot before/after, light **and** dark, desktop 1440 + mobile 390 | PANELUI-01 – 05, 07 |
| E2E | `npx playwright test --config tests/e2e/playwright.config.js` | PANELUI-06 (a new interaction) |

A fresh worktree has no `vendor/` and no `node_modules/` — symlink them first
(AGENTS.md § Task worktrees, step 2), or no test command runs.

## Definition of Done for this board

- [ ] Each task's acceptance criteria met with a before/after screenshot in light and dark
- [ ] The two recorded defects either fixed in place or filed as their own task
- [ ] `changelog.md` (root) carries one entry per change under `[Unreleased]`, English
- [ ] `changelog.md` entry names the rule changed (`admin.css:<line>`), not just the intent
- [ ] Every open decision below has a designer answer in the task file before merging
