# QUALITY-34: The JS length gate stopped one thing it claimed to stop — the ratchet only shrank

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-10 — PR #136, merge commit `43ef663d`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `348d8ddc` —
> `tests/panelFunctionLength.test.js:567` read `fn.span < listed`, and
> `tests/baselines/js-code-length.txt:124` listed `panel/js/app.js::renderTokenTable 50`
> while the shipped scanner measures **53** on that commit; the merge CI of PR #131 was green
> **Source:** post-merge review pass of PRs #130–#132 (the reviewer role of the same session
> that wrote QUALITY-30) — the finding is the review's, the fix and its proof are this row's

QUALITY-30's header states: *"The ratchet bites in both directions … a listed function that
is gone, has come down to the limit, or whose number no longer matches the measurement fails
too."* The code implemented three of those four:

```js
} else if (fn.span < listed) {   // ← shrink only
```

So a listed body could **grow** and nothing noticed. It did grow, immediately and on `main`:
PR #131 (QUALITY-29) added three comment lines inside `renderTokenTable`, the file-length
baseline was corrected (the row thought of that), the function-length baseline was not, and
every CI leg on that PR was green. Listed 50, measured 53. A ratchet that refuses a number
coming *down* but accepts one going *up* is not a ceiling, it is a suggestion.

The same review asked where else the scanner misreads, and the answer mattered: a body whose
closing brace the mask loses measured `lineOf(-1) = 1` — a function reported as **one line**,
the one failure mode a length gate must not have, because it passes.

## Subtasks

- [x] 1. **Red first, on shipped code** — the assertion becomes `fn.span !== listed` and the
      suite answers, before anything else changes:
      `panel/js/app.js::renderTokenTable — measured 53, listed 50`. This is not a fixture, it
      is the live tree: the hole was open on `main` since QUALITY-30 landed.
- [x] 2. **Correct the debt number** — `tests/baselines/js-code-length.txt` now carries the
      measured 53.
- [x] 3. **Mutation proof of the fixed direction** — one line inserted inside
      `renderTokenTable`'s body → red, naming `measured 54, listed 53`; reverted → green.
      (On the old assertion the same mutation was green — that is the defect's own shape.)
- [x] 4. **Mask hole: a comment inside `${ }`** — the interpolation scan blanked quotes but not
      comments, so a `{` in a comment there moved the interpolation's end and the body's end
      with it. Measured on the old scanner: a four-line body reported as `f@1=1`. Now masked;
      fixture pinned (`f@1=5`).
- [x] 5. **Naming holes** — a unit assigned through a compound operator (`panel.save ||=
      function …`, `store.onDone ??= () => …`, `acc += function …`) produced **no name at all**
      (the old code read the operator character as the target), and a member with two modifier
      keywords (`static async get value()`) matched no pattern. Both measured as *nothing*
      before, both named and measured now; fixtures pinned.
- [x] 6. **No silent one-liner** — `matching()` returning −1 now throws, naming the file, the
      function and the line, instead of measuring 1 line. Fixture: an uncloseable body throws.
- [x] 7. **Zero drift measured, in both directions** — the old and the new scanner run side by
      side over every shipped `panel/js/*.js`: **0 files changed measurement**, while the four
      synthetic shapes above changed behaviour. That is what separates a hardening pass from a
      re-baselining pass.
- [x] 8. **A examined-and-left-alone, recorded** — the `/` after `}` (division or regex, only a
      parser knows): 22 occurrences in shipped `panel/js`, every one template text, and removing
      `}` from the value-start set changed no measurement in the tree. Kept as a named limit
      rather than a guess; the comment in `mask()` says so.
- [x] 9. **The header's own claim corrected** — it listed `renderPageEditor 250` and
      `generateFieldHtml 229` as the 4th and 5th largest bodies; sorted from the baseline they
      are 6th and 7th (`routes/files.js::register 269`, `blockMenu.js::initBlockMenu 266` are
      4th and 5th). The list now says where it comes from.

## Definition of Done

- [x] The ratchet refuses growth as well as shrink, with the live mismatch shown red first and
      the mutation shown red after the fix.
- [x] Four scanner shapes that produced a false clean now measure correctly, each pinned by a
      fixture, and no shipped measurement moved (side-by-side old/new over 24 files: 0 drift).
- [x] Jest **48 suites / 553 tests** on the branch (main same harness: 549), PHPUnit
      **2 225 / 6 779 / 11 skipped** unchanged (no PHP touched). Corrected 2026-12-10: those
      totals were read against `main @ 348d8ddc`, before this branch's sync; the synced branch
      measures **2 233 / 6 830 / 11 skipped**, the 8-test difference being exactly the methods
      PR #135 added (`git diff 348d8ddc..08611139 -- tests`: 2 files, 8 new test methods). The
      claim that matters holds — the count does not move on either tree.
- [x] Row, board counts and `changelog.md` true against the table.

## Limits of this row

- The scanner is still a scanner. Anonymous callbacks remain invisible (the same line
  `CodeLengthRuleTest` draws for PHP closures, already recorded in the baseline header), and
  so do computed member keys (`[Symbol.iterator]() {}`). Both are named, not fixed: closing the
  callback case means deciding whether the rule counts call-site arguments at all, which is a
  rule question, not a scanner question.
- The `/`-after-`}` ambiguity stays (subtask 8).
- The compound-operator naming this row added **over-names**, measured on `main @ 43ef663d`:
  `a != function () {…}` yields the unit `a@2=33` — `!` sits in the operator character class at
  `tests/panelFunctionLength.test.js:354`, so a comparison reads as an assignment — and `/=`/`-=`
  do the same. The body is measured correctly; the name is invented. Shipped `panel/js` holds none
  of these shapes (570 comparison operators, 112 compound ones, **0** with a function literal on
  their right), so nothing is mis-measured today. Opened as **QUALITY-36** with the second question
  this row's review raised: a named `class` declaration is no unit at all (measured: a 31-line
  class body → nothing measured), a rule decision the JS side has never taken.
- Found by the same review, **not** this row's scope, opened as QUALITY-35: a stored API token
  name is never re-validated — `ApiTokenManager::rotate()` copies the stored name
  (`core/security/api-token-manager.php:287`), so a hostile name stored before QUALITY-29's
  character rule survives every rotation forever; and `api/tokens/create.php:50` truncates the
  name with `Sanitizer::string($name, 128)` **before** the manager sees it, so an over-long
  name is silently shortened rather than refused (which also makes one sentence in
  `changelog.md`'s QUALITY-29 entry not true over HTTP — a 129-character name is not answered
  the message it quotes).
