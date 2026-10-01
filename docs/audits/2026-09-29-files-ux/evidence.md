# 2026-09-29 — Files-View: Senior-UX-Evaluation + Iteration (E26)

**Repo:** cms.gestalt · Branch `feat/files-ux-iteration` (→ PR → `main`)
**Measured against:** Live-Panel (Snapshot-Stand = „Vorher") und einer Preview-Install
(Kopie des Snapshot + die neuen panel-Dateien = „Nachher"), 1440 / 390 px, light + dark,
Playwright computed styles + echte Touch-Emulation (`hasTouch` → `hover: none`).

## Rolle

Senior Panel-UX-Evaluator + Implementer für die Files/Media-Bereich des Backend-Panel.
Expert-Frame: ein Medium-Manager („Uploads"-View) mit vier Rollen (admin, redakteur,
autor, mitarbeiter); die View ist alltag-Tool **und** Lösch-Kandidat (Orphan-Filter) —
damit ein Misstick löschable. Nutzerperspektives im Durchlauf: power-user (Bulk, Shortcuts),
occasional uploader, role-visitor ohne Upload-Perms, Touch-User, Keyboard-User,
Screen-Reader (i18n/heading), a11y-Auditor (WCAG 2.2 target size).

## Evaluation — Ist-Zustand (Vorher)

Stärken (blieben): Brutalist Panel-Stil (1px-Rahmen, hard Shadow, Mono-Versions),
E3-Räume, Confirm-Dialog vor Delete, Orphan-Badge + Usage-Index, Lightbox,
Bulk-Bar, i18n-Infra (`bulk.*`, `action.*`, `folder.*`, `toast.*` already present).

Befunde (severity):

| # | Sev | Lücke |
| --- | --- | --- |
| F1 | **P0** | **Ordner-Navigation tot.** `router.navigate(path)` discards `subdir`; der Handler always loads root. Folder ist eine Card ohne Öffnung → dead affordance. |
| F2 | **P0** | **Delete/Rename in Subfolders tot.** `api/files/{delete,rename}.php` accept no `subdir`; `validateFilename` rejects `/`. Files inside a folder could not be changed at all. |
| F3 | **P0** | **„Create New Folder"-Button unreachable.** Action not in `actionRegistry` → Button renders, click does nothing. |
| F4 | P1 | **Usage-Index session-cached, never invalidated.** Upload in a folder still showed the stale badge until reload. |
| F5 | P1 | **Action-Buttons only `:hover`.** No touch/focus fallback → invisible on Touch, keyboard-user never sees them (a11y + Misstick). |
| F6 | P1 | **Drop-Zone ohne Upload-Perms.** `mitarbeiter` sees a „Drop files here" affordance that cannot work (dead affordance). |
| F7 | P1 | **No window-level drop guard.** A file dropped outside the zone navigates away (lost upload, no feedback). |
| F8 | P1 | **Search ∩ Filter overwrite each other.** Orphans-Filter and Search replaced each other instead of composing; no „no results" feedback. |
| F9 | P1 | **Select-All selects invisible rows.** With a filter active, hidden files got selected → bulk-delete of what you never saw. |
| F10 | P2 | **Folder-Card anatomy inconsistent** vs. File-Card (own border/radius/badge rules). |
| F11 | P2 | **i18n broken in Files-View** — hardcoded EN despite existing keys (heading, search placeholder, Select All, Orphans only, Create New Folder, toasts). |
| F12 | P2 | **Heading counts files only** — folders not counted in „Uploads (N)". |

## Iteration (Nachher)

Panel-Stil beibehalten: B/W-Palette, 1px-Rahmen, hard Shadow, Typo-Leiter 18/15/13/11,
4/8-Ladder, **Cards heben nicht im Hover** (Shadow only), Buttons keep their Brutalist-Hover.

1. **F1/F2/F3** — Router parses `#/files?subdir=…`; handler uses `params.subdir`;
   `PathValidator::safeSubdirPath()` (new) validates the folder against the uploads root
   (base itself stays valid — the equality case!); `delete.php`/`rename.php` take `subdir`.
   Create-Folder opens a Confirm-Modal (name validation, i18n, toast).
2. **F4** — Usage-Index: TTL + explicit `invalidateFileUsage()` on upload/delete/rename.
3. **F5** — Reveal-Contract: `@media (hover: hover)` hides actions, `:hover` **or `:focus-within`**
   reveals; on Touch (`hover: none`) actions are always visible.
4. **F6/F7** — Drop-Zone only rendered for roles with upload rights; window-level guard
   catches drops outside the zone (toast + no navigation).
5. **F8** — Filter composition: Orphans ∧ Search (measured: 6 rows).
6. **F9** — Select-All skips hidden rows (3 of 9 selected with filter active).
7. **F10/F12** — Folder-Card = File-Card anatomy (measured: border `rgb(0,0,0)`, radius 6px,
   bg `rgb(255,255,255)`); heading counts files + folders.
8. **F11** — all Files-Strings → i18n keys (en/de), incl. `toast.folder_create_failed`.
9. **Touch (WCAG 2.2)** — `@media (any-pointer: coarse)`: action buttons 32px, checkboxes 24px
   (desktop keeps 28/18). Measured min target 24px, no horizontal overflow at 390px.

## Verification (Nachher, measured)

- **Touch-Emulation** (iPhone 13, `hasTouch`): `hover: none` matches → `.file-actions`/`.folder-actions`
  opacity **1** without hover; min target **24px**; lightbox nav **32px**; tap-to-close works;
  usage modal **374px** fits; bulk bar **329px** fits; **0 console errors**.
- **Behaviour**: folder navigation + breadcrumb back ✓; Create-Folder modal creates + i18n ✓;
  filter composition 6 rows + no-results row ✓; Select-All 3/9 visible only ✓;
  upload in subdir → badge „orphan" **without reload** ✓; rename+delete in subdir ✓;
  `mitarbeiter` sees no drop-zone ✓.
- **Tests**: phpunit **1213 OK** (1 skipped) — `PathValidatorTest` 69 tests, **5 new**
  `safeSubdirPath` cases (incl. base-itself valid, traversal rejected, `no/slash` rejected).
  E2E **115 passed / 3 skipped / 0 failed**; `40-files`, `90-roles`, `95-security` green.
- **Rendering**: light + dark @1440, mobile 390 (light + dark) — see images below.

## Evidence (images)

| File | Content |
| --- | --- |
| `files-admin-initial.png` | Vorher: root, dead Create-Folder button, folder card |
| `files-dark.png` / `files-mobile-390.png` | Vorher dark / mobile |
| `files-after-light-1440.png` / `files-after-dark-1440.png` | Nachher desktop light/dark |
| `files-final-mobile-390-dark.png` | Nachher mobile (24px checkbox, stacked header) |
| `files-folder-grid.png` | Folder-Cards with File-Card anatomy |
| `files-hover-actions.png` | Action-Buttons on hover (Shadow only, no lift) |
| `files-bulkbar.png` | Bulk-Bar with composed filters |
| `files-usage-modal.png` | „Used by"-Modal (i18n title) |
| `files-lightbox.png` | Lightbox (32px nav on touch) |
| `files-mitarbeiter.png` | Role without upload rights: no drop-zone |
| `measurements-after.json` | computed styles + touch emulation + behaviour assertions |
