# QUALITY-22: CI dies cloning `actions/checkout`, not running the tests

> **Priority:** 🟡 P2 | **Status:** ✅ Merged 2026-12-10 — no workflow fetches its tree from
> github.com any more: the five gate jobs fetch the event commit from the forge (the phpstan
> job joined at the 2026-12-10 merge), and the release job landed the same shape with full
> history + tags on 2026-12-10 (subtask 3b). Subtask 2 (name the failure class where it is
> seen) closed as moot 2026-12-10 — the github.com class it named cannot occur any more.
> The DoD's rerun rate is measured and recorded under its second clause 2026-12-10: zero
> egress-caused reruns or failures in the 35 runs since the gate fix merged to main.
> **Created:** 2026-12-08 | **Evidence base:** the failures measured 2026-12-08 (job logs pulled
> through the API — 6 at authoring, 8 by the time the row's own Jest job failed the same way);
> the fix and the runner's actual queue cause measured 2026-12-09 against the live forge, the
> live runner daemon and the built image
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

**Handoff (2026-12-09):** [`.agents/notes/handoff-2026-12-09-quality-22-ci-runner.md`](../../notes/handoff-2026-12-09-quality-22-ci-runner.md)
— state, ownership, checks with results, the safe resume point, and the two things not to
re-derive (the act cache; a cancelled run read by its jobs and not its run status).

## Subtasks

- [x] 1. **Stop depending on github.com for the checkout step.** Done differently from the
      three shapes this row first guessed, and the difference matters: **no** action is
      mirrored, vendored or pre-baked, because none of that would have helped. Measured on the
      live runner 2026-12-09: act_runner v0.6.1 clones every `uses:` action from github.com
      **for every job**, and a persisted `/root/.cache/act` volume does not stop it — the log
      says `Unable to pull refs/heads/<sha>: worktree contains unstaged changes`, then
      `Cloned …`. So the four gate jobs of `.gitea/workflows/ci.yml` now fetch the event commit
      from the forge itself, with the token the runner already hands the job:

      ```sh
      git init -q .
      git remote add origin "$scheme://oauth2:${GITHUB_TOKEN}@${host}/${repo}.git"
      git fetch -q --depth=1 origin "${{ github.sha }}"
      git checkout -q --force FETCH_HEAD
      ```

      The exact form was run against the live forge before it was committed: 955 files, the tip
      of `main`, one shallow fetch, no github.com. `CIWorkflowParityTest` pins the new contract
      instead of the old equality: the mirror keeps its four SHA-pinned checkouts, the canonical
      carries **zero** `actions/checkout`, four `git fetch … github.sha` and four
      `GITHUB_TOKEN: ${{ github.token }}`, and its only remaining third-party `uses:` is the one
      named in the assertion — an unlisted new one fails the test.

      **Proven on the forge, not just locally** (run 5364, this row's own PR, 2026-12-09): the
      job log reads `checkout at ec60992a… from http://git.example.com` — `github.server_url` and
      `github.repository` are populated by act_runner as assumed — and no
      `cloning https://github.com/actions/checkout` line appears anywhere in that run.
- [x] 1b. **The E2E job had a second, bigger egress dependency — now baked.** Measured
      2026-12-08 (run 5290, jobs 25194/25198): every E2E run fetched Chrome for Testing and
      FFmpeg from `cdn.playwright.dev` (`npx playwright install --with-deps chromium`) and died
      when the CDN stalled — `Error: Request to
      https://cdn.playwright.dev/builds/cft/…/chrome-linux64.zip timed out after 30000ms`.
      ~150 MB plus an apt transaction, per run: the largest network dependency in the pipeline.
      It now ships in `gestalt/php-ci:8.4` at `$PLAYWRIGHT_BROWSERS_PATH`, the revision derived
      from `package-lock.json` (never a version written into the Dockerfile, so a Playwright bump
      cannot silently mismatch it). Measured in the built image: locked Playwright 1.63.0 →
      `/opt/ms-playwright/chromium-1243` present → the workflow's presence check takes the
      no-network path, and the **suite runs 135 passed / 2 skipped in 57.9 s** inside the image.
      Cost recorded: the image goes 1.15 GB → 2.61 GB; the previous tag is kept as `8.4-prepw`,
      so undoing is one `docker tag`.

      Confirmed on a real job afterwards: the E2E step of run 5364 prints
      `chromium present at /opt/ms-playwright/chromium-1243 — baked in the image, no download`
      and the job goes green in ~2 min — where before it fetched ~150 MB from a CDN that could
      stall the job.

      **The cost, measured rather than assumed.** The old image really did carry no browser —
      `gestalt/php-ci:8.4-prepw` has no `ms-playwright` directory and
      `PLAYWRIGHT_BROWSERS_PATH` unset, so the ~150 MB fetch happened on every E2E run. But the
      E2E **job duration** across successful runs says the fetch was usually cheap:
      146 runs before → median 53 s, max 339 s; 39 runs after → median 44 s, max 127 s. So this
      change buys ~9 s of median wall time and a shorter tail, and the thing it actually removes
      is the **failure mode**: a 30 000 ms CDN stall, which no median captures. The price is
      1.46 GB of image (1.15 → 2.61 GB). Stated plainly because the row's earlier cost framing
      ("~15 min per rerun") is about the *reruns the stalls caused*, not about a per-run download
      cost — those are different numbers and reading them as one would overstate the fix.
- [x] 1c. **The queue jam had another cause, and it was not egress.** Measured 2026-12-09: the
      runner daemon's config carried no `capacity` key, and act_runner's default is **1** — one
      job at a time, so 18 queued runs x 4 jobs serialized on a 24-core host with 19 GB free,
      and every red rerun pushed the whole board back ~15 min. The runner's compose service now
      sets `GITEA_RUNNER_CAPACITY=3`; the shared entrypoint templates it into `runner.capacity`
      and defaults to 1, so no other project runner changes behavior. Measured after: two job
      containers up at once. The drain was counted too: the 24
      active runs standing at 08:20 were completed or cancelled by 08:52 at capacity 3 — the same
      queue had sat for hours at capacity 1. This one lives on the host, outside the repository — recorded here
      because this row is where the next session will look for the queue story.
- [x] 1d. **Superseded runs cannot be cancelled — so they must never be created.** Reading the
      queue on 2026-12-09: 24 active runs, **9 of them queued for commit SHAs no pull request
      points at any more**. Every amendment or force-push leaves a whole 4-job run behind, and
      hand-cleanup is impossible on this forge: `POST …/actions/runs/{id}/cancel` answers
      **404 page not found**, while the same path with `/rerun` answers 400 — the cancel route
      does not exist in this build, only rerun does. Both workflow files therefore now declare

      ```yaml
      concurrency:
        group: ${{ github.workflow }}-${{ github.ref }}
        cancel-in-progress: true
      ```

      Measured, with the nuance that matters to anyone reading a queue: the push pair
      6c10d166 → ac73dc0e cancelled the superseded run **5367** — all four jobs
      `conclusion=cancelled` — while the **run** row still reports `status=completed`, not
      `cancelled`. A cancelled run is recognized by its jobs, not by its run status.

- [x] 2. **Name the failure class where it is seen — closed as moot 2026-12-10.** The failure
      class this named (the github.com `actions/checkout` clone TLS timeout) cannot occur any
      more: subtasks 1 and 3a removed it from the four gate jobs and 3b from the release job,
      measured at **zero** `cloning https://github.com` lines in every job log of a passing run.
      There is no longer a "where it is seen" to name it at, and the structural half — the
      parity test refusing an unlisted third-party `uses:` — is what keeps the class from
      returning. A reporting-side record was considered and **not** built: it would be machinery
      for a failure class with no measured occurrence, against this repo's no-speculative-
      machinery grain. If a future egress surface (the forge fetch, say) starts failing in a
      measured way, it gets its own row.
- [x] 3a. **The last remote action in the gate is vendored.** The three options (keep / drop the
      artifact / vendor) went to the owner, and **vendoring** was chosen — recorded as decision
      [0046](../../decisions/0046-third-party-ci-actions-are-vendored-not-fetched.md).
      `.github/actions/upload-artifact/` carries upstream v3.1.3 @ `a8a3f3ad…` (`action.yml`,
      `dist/index.js`, `LICENSE`, unmodified) and the canonical workflow references it as
      `uses: ./.github/actions/upload-artifact`, so the four gate jobs resolve **no** third-party
      code over the network. What keeps it honest: the parity gate refuses any remote `uses:` on
      the canonical side; pins the **SHA-256** of `action.yml` and of the bundle (upstream bytes,
      not "some copy"); requires `VENDORED.md` to name tag, commit and license; and requires an
      **un-commented** `!.github/actions/upload-artifact/dist/` exception in `.gitignore`, because
      the repository's global `dist/` rule would otherwise drop the 388 KB bundle from the commit
      without a word. That last guard was itself vacuous first — a substring assert passed against
      a commented-out rule — and the negative case now fails as it must (the QUALITY-16 lesson,
      applied to a guard written the same week).
      **Measured (run 5393, 2026-12-09):** act_runner v0.6.1 **does** resolve a local `uses:` path.
      The coverage job went green in 1m2s, its log contains **0** `cloning https://github.com`
      lines, and the vendored bundle executed the upload for real —
      `Artifact phpunit-coverage has been successfully uploaded!` So the four gate jobs of the
      canonical workflow now resolve no third-party code over the network at all, which is the
      state this row was written to reach.
- [x] 3b. **The release workflow still used a remote action — landed 2026-12-10.**
      `.gitea/workflows/release.yml` was the last workflow carrying `actions/checkout`.
        Its own gate depends on checkout semantics the gate jobs' shallow fetch does not
        reproduce: `git describe --tags --exact-match HEAD` needs tags fetched, and
        `git merge-base --is-ancestor HEAD origin/main` needs history. The replacement
        therefore fetches **full history plus tags** from the forge (`git fetch -q --tags
        origin main`, then a detached checkout at `${{ github.sha }}`), and the gate step's
        `--depth=200` re-fetch is gone with it — a shallow re-fetch would re-truncate a full
        clone and could cut the merge-base path for a tag older than the bound, refusing a
        valid release as "not on main". Measured against the live forge before committing
        (2026-12-10): tags+main fetch 6.4 s, checkout at the event sha, `describe` and the
        ancestry check green, zero github.com traffic. New
        `tests/core/ReleaseWorkflowTest.php` (3 tests) pins the contract — release.yml is
        forge-only, so `CIWorkflowParityTest` never saw it: no remote `uses:` (decision
        0046 applied to the file it did not cover), the forge-fetch shape, and the ancestry
        gate's survival with no `--depth` anywhere. Red-first measured: all three fail
        against the pre-change file. Release runs are manual and rare, so this was a small
        residual — it is now closed, and the release job resolves no third-party code over
        the network at all.
      Record further posture changes as numbered decisions — 0046 is the one for vendoring.
- [x] 4. **The queue claim is verified** — see 1c: capacity 1 was the queue, and this runner now
      runs 3. A second runner is therefore not needed, and the row stops asking for one.

## Definition of Done

- [x] A job log for a passing run contains **no github.com clone at all**, for the four gate
      jobs. Counted per job from run 5393 (this PR's head, all four jobs `success`, logs pulled
      through the API): `cloning https://github.com` appears **0 times in every one** of
      PHPUnit / Coverage / Jest / E2E (an earlier head, run 5369, still had the coverage job clone
      `actions/upload-artifact` ×1 — that was the gap closed by 3a), the forge-checkout echo
      appears 4 times in each job, E2E prints `chromium present at
      /opt/ms-playwright/chromium-1243 — baked in the image, no download`, and the coverage job
      ends with `Artifact phpunit-coverage has been successfully uploaded!` from the vendored
      action.
- [x] The same for the release job (subtask 3b) — landed 2026-12-10: the job fetches its
      tree from the forge (`git fetch -q --tags origin main` + detached checkout at
      `${{ github.sha }}`, full history because the gate needs tags and graph), zero
      remote `uses:`; `ReleaseWorkflowTest` pins it, red-first measured against the
      pre-change file.
- [x] Reruns for egress reasons drop to zero over the following week, or the row records the
      measured remaining rate and the reason it is accepted. — **Recorded 2026-12-10 under the
      second clause, measured from the forge API:** in the **35 runs** started after the gate
      fix merged to main (`2fbbeeab`, 2026-12-10T14:04:46Z — only those carry the fixed
      workflow on main; the 27 egress-signature **failed jobs** in the wider run-id≥5393
      window all predate the merge, on branches that legitimately still carried the pre-fix
      workflow file), the egress signature (`cloning https://github.com` / `TLS handshake
      timeout`) appears in **zero** failed-job logs. The window's single failure (#5566, main
      push) is
      the recorded `01-auth.spec.js:154` E2E flake — the same spec that failed PR #152's head
      and passed on rerun; 138 passed, 1 failed — a test failure, not egress. The two
      `run_attempt > 1` records (#5578, #5592) are whole-run reruns of attempt-1s that
      **succeeded** — not failure reruns at all. The 10 cancelled runs are the
      superseded-push pattern of a busy main. Accepted because the structural guard (the
      parity test refusing an unlisted third-party `uses:`) is what keeps the class out, and
      it is measured at zero; the window is shorter than the clause's "following week", but
      the rate is zero and the remaining failure class (flakes) has its own precedent —
      waiting a week would measure the same zero. First data point: run 5364 needed **no**
      egress rerun — its single failure was `RepoHygieneTest` refusing a
      `scheme://user:password@host` shape written in prose in this row's own memory file, i.e.
      the guard doing its job on the change that removed the egress dependency.
- [x] A reviewer can tell egress failure from test failure without opening a log — closed as
      moot 2026-12-10 with subtask 2. The structural half (the parity test refusing an unlisted
      third-party `uses:`) is the defense and is in place; the reporting half named a failure
      class that subtasks 1/3a/3b removed, so there is nothing left to report.

## Notes

- Cost framing: ~15 min of a single runner per rerun, 10 reruns in one day ≈ 2.5 h of CI
  capacity spent on a network condition, plus the review cost of a red status that means
  nothing. It also quietly teaches people to rerun instead of read — the same habit the
  vacuity findings (QUALITY-16, QUALITY-21) are about.
- Related and separate: QUALITY-06 (the two CI files drift apart). Fixing egress does not fix
  the drift, and vice versa; both are about CI saying something true. This change touched both files, and
  `CIWorkflowParityTest` is what kept them honest while it did: nine `HOST_DELTA` entries name
  every checkout/browser difference per payload kind, and the gate failed with a *stale*-delta
  message when one existing entry was dropped by accident mid-edit — the allow-list bites both
  ways, which is the whole point of it.
- Parser hazard found on the way, worth knowing before it bites someone: the parity test strips
  comments line-wise, so a `#` inside a workflow `run:` body (a shell `${x#y}`) is cut out of the
  compared string and that step quietly stops being compared faithfully. The checkout body is
  written without `#` for that reason and says so in place.

## Merge note (2026-12-10, PR #95 → `main`)

`main` added a fifth job — `phpstan`, ARCH-12 — after this branch was cut, and it still
carried `uses: actions/checkout@11bd7190…`. The merge gave it the same forge-fetch step as
the other four, so the counts in this row's body ("four gate jobs") are what the tree
measured when they were written. The tree measures now:

```text
uses: actions/checkout@          →  0        git fetch … ${{ github.sha }}  →  5
GITHUB_TOKEN: ${{ github.token }} →  5
```

`CIWorkflowParityTest` came with it: the mirror pins the action on all five jobs, the
canonical fetches on all five, and two HOST_DELTA entries name the phpstan `Checkout`
difference the same way the other four jobs' are named. The decision this row records is
**0046** (renumbered from 0043 at the merge: `main` took 0043 for the static-analysis
decision while this branch was open — two files carrying one number is the collision the
renumber removes. Nothing in the suite pinned decision numbering, which is how the collision
was reachable at all; that gate is a follow-up, recorded rather than built inside someone
else's merge.)
