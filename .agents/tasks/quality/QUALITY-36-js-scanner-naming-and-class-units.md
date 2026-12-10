# QUALITY-36: The JS length scanner names things it did not name — and never measures a class

> **Priority:** 🟡 P2 | **Status:** ✅ Merged 2026-12-10 — PR #138, merge commit `5c4ce2c3`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `43ef663d` with the
> shipped scanner (`tests/panelFunctionLength.test.js`, extracted and run standalone — the same
> harness that reproduces the committed fixtures and the tree's 571 named units / 135 over the limit)
> **Source:** post-merge review of PR #136 (QUALITY-34), re-measured independently before being
> written here — two of the review's headline numbers did **not** reproduce and are recorded as
> not-reproduced below, because a review is a lead and not a finding

QUALITY-34 taught the JS length gate to name a unit assigned through a compound operator
(`panel.save ||= function …`). The operator set it recognises is a character class in front of
`=`:

```js
if ("|&+-*/%^?!".includes(text[k - 1])) {     // tests/panelFunctionLength.test.js:354
```

That set includes `!`, so **a comparison reads as an assignment**: `x != function () {…}` is not
"x receives a function", it is "x compared to a function". The same set covers the arithmetic
assignments (`/=`, `-=`, `*=`), where a function value is a type error at runtime.

## Measured

Run through the shipped scanner on `main`, each body 31 statements (over the 30-line limit):

| source | scanner says | verdict |
| --- | --- | --- |
| `a != function () { …31 lines… }` | `a@2=33` | **phantom name** — the unit is a comparison operand, not a named unit |
| `x /= function () { … }` | `x@2=33` | phantom name (same class) |
| `x -= function () { … }` | `x@2=33` | phantom name (same class) |
| `acc += function () { … }` | `acc@2=33` | named — this one is QUALITY-34's own fixture, claimed on purpose |
| `a == function () { … }`, `a === …`, `a !== …` | nothing | correct — those `=` positions are refused by the `text[k±1] === "="` guard |
| `s \|\|= function () { … }`, `s ??= () => { … }` | `s@2=33` | correct, the intended behaviour |

Direction matters and it is the benign one: the **body is measured correctly** (33, over the
limit), only the **name is a lie**. So the risk is a baseline entry nobody can navigate to, and a
name collision that renumbers a real entry's key (`file::name#N`) — both fail loudly through the
staleness check, not silently. Measured in shipped `panel/js`: **no such shape exists today** —
570 comparison operators in the tree and **0** of them have a function literal on their right;
112 compound-assignment operators and **0** of those either. This is a gate-shape defect, not a
live mis-measurement.

The second finding is bigger and is a **rule question, not a scanner bug**: a named **class
declaration** is not a unit at all. Measured: `class TokenTable { …31 lines… }` → **nothing
measured**; its members are measured individually. `@babel/parser` finds 4 class declarations in
shipped `panel/js`; the scanner names none of them (and none is in `tests/baselines/js-code-length.txt`).
The PHP side of the house rule has both a method rule (`CodeLengthRuleTest`) and a class-size view
(QUALITY-08, "the five largest non-test classes"); the JS side has only the function rule. So
either the rule counts a class body (one unit, one baseline entry, and the members stop mattering
as the ceiling), or it does not and that stays written down.

## Two review numbers that did NOT reproduce

Recorded so nobody re-chases them. The review claimed the shipped scanner now names **675** units
and that a template literal containing a `}` in its text makes a 6-line body measure **1** line.
Re-measured with two independent harnesses on `main @ 43ef663d` **and** on `348d8ddc`:

```text
shipped panel/js, scanner-named units: 571 (135 over the limit)   — both trees
`function f(x) { const t = \`a ${ [1,2].map(n => {` … `} b };\`; return t; }` → f@1=6  — both trees
1-line entries anywhere in the shipped tree: none
```

The claims came from a harness with its own naming rule, not from `measureFile`. That is not a
refutation of the *concern* (brace-in-text inside an interpolation is exactly where a heuristic
mask dies) — it is the reason this row carries its own measurements and no fixture until the
number is one the gate itself prints.

## Subtasks

- [x] 1. **The operator set is a whitelist, decided and pinned** (`nameFromTarget`). The
      assignment operators that hand a value to a target are `= += -= *= /= %= **= |= &= ^=
      <<= >>= ||= &&= ??=`; a comparison hands nothing to anyone, so `!=` (and `<=`/`>=`,
      which were refused only by accident of the same guard) names no unit. Fixtures for all
      21 spellings — **red first with main's rule: 3 of the 18 tests fail** (`a@2=3` phantom,
      `<<=`/`>>=` unnamed), green after. `!=` was the only *false name*; `/=`/`-=` are real
      assignments and stay named, which is what QUALITY-34's own fixture asks for.
- [x] 2. **Collision behaviour pinned.** Two units of one name in a file get `dup` and `dup#2`
      (fixture); a phantom entry therefore surfaces as a *stale* baseline entry rather than as a
      vanishing one — the direction that fails loudly.
- [x] 3. **The class question answered: a named `class` declaration is not a unit.** The rule is
      about functions (AGENTS.md), a class body is not one, its members are units in their own
      right and are measured individually, and the file has its own ceiling
      (`FileCohesionRuleTest`). Measured: a 31-line class body → **nothing measured**; 4 class
      declarations in shipped `panel/js` per `@babel/parser`, none named by the scanner, none in
      the baseline. Recorded in the gate header, in the baseline header, and pinned by a fixture —
      the decision is now written where a reader of either file meets it.
- [x] 4. **The cross-check re-run and the figure re-measured.** Not quoted from the old header:
      an independent `@babel/parser` walk of all 24 shipped files finds **all 571 scanner units at
      the same line with the same span — 0 disagreements**, on the tree this branch was cut from.
      The gate header now says the figure was re-measured on `348d8ddc`, `43ef663d` and
      `7201105e` and re-verified by parse, and the memory's requirement (record the figure with the
      sha) is what the header does.
- [x] 5. **Hardening measured, not asserted** (QUALITY-34's rule for a gate change): old rule
      against new rule side by side over all 24 shipped `panel/js` files — **571 named units and
      135 over the limit on both sides, drift 0, no throw**. The baseline does not move.

## Definition of Done

- [x] Red first for each phantom name, green after, one fixture per operator: the fixtures fail on
      `main`'s rule (3 of 18) and pass on this branch's; zero drift over shipped `panel/js` proved
      old-rule-against-new-rule over all 24 files (571/135 both sides, 0 drift, no throw).
- [x] The class answer recorded in the gate header and in the baseline header (classes are **not**
      units; members are; the file has its own ceiling), pinned by a fixture — so no baseline
      regeneration was needed, and the baseline's own numbers do not move.
- [x] Jest green on the branch (18 tests in this file, 48 suites overall), `TaskBoardCountsTest`
      green, and the row's status flipped in table **and** file in the follow-up docs pass — the
      board's convention: a row keeps its Open cell in its own PR, because at push time the merge
      has not happened yet.

## Limits of this row

- The whitelist has a direction and the row keeps it: an operator nobody has added to
  `ASSIGNMENT` in `nameFromTarget()` **names no unit**, so a future JS assignment form would be
  invisible until someone adds it. That is the safe direction for a gate that reports debt (it
  under-reports rather than inventing a name), and it is now written in the code where the set is
  decided.
- Nothing here is a live mis-measurement: shipped `panel/js` contains none of the phantom shapes
  (measured), so no debt is hidden today. The row exists because the gate is the product here, and
  a name that points at nothing is how a baseline becomes archaeology.
- The interpolation-brace concern (a `}` inside template text) is **not** confirmed as a defect —
  measured as correct on both trees. If a future fixture shows otherwise, that fixture is the proof.
