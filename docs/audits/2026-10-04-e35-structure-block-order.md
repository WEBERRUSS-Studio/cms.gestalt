# Audit — E35: the structure blocks now reorder, and the reorder keeps the data (2026-10-04)

**Repo:** core (`cms.gestalt`) — `panel/**` is core work (decision 0002), forward-synced to
the site snapshot afterwards.
Role: Senior UX Engineer (Panel).

## User value

A structure field (social links, footer legal entries) is a **list whose order is the
output order**. The panel drew a grab cursor on every block header and offered no way to
change the order — and the two operations it did offer could lose a block.

## Harness

`php -S` instance of this worktree (no router), fixture collection `contact`
(`type: globals`, 16 fields, 2 structure fields) copied from the site snapshot. Admin,
1440 × 900. `site/config.php` and the fixture are not versioned.

## Defects, measured

### 1 — the affordance promised a drag that does not exist

Three blocks (Instagram / LinkedIn / Mastodon), header measured per block:

| Measure | value |
| --- | --- |
| `cursor` on `.structure-block-header` | **`grab`** |
| `draggable` attribute on the block | **`null`** |
| drag handlers in `app.js` (`draggable`, `dragstart`, `dragover`, `drop`) | **0** |
| move controls | **0** (only `structure-remove-btn`) |
| header `tabIndex` | `-1` (not reachable by keyboard) |

### 2 — remove + add loses a block

`removeStructureBlock` renumbered the **header** but never the **input names**, and the
name is the slot `collectGlobalsFormData` folds by.

Measured sequence: 3 blocks → remove the middle → names left as `social_items[0]`,
`social_items[2]` while the header read "Block 2" → add a new block, which computes
`newIndex = blocks.length = 2` → **two controls named `social_items[2].label`**
(measured `duplicateNameCount: 2`). Save. Stored content:

```
=== social_items
[{"label":"Instagram","url":""}]
```

Two blocks were on screen; **one** survived. The value typed into the kept block was
discarded because the empty new block shared its name and was read last.

### 3 — one click removes two blocks

The same re-index loop set an inline `onclick` on every remaining remove button **and**
left `data-params` on it; the document click delegation also dispatches the action.
Measured: 3 blocks → remove → 2 (correct, no inline handler installed yet) → remove again
→ **0**. One click, two blocks gone.

## Fix

1. **Reorder is real and keyboard-accessible**: `moveStructureBlock` + two chevron buttons
   per block, `disabled` at the ends — the same control pattern the blueprint editor already
   uses for fields (`.field-reorder-controls`, `opacity: 0.3` when disabled). `cursor: grab`
   is removed from the header: the affordance now matches the behaviour.
   The move swaps **values** between the two blocks, so every control stays in its
   name-slot and the order on screen is the order the transport folds.
2. **One re-index path** — `refreshStructureChrome()` re-derives `data-index`, the title,
   the move/remove params **and the control names** from the DOM. `addStructureBlock` and
   `removeStructureBlock` both call it; the inline `onclick` is gone.
3. **The header names the block**: `1 · Instagram` (ordinal + first sub-field value),
   falling back to `Block 1` while the value is empty. The first sub-field carries
   `data-action-input="updateStructureBlockTitle"` on its wrapper — the delegation resolves
   it with `closest()`, so no markup is spliced (the E33 lesson).
4. **Block chrome is translated**: `structure.add_block`, `structure.block_label`,
   `structure.remove_block`, `structure.move_up`, `structure.move_down` in both catalogues
   (en + de). Decision for this task: only the block chrome, not a panel-wide string hunt.

## Measured after

| Measure | before | after |
| --- | --- | --- |
| Move controls per block | 0 | **2** (up/down, chevrons, `aria-label`) |
| Disabled at the ends | n/a | up `[true,false,false]`, down `[false,false,true]` |
| Header `cursor` | `grab` | **`auto`** |
| Move reachability | header `tabIndex -1` | buttons `tabIndex 0` |
| Order after move up + two moves | — | `[Mastodon, LinkedIn, Instagram]`, names still `0,1,2` |
| Duplicate control names after remove + add | **2** | **0** |
| Blocks removed per click | **2** (3 → 2 → 0) | **1** (4 → 3, 3 → 2) |
| Stored content after reorder + remove + add | 1 block | **3 blocks in the new order**: `Mastodon, Instagram, Bluesky` |
| Block title | `Block 1` (no content) | **`1 · Mastodon`**, empty block → **`Block 4`** |
| Chrome strings | hardcoded English | resolved from the catalogue; German measured: `+ Block hinzufügen`, `Block nach oben/unten`, `Block entfernen` |
| Raw-key leaks in the rendered field | — | **0** |

Screenshot: `.local-evidence/e35-structure-blocks-move.png` (three blocks, chevrons, the
first up and the last down visibly disabled, `+ Add Block`).

## Tests

`tests/panelStructureBlocks.test.js` — 24 tests. The real `renderStructureBlock`,
`refreshStructureChrome`, `structureBlockTitle`, `structureBlockTitleForData`,
`escapeHtml`, `addStructureBlock`, `removeStructureBlock`, `moveStructureBlock`,
`updateStructureBlockTitle` are extracted from `app.js` and run in jsdom. Coverage:
titles (value and fallback), move controls and their disabled ends, catalogue strings,
title refresh wiring, both move directions, no-op past the ends, disabled state following
the new order, params re-indexed, names re-indexed on remove, **the measured data-loss
sequence** (remove middle → add → three distinct slots `0,1,2`), no inline handler next to
the delegated one, one block per click, `cursor: grab` absent from the CSS rule, move-button
styling including the disabled end, the wiring in `app.js`, and catalogue parity (both files
carry all five keys).

**Non-vacuity:** with the pre-fix `app.js` **and** `admin.css` from `main` swapped in,
**24 of 24** tests fail; with the fix, 24/24 pass (`e35-mutation.sh`).

Suites: PHPUnit **1323 tests / 3195 assertions** (1 pre-existing skip), Jest **180 tests /
8 suites** (was 156 / 7).

## Named gaps (not in this task)

- `Api.setLocale('de')` answers `{"success":true,"data":{"locale":"de"}}`, yet the panel
  still renders with `i18n.getLocale() === 'en'` after a reload. The German strings resolve
  correctly once the de catalogue is the active locale; **how the panel picks its UI locale**
  is a separate defect and gets its own task.
- `config('locale.default_locale')` is read by `api/locales/translations.php` while the
  harness config (and the site config shape) uses `locale.default`. Not measured further.
- Structure sub-fields are still validated server-side only (`validateForm` has no
  `structure` branch) — reported correctly since E34.
