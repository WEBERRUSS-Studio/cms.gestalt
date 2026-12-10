# QUALITY-30: "Max 30 lines per function" gets a gate for the panel, not just for PHP

> **Priority:** 🟡 P2 | **Status:** ✅ Merged 2026-12-10 — PR #132, merge commit `1ae62d2d`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `68f9bf3c` —
> `tests/core/CodeLengthRuleTest.php:38` sets `ROOTS = ['core/', 'modules/']`; the rule it
> enforces is read from AGENTS.md ("Max N lines per method"), and the JavaScript rule at
> AGENTS.md:452 ("Max 30 lines per function — split otherwise", repeated at
> `.agents/rules/javascript.md:8`) has no reader at all
> **Source:** architecture/codebase assessment 2026-12-10 — the one house rule with no gate

The method-length rule has been mechanical since 2026-12-07 and it works: 44 PHP bodies were
listed as debt that day and the list has only shrunk since. Its JS sibling has never been
measured. That is not a hypothetical gap — the panel is where the code lives: 17 245 lines of
first-party JS under `panel/js/`, of which `app.js` is 9 790.

Measured on `main` with a brace-span scanner (the same measure the PHP ratchet states: the line
of the opening `{` through the line of the matching `}`, inclusive): **571 named functions under
`panel/js/`, 135 of them over the 30-line limit, in 22 of the 24 files.**

| File | over 30 | largest body |
| --- | --- | --- |
| `panel/js/app.js` | 85 of 292 | `renderPageEditor` 250 |
| `panel/js/components/entryEditor.js` | 13 of 24 | `EntryEditorModule` 960 |
| `panel/js/blockEditor.js` | 7 of 32 | `initBlockEditor` 980 |
| `panel/js/routes/collections.js` | 3 of 4 | `register` 539 |
| `panel/js/store.js` | 4 of 64 | `loadEntry` 122 |

`app.js` averages 27.1 lines per named function and its median is 17 — the average is healthy,
and that is exactly how the maximum went unnoticed. It is also why `FileCohesionRuleTest`'s
header claimed app.js "passes its JS analogue of that rule with room to spare (~22 lines per
function)": the JS analogue did not exist; the sentence was an estimate about the mean, and the
rule is a maximum.

## Subtasks

- [x] 1. **A measure that can be trusted.** The scanner masks what is not code (comments,
      string and template text, regex bodies) before counting braces, because `/\d{2}/` and
      `` ` }{ ` `` both move a body's end otherwise. Cross-checked against `@babel/parser`'s
      AST over all 24 shipped files: **571 named functions on both sides, none missing, none
      extra, no span difference.** One real disagreement surfaced and was fixed: a keyword-only
      filter skips `api.js:106 async delete(endpoint, data = {})` — a method *named* `delete`.
      `@babel/parser` is jest's own internals, not a dependency of this project, so the scanner
      ships and the fixtures below are what makes it trustworthy.
- [x] 2. **Fixtures for the hard cases** (`tests/panelFunctionLength.test.js`): braces in
      strings, template text, a nested template inside `${ }`, a regex with a brace and a
      character class, line and block comments, `if/for/while/switch/catch` headers (a branch is
      not a function), the `async` keyword sitting between `=` and the parameter list, and the
      boundary itself — 30 lines is inside, 31 is outside.
- [x] 3. **The gate, no-drift like its PHP sibling**: the limit is read out of AGENTS.md
      (`Max N lines per function`), so the document and the test cannot disagree.
- [x] 4. **The debt, listed honestly**: `tests/baselines/js-code-length.txt`, 135 entries
      `<path>::<name> <lines>`, per-file counts in its header. The four largest are module
      factories (`initBlockEditor` 980, `EntryEditorModule` 960, `register` 539/269) — those are
      QUALITY-05's decomposition targets, listed rather than skipped, because a ratchet that
      hides its biggest numbers is a ratchet nobody believes.
- [x] 5. **Both legs proven to bite** (mutations, reverted):
      a 40-line `const plantedLongArrow = (a) => {…}` appended to `panel/js/theme.js` →
      **"panel/js/theme.js::plantedLongArrow — 40 lines (limit 30)"**, 1 failed;
      `store.js::loadEntry` listed as 130 while it measures 122 → **"measured 122, listed 130;
      correct the number"**, 1 failed.
- [x] 6. **The stale claim corrected** in `tests/core/FileCohesionRuleTest.php`'s header: the
      JS analogue now exists, app.js is 9 790 lines (not the 11 155 that sentence still said),
      and the 85/292 measurement is stated where the estimate used to be.

## Definition of Done

- [x] The rule is measured by a test that reads its number from the rule document.
- [x] Existing debt is listed and the list may only shrink (stale, gone, or inside-the-limit
      entries fail, naming the line to fix).
- [x] The scanner's accuracy is stated as a measurement, not a claim (571/571 against a parser).
- [x] Jest 47 suites / 544 tests green (main: 46 / 535); PHPUnit green — 2 240 tests, 11 skipped
      in this worktree (6 778 assertions there against 6 787 in the main checkout, and the
      per-test diff is exactly the three file-listing tests that see the main checkout's
      gitignored files: `UpdateBackupBehaviourTest`, `ContentDirectoryListingTest` ×2 — not a
      change in behaviour).
- [x] `changelog.md` entry, board row and both count sentences recomputed from the table.

## Limits of this row

- The gate is a ratchet, not a cleanup: 135 bodies stay over the limit after it lands. It stops
  new ones and makes the number visible. Paying it off is per-entry work — the app.js half is
  QUALITY-05, which is already on the board.
- Anonymous callbacks are invisible by design, mirroring `CodeLengthRuleTest`'s rule that only a
  unit someone navigates to by name is measured ("a callback passed to `forEach` has no name to
  argue about"). A 200-line inline callback therefore passes. Recorded, not fixed here.
- Scope is `panel/js/` because that is where the rule is written (AGENTS.md "Admin Panel
  (JavaScript)", `.agents/rules/javascript.md` "JavaScript (admin panel)"). `site/js/nav.js`
  (frontend) is outside it; `panel/assets/lucide.min.js` is an upstream artifact and already
  excluded by the file ratchet.
- The scanner counts, it does not parse. It is cross-checked against a parser on this tree and
  pinned by fixtures; a future construct it mis-reads shows up as a wrong number in this file's
  own measurement, not as a silent pass — the stale-entry leg compares the listed number with
  the measurement every run.
