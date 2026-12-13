# changelog.md — how this project writes its changelog

One rule set, one file, one gate (`tests/core/ChangelogShapeTest.php`).
The changelog is public and becomes the release notes — the first thing a
reader meets. It is not the technical record: git history, the PR bodies and
the decision records are.

## The format

```markdown
- **Short title** — what changed and why, in one or two sentences (QUALITY-xx / issue #n).
```

1. **One bullet per user-visible change, ≤ 320 characters.** If it needs
   more, the detail belongs in the PR body, a decision record or an ops row —
   link the reference, do not inline the evidence.
2. **Four sections only:** `Added`, `Changed`, `Fixed`, `Security`
   (Keep a Changelog). Empty sections are omitted.
3. **The bullet names the user effect first**, the mechanism second, the
   reference last.
4. **`[Unreleased]` until the publish act**; the section is then renamed
   `[0.1.0] — <date>` (the release act owns the rename).
5. **Released sections are immutable.** Corrections go into the next section.
6. **A change without a user-visible effect gets no bullet** — internal
   refactors live in git and the ops row.

## What does not belong

- Measured counts, test suites, mutation proofs, file lists — they belong in
  the PR body, where the reader of a change actually is.
- Internal topology, hosts, credentials, customer data — never (the
  knowledge-layer rule; scrubbing afterwards is history rewriting).
- A narrative of how a decision was reached — the decision record is its home;
  the bullet carries the decision's number.

## Why a rule and a gate

The repository's own lesson (QUALITY-07, QUALITY-15, ARCH-13): a rule without
a door drifts. The changelog is the most-edited public file with the weakest
gate. The 320-character cap is deterministic, cheap, and enforced exactly
where drift happens — the bullet a PR adds. It does not cap the number of
bullets; a release with many changes is legitimately long.

## History

Written 2026-12-13 (QUALITY-56, point 5 of the 2026-12-12 assessment): the
rules index named this file, but it existed in no tree while `changelog.md`
carried a 254 KB wall of engineering narrative — 143 bullets averaging 1 686
characters. The rewrite window is now, while 0.1.0 is unpublished; the shape
test lands with the rewrite so the wall cannot grow back.
