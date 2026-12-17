# 0046 — Third-party CI actions are vendored, not fetched at job time

**Date:** 2026-12-09
**Status:** accepted
**Deciders:** user (chose vendoring when the three options were put to them) + agent (measurement and record)
**Related:** QUALITY-22 (the CI-runner egress row on the quality board, ops zone),
`.gitea/workflows/ci.yml`, `.github/actions/upload-artifact/VENDORED.md`,
`tests/core/CIWorkflowParityTest.php`,
QUALITY-06 (the two CI files may differ, but only where they deliberately must)

## Context

This forge runs Gitea Actions on `act_runner` v0.6.1. Measured 2026-12-08: **eight job failures
read to the end stop at the same line** —

```
☁  git clone 'https://github.com/actions/checkout'
[DEBUG] cloning https://github.com/actions/checkout to /root/.cache/act/23c177…
Get "https://github.com/actions/checkout/info/refs?service=git-upload-pack": net/http: TLS handshake timeout
```

— before any project command exists. The dependency is not in this repository's code: act_runner
resolves a remote `uses:` by cloning that action **at the start of every job**. A persisted
`/root/.cache/act` volume does not prevent it (measured with the directory mounted and populated,
58 MB, both pinned actions: the log reads `Unable to pull refs/heads/<sha>: worktree contains
unstaged changes` → `Cloned …`). So the failure rate of the four gate statuses was the failure rate
of a handshake to a host the project does not control, on a network that reaches the forge fine.

After the checkout moved to a forge-side fetch (QUALITY-22), one remote `uses:` remained in the
gate: `actions/upload-artifact@a8a3f3ad…` in the coverage job. It works — act_runner supports the
v3 upload API — and it is still a github.com clone per coverage job. Nothing in the repository
consumes the artifact: no codecov/coveralls integration, no badge, no documentation reference; the
only reader is a human opening a failing run to look at `coverage/html/`.

## Decision

**A third-party GitHub Action that a job on this forge needs is copied into the repository and
referenced by path. It is not fetched from github.com at job time.**

Concretely: `.github/actions/upload-artifact/` carries upstream
`actions/upload-artifact` **v3.1.3 @ `a8a3f3ad30e3422c9c7b888a15615d19a852ae32`** — `action.yml`,
`dist/index.js`, `LICENSE` — unmodified, with `VENDORED.md` naming the tag, the commit, the license
and the update procedure. `.gitea/workflows/ci.yml` references it as
`uses: ./.github/actions/upload-artifact`. The GitHub mirror workflow (`.github/workflows/ci.yml`)
keeps the official SHA-pinned actions: GitHub-hosted runners fetch them cheaply and updating them
there is Dependabot's business, not ours.

The gate enforces the posture instead of trusting review: `CIWorkflowParityTest` asserts the
canonical workflow carries **zero** remote `uses:` references (the only allowed one is the vendored
local path, named), that the vendored files still hash to the upstream bytes
(`sha256` of `action.yml` and of `dist/index.js`), that `VENDORED.md` still names the pinned tag
and commit, that the MIT license file travels with the copy, and that `.gitignore` carries an
**un-commented** exception for `!.github/actions/upload-artifact/dist/` — the repository's global
`dist/` rule would otherwise drop the bundle from the commit silently.

## Consequences

- **Architecture / dependencies.** One 388 KB third-party bundle is now tracked source. It is a
  dependency with a version and a license, and it is *readable* — which is the point. It is not a
  build artifact of this project, so it is exempt from `dist/` ignoring, and `VENDORED.md` says why.
- **Security.** No job-time code is downloaded from a host the project does not control, so a
  replaced upstream tag or a compromised action registry can no longer enter a build on this forge.
  What replaces that risk: **updates are manual and deliberate** (read the changelog, copy three
  files, bump the pinned hashes). The hash pins mean an unexplained change to the vendored bytes
  fails CI rather than shipping.
- **Stability.** The dominant CI failure mode of 2026-12-08 (a TLS handshake to github.com) is
  gone from all four gate jobs. Cost of the vendored copy: if it ever needs a fix, the fix is in
  this repository's diff, reviewable, not in an upstream issue we wait on.
- **Usability / DX.** The coverage artifact stays downloadable from the run page. A new workflow
  author gets a red gate with a message that names the remedy — "vendor it or replace it" — rather
  than a green run that quietly adds an egress dependency.
- **Operating cost.** One file in the tree, updated rarely. Nothing to serve, cache, or monitor.
- **Portability.** Anyone self-hosting Gitea gets a CI that needs no github.com at all for the
  gate. A contributor running the mirror workflow on GitHub still gets upstream actions.

## Alternatives (briefly)

1. **Keep the remote action.** Zero new files, and it works today. Rejected: it leaves one gate
   status permanently exposed to a handshake this project cannot fix, and 2026-12-08 measured what
   that costs (eight red jobs, ~10 reruns, ~2.5 h of runner time, and review attention spent on a
   network condition).
2. **Drop the artifact step and print the coverage total in the log.** Removes the dependency with
   no vendored code. Rejected by the deciders: it removes a feature people use when digging into a
   failing run, to avoid 388 KB of readable source.
3. **Mirror or vendor the action in the forge as an action repository, or pre-bake
   `$HOME/.cache/act/<hash>` into the runner image.** Rejected on measurement, not preference:
   act_runner clones the action per job regardless of the cache, so a warmed cache narrows the
   window without closing it, and a forge-side action mirror is a second moving part for one action.

## Reversal

Two commands: restore `uses: actions/upload-artifact@a8a3f3ad…` in `.gitea/workflows/ci.yml`,
delete `.github/actions/`, and drop the `.gitignore` exception — then update the parity test's
allowed-`uses:` list and its hashes. One-way or two-way: **two-way**, and the parity test is what
makes the reversal deliberate instead of accidental.
