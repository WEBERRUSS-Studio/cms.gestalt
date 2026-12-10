# QUALITY-35: A stored API token name is never looked at again — rotate, truncate, and a tripwire with holes

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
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

## Subtasks (the shape of the fix, not yet taken)

- [ ] 1. **Decide where the name's validity lives.** Either `rotate()` re-validates
      (cheap, one call — and a stored hostile name then fails at the next rotation, which is
      the reachable enforcement point), or the store is validated on load (refuses the whole
      file, which is the stricter and noisier choice). Decision first, code after — this is
      model behaviour, so it gets a record if the answer is "validate on load".
- [ ] 2. **Refuse over-long instead of truncating** — `api/tokens/create.php` should pass the
      raw trimmed name to the manager and answer 400 with the manager's message; a silent
      truncation is a surprising success. Pin: 129 characters → 400, and the message names
      `MAX_NAME_LENGTH`.
- [ ] 3. **Widen and pin the scan** — match an interpolation anywhere inside the quoted
      attribute, accept `escapeHtml(` **and** `window.escapeHtml(`, and add the concatenation
      form. Each of the five probes above becomes a fixture: three must flag, two must not.
- [ ] 4. **One-time look at the live store** — how many names in `content/api_tokens.json`
      would today fail `assertValidName()`? Measure, report, and decide rename-or-invalidate
      with the owner rather than rewriting a credential file in a feature PR.

## Definition of Done (for whoever takes it)

- [ ] Red-first for each of the three: a rotation of a hostile stored name is refused (or the
      store is refused), an over-long HTTP name answers 400, the scan flags the three planted
      shapes and accepts the two escaped ones.
- [ ] `ApiTokenManager` tests, the Jest scan fixtures, and the E2E token spec green on the
      branch; PHPUnit and the panel suite green.
- [ ] The QUALITY-29 changelog sentence corrected (records are appended, not rewritten — the
      correction rides in this row's changelog entry).
