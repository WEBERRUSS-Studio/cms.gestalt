# 0063 — Save conflicts are visible: field-aware 409 replaces silent last-write-wins

**Date:** 2026-12-13
**Status:** accepted
**Supersedes:** [0036](0036-same-field-concurrency-is-last-write-wins.md) for the **wire doors**
(the panel and the content API); 0036's merge semantics (C55) and its revision-before-write
survive in full, and 0036 stays the decision for writers that carry no token (imports, revision
restore, CLI — named below).
**Deciders:** agent, in the two roles the change gates on — designer for the conflict UX
(design authority) and architect for the token contract. The maintainer may re-open; the record
then gets a successor, not an edit.
**Related:** [0036](0036-same-field-concurrency-is-last-write-wins.md),
[0052](0052-one-api-response-path-the-jsonapi-helpers-emit.md) (the ETag allow-list —
this token is **not** the ETag machinery),
`tests/core/ConcurrentSaveTest.php` (C55), `tests/core/SameFieldConcurrencyTest.php` (0036).

## Context

0036 decided same-field concurrent saves are last-write-wins with revision recovery, and named
its own door back: a 409 was "addable later" once three things existed — a conflict UX the
designer has decided, the autosave interaction, and `Page::save` parity. This record walks that
door. The measurement that keeps it careful: the page block editor autosaves at a 2 000 ms
debounce (`panel/js/pageEditor.js`), so a naive 409 fires while typing — the exact storm 0036
rejected it for. The entry editor has no autosave timer (explicit saves only); both paths merge
different fields silently today (C55) and that merge must stay intact and silent.

## Decision

**A same-field collision at a wire door is visible and resolvable, not silent.** Two writers who
change different fields still merge silently (C55, re-pinned, unchanged). Two writers who change
the **same** field collide as a defined refusal: the second save answers **409 with the current
state**, writes nothing, records no revision, and the panel turns that into the decided conflict
dialog. Three parts, one contract, no half of it shipped without the other:

### 1. The token contract (architect)

