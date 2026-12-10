# QUALITY-35: A stored API token name is never looked at again — rotate, truncate, and a tripwire with holes

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-10 — PR #139, merge commit `08ebc977`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `08611139` —
> `core/security/api-token-manager.php:287` (`'name' => $old['name']` inside `rotate()`, no
> validation), `api/tokens/create.php:50` (`trim(Sanitizer::string($name, 128))` before the
> manager), `tests/panelTokenNameAttributeEscaping.test.js:175` (the `FORBIDDEN` pattern)
> **Source:** post-merge review pass of PR #131 (QUALITY-29). That row closed the sink and the
> creation rule; these are the paths it named and left, each now measured.

QUALITY-29 fixed two places: the panel escapes the token name at the `data-params` sink, and
`ApiTokenManager::assertValidName()` refuses `< > " '` and control characters **at creation**.
The name's whole life is not just creation.

## What is open, measured

1. **Rotation copies the stored name without re-validating it.**
   `ApiTokenManager::rotate()` writes `'name' => $old['name']`
   (`core/security/api-token-manager.php:287`); `assertValidName()` is called from `create()`
   only (`:83`, the single call site in `core/`, `api/`, `modules/`). A name stored before the
   character rule — or written into `content/api_tokens.json` by hand or by an older build —
   therefore survives **every** rotation, forever. Today that is harmless only because the sink
   escapes; the model is not where the guarantee lives.
2. **An over-long name is silently truncated, not refused.**
   `api/tokens/create.php:50` runs `trim(Sanitizer::string($name, 128))` **before** the manager
   sees the value. Measured: a 201-character name comes back 128 characters long (tail intact
   from the middle of the input), so `assertValidName()`'s length branch
   (`MAX_NAME_LENGTH = 128`, `:365`) cannot fire over HTTP. Consequence for the record: the
   QUALITY-29 changelog entry's sentence about a 129-character name answering the message
   *"Token name must be 1-129 characters"* is **not true through the endpoint** — that name is
   truncated and created. (The same entry's pointer `api/tokens/create.php:71-76` is two lines
   off; the try/catch is at `:73-79` on that baseline.)
3. **The tripwire's pattern has holes in both directions.**
   `FORBIDDEN = /data-params=(?:"|')\$\{(?!escapeHtml\()[^}]*JSON\.stringify\(/`
   (`tests/panelTokenNameAttributeEscaping.test.js:175`) requires the interpolation to start
   immediately after the opening quote. Probes run against it today:

   | input | verdict | truth |
   | --- | --- | --- |
   | `data-params='${escapeHtml(JSON.stringify({name}))}'` | not flagged | correct |
   | `data-params='${window.escapeHtml(JSON.stringify({name}))}'` | **flagged** | false red — it is escaped |
   | `data-params='p${JSON.stringify(v)}'` | **not flagged** | false clean |
   | `data-params='{"a":1}${JSON.stringify(v)}'` | **not flagged** | false clean |
   | `data-params='X' + JSON.stringify(v)` (string concat) | **not flagged** | false clean |

   A guard whose false-clean cases are the shapes nobody wrote yet is a guard that reports the
   present and protects the future.

## Subtasks — taken 2026-12-10

- [x] 1. **Decided: rotation re-validates.** `ApiTokenManager::rotate()` now calls
      `assertValidName(trim($old['name']))` before it writes anything
      (`core/security/api-token-manager.php`), so a name stored before the character rule fails at
      the next rotation with the manager's own message — `api/tokens/rotate.php:75` already answers
      `\InvalidArgumentException` with 400, so no endpoint change was needed. The token keeps
      working; it just cannot be rotated until its name is acceptable, which is the one act an
      admin can take about it. **Rejected alternative, recorded:** validating the store on load —
      one bad name would then take every token in the file down, and a credential store is not the
      place to be strict about availability. (That is why this needed no Decision record: the
      stricter choice was the one that would have required one.)
- [x] 2. **Refuse over-long instead of truncating.** `api/tokens/create.php` no longer runs
      `Sanitizer::string($name, 128)` before the manager — it passes the trimmed name and lets
      `assertValidName()` answer. Measured over HTTP (E2E, `60-users-tokens.spec.js`): a
      129-character name was answered **201** before this row and **400** with the message naming
      `1-128` after. `strip_tags()` went with it: a name containing markup was silently shortened
      too, and the manager refuses those characters outright. The now-unused
      `use gestalt\Sanitizer;` import is gone.
- [x] 3. **The scan widened and pinned.** The single regex is replaced by a value scan
      (`tests/panelTokenNameAttributeEscaping.test.js`): raw `JSON.stringify(` must sit inside an
      interpolation whose next characters are `escapeHtml(` or `window.escapeHtml(`, wherever in the
      value that interpolation is; the concatenation form is caught by looking past the closing
      quote. The five probes are now fixtures, and the old pattern's verdicts were re-measured in
      this worktree to record what it got wrong:

      | probe | old pattern | new scan |
      | --- | --- | --- |
      | `${escapeHtml(JSON.stringify(x))}` | not flagged | not flagged |
      | `${window.escapeHtml(JSON.stringify(x))}` | **flagged** | not flagged |
      | `p${JSON.stringify(v)}` | **not flagged** | flagged |
      | `{"a":1}${JSON.stringify(v)}` | **not flagged** | flagged |
      | `'data-params="' + JSON.stringify(v)` | **not flagged** | flagged |

      A sixth fixture pins the boundary: a plain interpolation with no JSON
      (`data-params='{"raw":"${currentPage - 1}"}'`, app.js:424) is **not** this row's business —
      shipped `panel/js` carries ~100 such attributes, and turning them red would be a wall of
      noise, not safety.
- [x] 4. **The live store looked at, read-only.** `content/api_tokens.json` on the host holds
      **0 tokens**, so **0 names** would be refused by the new rotation rule: nothing to rename,
      nothing to invalidate, and the credential file was not touched. (The measurement is in the
      row, not in a migration — a store with no rows needs no migration.)

## What the review claimed and did not reproduce

- **"The panel leg also truncates the name client-side, so the panel shows it as saved"**
  (`panel/js/api/tokens/ui.js`). That file does not exist, and the panel has no truncation to find:
  the token-name input (`panel/js/app.js:3941`) carries no `maxlength`, and `createApiToken` reads
  `.value.trim()` (`:3980`) and posts it. So the 400 from subtask 2 is reachable from the panel and
  is shown — the review's E5 residual is closed by measurement, not by a fix.
- The row's own `:287`/`:50` pointers were right; the QUALITY-29 changelog entry's
  `api/tokens/create.php:71-76` is two lines off (the try/catch is at `:73-79` on that baseline),
  and its sentence about a 129-character name answering 400 was **not true over HTTP** until this
  row. The correction rides in this row's changelog entry, appended rather than rewritten.

## Definition of Done

- [x] Red first for each of the three, each on unmodified code: the three rotation tests failed
      (`Failed asserting that exception of type "InvalidArgumentException" is thrown`) before
      `rotate()` validated; the E2E over-long test failed with `Expected: 400 / Received: 201`
      before `create.php` stopped truncating; the old scan's five verdicts are the table above.
- [x] `ApiTokenManagerTest` 32 tests / 90 assertions, the Jest scan suite 7 tests, the E2E token
      spec 10 passed on the branch; PHPUnit, Jest, PHPStan green (numbers in the commit).
- [x] The QUALITY-29 changelog sentence corrected by append, with the measurement that corrects it.
