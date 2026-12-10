# QUALITY-29: A token name must not be able to close its own HTML attribute

> **Priority:** 🔴 P0 | **Status:** ✅ Merged 2026-12-10 — PR #131, merge commit `9e375ac9`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `68f9bf3c` —
> `panel/js/app.js:3910` and `:3913` interpolate `JSON.stringify({ raw: t.id, name: t.name })`
> into a single-quoted `data-params` attribute; `core/security/api-token-manager.php:361`
> (`assertValidName`) checked length only; `api/tokens/create.php:50` sanitizes with
> `Sanitizer::string()` = `strip_tags` + truncate
> **Source:** architecture/codebase assessment 2026-12-10, § XSS residual holes — the one spot
> in the panel where author-supplied text reaches markup with no escaping at all

The panel builds HTML by string concatenation and hands it to `innerHTML` (105 `innerHTML`
sinks, 1 708 template interpolations measured in `panel/js`). Its one escaper,
`app.js:7582 escapeHtml()`, escapes `& < > " '` on purpose — its own comment names the reason:
"values land in double- AND single-quoted attributes (`data-params='{"slug':…}`)". Every other
`data-params` site follows that rule; two do not: the API-token table's rotate and revoke
buttons put the **token name** into `data-params='…'` through `JSON.stringify()` alone.

`Sanitizer::string()` strips tags and truncates — it does not remove `'` or `"`. So a token
named `ci'deploy"x <img>` stores fine, comes back from `/api/tokens/index.php` verbatim, and
the first `'` closes the attribute inside the admin panel: everything after it becomes
attributes of that button or new elements in the row. What stands between that and execution
is the nonce-only CSP (`core/security/headers.php:170`, pinned by `CspPolicyTest`) — one layer,
accidental for this path, since the escaper exists precisely to make it unnecessary.

## Subtasks

- [x] 1. **Behaviour pin first** — extract `window.renderTokenTable` out of the `app.js` IIFE
      (the file cannot be imported; `tests/setup.js` mocks `document.getElementById` to `null`,
      so the markup is asserted as the string the renderer produced — that string is what the
      browser's HTML parser receives) and assert the attribute decodes back to the exact JSON,
      hostile name included. Red on `main`: the read-back value is the truncated
      `{"raw":"tok_…","name":"ci`.
- [x] 2. **Escape at the sink** — `data-params='${escapeHtml(JSON.stringify({…}))}'`, the
      idiom the same file already uses at `:4867` (translation-matrix buttons) and `:4353`.
- [x] 3. **Tripwire, not a one-off fix** — no shipped file under `panel/js/` may interpolate a
      bare `JSON.stringify(…)` into a quoted `data-params` attribute. Non-vacuity measured two
      ways: the scan flags the shape planted in `panel/js/routes/admin.js:119` (reverted), and
      it accepts the `escapeHtml(JSON.stringify(…))` form.
- [x] 4. **Refuse the structural characters where the token is created** —
      `assertValidName()` gains the `< > " '` and control-character rule. `&` stays legal: it is
      escaped, not structural, and existing names keep working. `api/tokens/create.php` already
      maps `InvalidArgumentException` to a 400 with the message (`:71-76`), so no endpoint change.
- [x] 5. **E2E leg** — the live panel refuses a name that would break the attribute (400) and a
      name that only needs escaping (`e2e-a&name…`) round-trips through the revoke button's
      attribute. Mutation-proven: with the server rule removed the creation answers **201** and
      the spec names the line.
- [x] 6. **Debt honesty** — the fix adds 3 comment lines to `panel/js/app.js`, a file already in
      `tests/baselines/file-length.txt`; the baseline number is corrected to the measurement
      (9 790 → 9 793), which is what `FileCohesionRuleTest` demands ("correct the number").
- [x] 7. **Found on the way, fixed here** — the over-length message interpolated the *measured*
      length instead of the limit: a 129-char name answered "Token name must be 1-129
      characters." Now it names `MAX_NAME_LENGTH`, pinned by a test.

## Definition of Done

- [x] The hostile-name attribute round-trips in a Jest spec that reads the shipped function.
- [x] A scan refuses the unescaped shape anywhere under `panel/js/`, proven to see it.
- [x] The server refuses the markup-breaking characters at creation; a legal name still works.
- [x] PHPUnit (2 243 / 6 789 / 11 skipped), Jest (47 suites / 540), E2E on the touched screens
      (`specs/60-users-tokens.spec.js` 9/9, `specs/95-security.spec.js` 8/8) green on this branch.
- [x] `changelog.md` entry, row and board counts true against the table.

## Limits of this row

- The scan covers the `data-params` attribute pattern, not every attribute sink in the panel.
  Other unescaped interpolations exist and were measured but are **not** in this row's scope,
  each with a guard that currently holds: `app.js:4030`/`:4035` (the one-time token secret,
  `bin2hex(random_bytes(32))`), `app.js:4672`/`:4828` (locale codes, pattern-validated in
  `core/i18n/locale-config.php:31-40`), `app.js:5334`/`:5388` (blueprint numeric options),
  `site/components/head.php:30-31` (`$description`/`$pageTitle` depend on the caller).
  Filed as follow-up, not fixed drive-by.
- Rotating a token copies the stored name without re-validating it (`api-token-manager.php:286`),
  so a name stored before this row can outlive the rule. Its output is now escaped, which is the
  half that protects every reader; deleting the legacy names is not this row's act.
