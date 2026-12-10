# QUALITY-36: The JS length scanner names things it did not name — and never measures a class

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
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

- [ ] 1. **Decide the operator set**, then pin it: the assignment-to-a-unit set is `=`, `||=`,
      `&&=`, `??=` (and, if the existing fixture is kept, `+=`). `!=` must never name — the guard
      for it cannot be "the character before `=`", it has to be the operator token: `!=`, `==`,
      `===`, `!==`, `<=`, `>=` are comparisons. Write the fixtures for all eight shapes above, red
      first for `!=`/`/=`/`-=`, green for `||=`/`??=`/`+=`.
- [ ] 2. **Collision behaviour stated.** Two units named alike in one file currently get `#N`
      suffixes; a phantom entry shifting a real entry's key must fail as *stale*, not as "gone".
      Pin one fixture with a duplicate name and one with a phantom plus a real unit of the same name.
- [ ] 3. **Answer the class question** and record it: if a `class` declaration is a unit, measure
      it, baseline the 4 shipped classes by their measured spans, and say what happens to their
      members (measured twice? excluded?); if it is not, write that sentence in the gate's header
      and in `tests/baselines/js-code-length.txt`'s header, the way the callback exclusion is written.
      Either answer is fine; the unanswered state is not.
- [ ] 4. **Re-run the babel cross-check** (`cross-check-a-hand-written-code-scanner-against-a-real-parser`)
      and paste both sides' counts into the gate header, with the tree's sha. Its numbers were true
      when written (571/571) and the memory says how; after any naming change they must be re-measured
      rather than quoted.

## Definition of Done (for whoever takes it)

- [ ] Red first for each phantom name, green after, one fixture per operator; zero drift over
      shipped `panel/js` proved old-scanner-against-new-scanner, the way QUALITY-34 did it.
- [ ] The class answer recorded in the gate header and the baseline header, and — if classes are
      measured — the baseline regenerated and the count in the header recomputed.
- [ ] Jest green on the branch, `TaskBoardCountsTest` green, this row flipped in table **and** file.

## Limits of this row

- Nothing here is a live mis-measurement: shipped `panel/js` contains none of the phantom shapes
  (measured), so no debt is hidden today. The row exists because the gate is the product here, and
  a name that points at nothing is how a baseline becomes archaeology.
- The interpolation-brace concern (a `}` inside template text) is **not** confirmed as a defect —
  measured as correct on both trees. If a future fixture shows otherwise, that fixture is the proof.
