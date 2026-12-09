# QUALITY-22: CI dies cloning `actions/checkout`, not running the tests

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08, Gitea Actions on the single runner, job logs pulled through the API (the count rose while this row was being written — 6 at authoring, 8 by the time the row's own Jest job failed the same way)
> **Source:** the merges of PRs #66 #67 #68 #69 and the four before them

On 2026-12-08 the repository's CI was not a measure of the code for a large part of the
day. **Eight** job failures were pulled from the API and read to the end; every one of them
ends the same way, before a test command exists:

```
cloning https://github.com/actions/checkout to /root/.cache/act/23c1776852fd…
Get "https://github.com/actions/checkout/info/refs?service=git-upload-pack":
    net/http: TLS handshake timeout
🏁  Job failed
```

Jobs traced to that line: **24938, 24973, 24985, 25015, 25029, 25031, 25057, 25069** — two
of them on `main` itself (run 5262) and one on a PR whose only PHP job, Jest and E2E passed
around it (run 5265). Ten reruns were needed to get five PRs and three `main` runs green; each rerun is
~15 min of a single runner, during which the next PR queues behind it. Same-day pattern:
run 5251 for PR #66 — `PHPUnit ✅ Jest ❌ E2E ✅ Coverage ✅`, and the Jest job's log never
reaches a test command. A reviewer reading that status sees a red job on a branch that
changes only PHP class resolution.

This is not the tests, and it is not the code. It is the runner's egress: `actions/checkout`
is fetched from github.com on every job, and the network to it is unreliable from this host.
The repository already carries the precedent for the *conclusion* — `.agents/memory/` records
that these TLS timeouts are runner egress, not test findings — but the conclusion is applied
by hand, rerun by rerun, by whoever happens to be watching.

## Subtasks

- [ ] 1. **Stop depending on github.com for the checkout step.** The action is pinned by SHA
      (`actions/checkout@11bd7190…`), so a copy is trustworthy: host it locally — mirror it
      into the forge (`<forge>/actions/checkout`) and reference it, or vendor the action into
      the workflow's local-actions path if this Gitea version supports `uses: ./actions/checkout`,
      or pre-bake `$HOME/.cache/act/<hash>` into the runner image so the clone never happens.
      Measure after: zero clone attempts in a job log.
- [ ] 1b. **The E2E job has a second, bigger egress dependency.** Measured 2026-12-08 (run 5290,
      job 25194/25198): every E2E run downloads Chrome for Testing and FFmpeg from
      `cdn.playwright.dev` (`npx playwright install --with-deps chromium`) and dies when the CDN
      stalls — `Error: Request to https://cdn.playwright.dev/builds/cft/…/chrome-linux64.zip
      timed out after 30000ms`. A ~150 MB download per run is the single largest network
      dependency in the pipeline, and it is the reason an E2E job can fail before a browser
      exists. Fix shape: a runner image or a cached `PLAYWRIGHT_BROWSERS_PATH` volume carrying
      the browser, so the install is a no-op; the workflow's `install` step stays as the
      first-run path.
- [ ] 2. **Name the failure class where it is seen.** A job that failed before its first step
      should not look like a test failure: the workflow can wrap the checkout with a retry
      (2 attempts, 15 s apart) — cheap, and it makes a transient egress blip invisible — and
      the PR report should say "checkout failed, runner egress" rather than "Jest failed".
- [ ] 3. **Decide how much egress the project wants at all.** Every external action is a
      dependency on somebody else's network during a merge. Pinning the SHA is already done;
      hosting the action removes the runtime dependency. Record the choice as a decision if it
      changes how CI is operated (a numbered record, per `.agents/decisions/README.md`).
- [ ] 4. **Verify the queue claim**: on a single runner, one dead job blocks the queue for
      every later PR. If a second runner is not wanted, say so in the row and accept the
      queue as the cost; if it is, this row is the trigger.

## Definition of Done

- [ ] A job log for a passing run contains no github.com clone (measured, one log shown in the PR).
- [ ] Reruns for egress reasons drop to zero over the following week, or the row records the
      measured remaining rate and the reason it is accepted.
- [ ] A reviewer can tell egress failure from test failure without opening a log.

## Notes

- Cost framing: ~15 min of a single runner per rerun, 10 reruns in one day ≈ 2.5 h of CI
  capacity spent on a network condition, plus the review cost of a red status that means
  nothing. It also quietly teaches people to rerun instead of read — the same habit the
  vacuity findings (QUALITY-16, QUALITY-21) are about.
- Related and separate: QUALITY-06 (the two CI files drift apart). Fixing egress does not fix
  the drift, and vice versa; both are about CI saying something true.