- **Strong per-locale version, not an HTTP ETag.** `Etag::generate` (0052's allow-list) is a weak
  representation validator; concurrency needs a strong write precondition. The token is its own
  value over the fields.
- **Defined over the canonical serialization** (`FieldVersion`, one new helper): the stored field
  map as `ContentReader::read()` returns it (strings, one file per locale), plus the
  blueprint-declared fields; sorted by name, length-prefixed `name␟value` pairs hashed
  (`sha256`), a field absent from the file carries a fixed sentinel fingerprint. A no-op save
  keeps the token; a real edit changes it; key order and trailing-newline variants cannot move
  it.
- **File token plus per-field fingerprints.** Reads (`api/entries/show.php`,
  `api/pages/show.php`) carry `version` (file token) and `field_versions` (map field → hash).
  Saves (`api/entries/update.php`, `api/pages/update.php`) carry both back; the per-field map is
  what makes the collision test **field-aware**. The write door's token is recomputed from the
  post-write disk state (the `toArray` pair), so a client that saves again claims the state its
  own save produced — no self-conflict.
- **The check runs inside `withContentWriteLock()`** against the freshly read disk state — the
  same closure where the C55 merge already re-reads. The rule is a per-field three-way merge
  (claim-aware): for each field the call carries, submitted value, the caller's claim, and the
  disk state meet. A field submitted **as claimed** (untouched) is dropped from the write and the
  disk value survives — this is what keeps C55 silent even for full-form saves, where the form
  still shows a newer value nobody touched. A field the caller **changed** (submitted differs from
  the claim) writes when disk still equals the claim, and **conflicts** when disk moved away from
  the claim too — divergence on the same field. A submitted field the claim has no fingerprint
  for conflicts by construction; convergent writes (both moved to the same value) are no-ops,
  never conflicts.
- **Defined refusals:** missing or malformed token → **400** ("this write carries no
  precondition"); stale same-field → **409** carrying the current fields and the fresh token
  map, **no write, no revision**. A field removed by a blueprint change conflicts only if this
  call changes it.
- **Required from day one, no compatibility branch:** 0.1.0 is unreleased and panel and API ship
  together; there is no legacy client to keep. No config switch, no legacy-LWW window.
- **Writers without a token keep 0036's semantics** — imports, revision restore, `saveAs`
  mechanics, CLI commands: they are single-writer paths run by the operator or the system, and
  the record says so rather than pretending the token is everywhere. The wire doors are the
  enforcement surface.
- **`Page::save` carries the same contract** — same helper, same refusals, same page editor.

### 2. The conflict UX (designer)

- **Autosave stops first.** A 409 pauses autosave immediately; the status line reads
  `Conflict — autosave paused` (`autosave.conflict`). Autosave resumes only after a save
  succeeds or the record is reloaded. This is the storm answer 0036 required before a 409
  could exist.
- **One dialog, three actions, named by what they do to the values:**
  - **Keep editing** (default focus — neither writer loses yet; autosave stays paused; the
    editor can save again when ready and see the conflict again);
  - **Load their version** (server state wins — reloads the record, discards local edits; this
    is destructive to *the editor's own* unsaved work, so it carries a confirm, the
    `showConfirm` pattern);
  - **Overwrite their changes** (local state wins — one explicit press, refreshes the token and
    re-sends; the overwritten value is in the revision history, and the record says so).
- **No side-by-side compare.** Diffing two states inside the panel is a second product; the
  revision history *is* the compare view (restoring from it stays the recovery path). Stated,
  not omitted.
- **Field marking:** the inputs of the conflicting fields take a visible warning marker
  (`field-conflict` outline) that survives the dialog closing and clears when the field is
  edited; the dialog names the fields.
- **Keyboard contract:** focus moves into the dialog on open, Tab is trapped, Escape chooses the
  default ("Keep editing"), focus returns to the trigger. The whole conflict is operable
  keyboard-only.
- **Copy, en:** dialog title `Save conflict`; body `Someone saved this {entry|page} while you
  were editing. Your changes to: {fields}.`; actions `Keep editing` / `Load their version` /
  `Overwrite their changes`; status `Conflict — autosave paused`.
- **Copy, de:** `Konflikt beim Speichern`; `Ein anderer Nutzer hat diesen {Eintrag|Seite}
  gespeichert, während du bearbeitet hast. Deine Änderungen an: {fields}.`;
  `Weiterbearbeiten` / `Der Version laden` / `Ihre Änderungen überschreiben`;
  `Konflikt — Auto-Speichern pausiert`.
- Both catalogs land together; the panel label/key-parity tests keep the two complete.

### 3. What survives from 0036, explicitly

- **C55's different-field merge is untouched and re-pinned** — the conflict test is a filter on
  the fields this call changes, not a file-wide gate; a coarse file-hash-only check would
  destroy it, which is why the per-field map exists.
- **Revision-before-write stays** — it is 0036's recovery leg for every writer without a token,
  it is what makes "Overwrite their changes" an informed act, and it is what "Load their
  version" vs. restore compares against.
- `SameFieldConcurrencyTest` keeps its meaning for the token-less path; the conflict matrix
  lands beside it.

## Rejected alternatives — recorded, not hidden

- **File-hash-only precondition.** One token per file: simpler, and it would reject saves that
  change disjoint fields — the C55 merge, silently merged for a decade, turned into noise. The
  per-field map is the answer.
- **Weak ETag / `If-Match` (RFC 7232) on the write.** 0052's ETag machinery is a GET caching
  tool (weak `W/` validators); reusing it would couple a caching decision to a concurrency
  contract and its allow-list to a different purpose.
- **Compare dialog.** Named above — the revision history already is that view; a second one is
  scope with no owner.
- **Keep LWW (leave 0036).** The silent half of "silent LWW" was always the defect: recovery
  after the fact is survivable, but an editor should see a collision while it can still choose.
- **Autosave off, then 409.** Turning off autosave to make 409 cheap trades one loss class
  (crash loses work) for another (collision surprises) and punishes the common no-conflict
  case for a rare one. Pausing on conflict costs only when a conflict exists.

## Consequences

- The wire shape gains additive keys (`version`, `field_versions`) — existing keys stay
  byte-identical; the panel store rides them without a second truth.
- The update endpoints gain a defined 400; every existing scripted caller (panel, E2E, API
  tests) carries the token from the change that enforces — main stays green at every boundary.
- The developer guide states the token semantics and the 400/409 shapes; the user guide's LWW
  sentence is replaced in the same change the dialog ships in — documents describe the product
  at the revision that carries them.
- Globals, bulk operations and the blueprint editor ride the same doors (they post to the same
  endpoints) and get the token mechanically; the blueprint/config write paths are *not* in this
  contract (they keep last-write-wins, recorded here).
- Reverting the conflict UX leaves a working panel with defined 409/400 refusals; reverting the
  contract removes both halves together.
