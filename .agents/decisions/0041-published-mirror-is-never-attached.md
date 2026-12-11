# 0041 — The published mirror is never attached inside the served root

**Date:** 2026-12-09
**Status:** accepted
**Deciders:** the maintainer chose the placement (option (a)) when asked; the agent
recorded the measured reasons and implemented it
**Related:** QUALITY-21 (`.agents/tasks/quality/QUALITY-21-published-mirror-served-copy.md`),
Decision [0029](0029-public-source-history-is-a-filtered-branch.md),
Decision [0025](0025-a-release-contains-what-git-tracks.md),
`.agents/memory/generated-mirror-is-a-served-second-copy.md` (corrected by this record),
`bin/publish-github.sh`, `bin/detach-published-mirror.sh`,
`tests/core/PublishedMirrorDetachmentTest.php`, `tests/core/PublishedRulesGuardTest.php`

## Context

`bin/publish-github.sh` builds the filtered public history as the branch `published`
(Decision 0029) and used to end by attaching that branch as `./github` — a generated
worktree **inside the served root**, described in its own comment as "a folder you can
look at". The build guarded the attach: both shipped configs must carry a refusal for
`/github/`, and since PR #72 the copy's own rule files must be as strong as the app's
(`bin/check-published-rules.sh`).

Measured 2026-12-08 with **both guards satisfied** and every CI job green:

| Request at `$DEV_URL` | Answer |
| --- | --- |
| `GET /github/` | 200, 8 156 B — a second, stale CMS instance |
| `GET /github/panel/` | 200, 11 702 B — a second admin panel |
| `GET /github/.git` | 200, 66 B — `gitdir: …/.git/worktrees/github` (absolute installation path) |
| `GET /github/.github/workflows/ci.yml` | 200, 6 518 B — runner labels, internal service names |
| `GET /content/` at the same root | 403 — the parent rules do work **at the root** |

The mirror's `.htaccess` was 12 rule lines dated **2026-12-01** while `main`'s carried
14 lines dated **2026-12-08**: the project hardened its dot-path policy and the exposed
copy kept serving what the hardened policy refuses, because the copy governs itself —
a nested checkout's own tracked `.htaccess` answers for its own subtree, and that file
is a *published revision*, reachable only through the publish pipeline.

So QUALITY-21 asked where the copy may live: **(a)** never left attached,
**(b)** placed outside the docroot, **(c)** kept in place with the current rule files
written into it.

## Decision

**(a) — the build never leaves the published branch attached inside the docroot.**
`bin/publish-github.sh` ends with `bin/detach-published-mirror.sh <repo> [dir] [branch]`:
the generated worktree is removed (local edits in generated output are discarded and
*reported*, as they were before), `git worktree prune` clears the registration, and the
report prints the one command that brings the folder back for reading:

```
git -C <repo> worktree add github published      # the next build removes it again
```

Reasons, each measured:

1. **The parent refusal cannot protect a nested checkout — proven with the refusal in
   place.** The table above is the experiment: the guards passed, the copy answered
   anyway. Any remedy that keeps the surface has to win that argument on every future
   rule change, in a file the publish filter owns, at a depth the root policy cannot
   reach.
2. **The rules of the copy are not the rules of the app.** The copy is generated from
   `published`, so its policy version lags by a publish cycle — that is the mechanism of
   the 2026-12-08 exposure, not an oversight in it. Decision 0025 ("a release contains
   what git tracks") makes that lag structural.
3. **Nothing depends on the folder.** The published *branch* is the artifact: the push
   commands, the release tag, `--gate`, `--list` and the boot proof all address refs and
   a temporary export (`git archive` into a stage tree), never `./github`. Measured:
   removing the folder changes no consumer; `bin/check-worktree-routes.sh` already skips
   an absent mirror and still probes it when an operator attaches one.
4. **A folder to inspect does not have to be a URL surface.** Re-attaching on demand
   keeps the workflow the comment wanted, at the cost of one command, with the exposure
   window chosen by a human instead of left standing after every build.

## Rejected alternatives — with the cost, not a preference

- **(c) keep it, overwrite the copy's rule files after `worktree add`.** Highest cost,
  lowest guarantee: it keeps a *served second copy of the product* — second `/panel/`,
  second login surface, second update path — and its correctness now depends on the
  build rewriting every policy file the next rule lands in. The measurement above is
  exactly what one missed rewrite looked like.
- **(b) place the mirror outside the docroot** (`<worktreeRoot>/published-mirror`).
  Removes the class too, but moves it into the task-worktree layout, which has its own
  rules (each worktree is a full checkout with its own tracked `.htaccess`, and its
  `.git` is a pointer file — C23, and the reason `check-worktree-routes.sh` exists at
  all). It also needs docs and the release note re-pointed for an inspection surface
  nobody automated anything for. Chosen only if the folder turns out to be needed
  constantly, which nothing in the pipeline does.
- **Keep the current state without a record** (detached by the 2026-12-08 interim act,
  no decision). Rejected: the build would re-attach on the next run, and the memory file
  still recommended the remedy that failed. A fix that the next ordinary command
  undoes is not a fix.

## Consequences

- `bin/detach-published-mirror.sh` is new (idempotent: no mirror attached is exit 0) and
  is what the build calls; the detach step is pinned by
  `tests/core/PublishedMirrorDetachmentTest.php` (8 tests: detach of a dirty generated
  mirror, no-mirror-is-not-an-error, the report names the inspection command, the build
  contains no mirror attach at all, both guards survive the change, the route probe and
  `HtaccessSyntaxTest` keep their `github/` entries).
- `PublishedRulesGuardTest`'s ordering test moved from "before the attach" to "before the
  build ends" — same invariant (a stale copy is refused, not post-mortem'd), stricter
  target since there is no attach to order.
- **Guards stay**: parent refusals (`.htaccess`, `nginx.conf`) and
  `bin/check-published-rules.sh` still run on every build, because a human may attach the
  folder by hand and the next build must refuse a weaker copy. `HtaccessSyntaxTest` keeps
  pinning the `github/` literals for exactly that reason (QUALITY-21 subtask 5: the
  entries live as long as the path can exist).
- The memory `.agents/memory/generated-mirror-is-a-served-second-copy.md` is corrected
  (memories are corrected, decision records are not): its proposed parent-refusal remedy
  is struck through and qualified, and the general rule is recorded — **a surface whose
  rules you cannot guarantee is a surface you do not leave in place**; for anything
  generated into a docroot, prefer not creating it, then the generator's own guard, then
  the parent refusal.
- `bin/publish-github.sh`'s final report no longer advertises `./github` as an output; it
  prints the branch plus the inspect command.
