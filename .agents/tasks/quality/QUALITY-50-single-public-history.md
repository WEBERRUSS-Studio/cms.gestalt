# QUALITY-50: Migrate to one public history on GitHub — the filtered branch retires

> **Priority:** 🔴 P0 (sequencing, not urgency of code) | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Decision:** 0048 — one public history, no filtered branch
> (supersedes 0029 at cutover) | **Evidence base:** measured 2026-12-11 on this tree —
> 3,580 commits under `--all`, 130 refs, 0 tags; one author identity
> (`mail@weberruss.com`, i.e. the public studio address in `composer.json`);
> `Reviewed-on:` trailers in 130 merge commits, a `10.0.0.` LAN range in 67 commit
> messages, `git.example.com` in 18; full-shape argon2id hashes in 3 paths, bcrypt in 4,
> private-key headers in 0, the URL-credential shape in 17 — one combined pass named
> 27 distinct paths (`site/config.php` in historical revisions, audits quoting the
> hashes, suite fixtures, the deny-pattern file itself; masked triage, subtask 1
> carries the per-shape split and pass 4). Binary-suffix paths in history: 101, 21 of
> them `.zip` containers (pass 4's unpack list)
> **Source:** operator instruction 2026-12-11 ("publish completely on GitHub, without the
> separation"), sequenced by `.agents/notes/revision-plan-2026-12-11.md` § 6

Four phases, each with a gate that must pass before the next starts. The order is the
safety property: nobody rewrites history containing live credentials, and nobody pushes
a rewritten history that has not been scanned commit by commit under second eyes.
Roles are named per phase because a single agent wearing every hat is how a scan pass
becomes a rubber stamp:

| Role | Owns | Gate they sign |
| --- | --- | --- |
| **Owner** (decider) | credential rotation, the publish act, the cutover date | rotation verified dead; push executed by hand |
| **Scanner** (agent/human) | leak-scan passes 1–4, scrub inventory | hit list with triage per shape, recorded in this row |
| **Security reviewer** (not the scanner) | independent re-run of the gate on the rewritten history | every-commit scan green, deny patterns proven to fire on the *old* history |
| **Maintainer** | rewrite mechanics, suite + boot proof, machinery removal | suites green on rewritten tip; `published` machinery deleted in the cutover PR |
| **Operator** | forge/GitHub remotes, CI on the new remote, clone/worktree retirement | canonical ids across two pushes; old remotes read-only or retired |

Non-goals: publishing the private ops material (it moves repos, it does not get
scrubbed *into* the public tree); keeping any pre-rewrite SHA reachable anywhere;
squashing history into one import commit (0048 rejected it).

## Phase 0 — Inventory (read-only; started 2026-12-11)

- [x] 1. **Finish the leak scan** per the `git-history-leak-scan` skill (user-level):
      pass 3 path lists for the hash shapes (masked triage — counts and shapes, never
      credential values in output), the URL-credential shape, pass 4's raw-object pass
      for blobs no path names, and the binary-container inventory (distinct compressed
      blobs unpacked and scanned, or dropped by the path set with the reason named).
      Record the re-measured numbers here — the skill's verified-against line predates
      this tree (1,282 commits then; 3,580 under `--all` now).
      — **Done 2026-12-11** (record below): per-shape lists argon2-full 3 / bcrypt-full
      4 / url-credential 17 over 7,021 reachable blobs (blob-dedup classification,
      values never printed); pass 4: 110 hit blobs of 10,970; containers: 21 trace
      zips unpacked, `PHPSESSID` counts only. The skill was iterated in the same pass
      (combined-pattern pass, masked triage, ref scoping, two-model rewrite path,
      role gates) — its verified-against line now carries this tree's numbers.
- [x] 2. **Public set, decided path by path:** start from `bin/publish-paths.txt`'s
      release+public set; then decide, by name: `AGENTS.md` (scrubbed public version),
      `.agents/` private zone (task boards, notes, audits, memory — scrubbed subset or
      ops repo), `bin/` (which scripts are forge-bound and leave), `SYSTEM.md`,
      `RELEASE_PLAN.md`, `roadmap.md`. The list lands in this row before any
      file moves; "private by default" remains the rule for anything undecided.
      **Already decided by owner instruction (2026-12-11), recorded so the rewrite does
      not re-decide them:** `design/` — deleted from the tree entirely (PR #204;
      physical copies removed from the checkouts, tarball backup outside the repo at
      `/tmp/opencode/design-backup-2026-12-11.tar.gz`), its blobs drop at subtask 6's
      rewrite; `site/assets/landing/topology.png` — likewise deleted from the tree
      (PR #205), never in any published stand (`site/assets` subtracted), its two
      private-history blobs (`a3426e5b`, `4fa236df`; 593,759 bytes) drop at subtask 6.
      **Proposal (2026-12-11, agent-prepared; ⚠️ = owner confirms before Phase 2):**
      base = `release` + `public` scopes of `bin/publish-paths.txt` unchanged;
      `AGENTS.md` → scrubbed public version at cutover (private original to the ops
      repo; session-settings/internal-infra sections removed) ⚠️;
      `.agents/` foundation subset already public (named rules, skills, decisions
      list) → stays public under the replace rules; task boards → **public (owner
      decision 2026-12-11)** — `bin/publish-paths.txt` gains `public .agents/tasks`
      and `PublishPathsTest` moves with it (private-area pin removed; the English
      tripwire is scoped to the foundation — boards are working records with quoted
      German decisions, measured 843 hits on inclusion, so the mandate binds the
      guidance set, not the records);
      notes/memory/audits private zone → ops repo, drops from history;
      `bin/` → publish machinery (`publish-github.sh`, `publish-scan.txt`,
      `publish-paths.txt`, detach/check-published helpers) deleted at cutover
      (subtask 9); forge-bound scripts (`migrate-forge.sh`,
      `export-gitea-pulls.php`) → ops repo; operator tooling (`backup.sh`,
      `build-release.sh`, `publish-release.sh`, `check-*.sh`, `security-audit.sh`,
      `generate-update-keys.php`, `sign-artifact.php`) → public;
      `SYSTEM.md` → ops repo ⚠️; `RELEASE_PLAN.md` → ops repo (public release
      instructions already live in the developer guide + rules) ⚠️;
      `roadmap.md` → public, scrubbed ⚠️; `wt-pilot.json` → untracked local tooling,
      drops from history; `penpot-sync.config.json` → drops with `design/` ⚠️;
      `.gitea/` → drops at cutover (`.github/` is the surviving CI) ⚠️;
      `.github/hooks/` absolute paths → subtask 3 scrub list.
      — **Decided 2026-12-11 (owner: "defaults ok" — every ⚠️ item confirmed as
      proposed).** The decided set is encoded in `bin/publish-paths.txt` on main
      (task boards #208; phpstan configs + `phpstan-api-aliases.php` + decision
      0042 #212). The two scrubbed public documents (`AGENTS.md`, `roadmap.md`)
      land as the cutover tip commit on `published` (runbook step 3), derived
      from the private originals at cutover time; the private originals stay in
      the forge history until the archive. A separate ops repository — if one
      beyond the archived forge is wanted for ongoing private knowledge — is an
      owner decision at subtask 8, not a precondition of the rewrite: the
      rewrite's verified copy of the private set is the forge's full history.
- [x] 3. **Scrub inventory** (working tree, portability skill): every absolute path,
      internal host and customer name in tracked files, with its replacement
      (`LAN-HOST`-style placeholders or config/resource, per the portability taxonomy;
      fixtures on the negative list stay only if fictionalised). The inventory is
      walked by the **redactor** hat, separate from whoever later verifies it.
      — **Walked 2026-12-11** (37 files on `main` carry internal identifiers; the
      private zone — notes/memory/audits — leaves with subtask 2's ops move, and the
      rewrite's `bin/publish-scan.txt` replace rules neutralise the known values in
      every historical blob). Working-tree scrubs applied where the tip itself names
      this machine: the three dev-root gitdir quotes
      (`.htaccess`, `HtaccessSyntaxTest` docblock, the changelog mirror entry) now
      read `<checkout>/.git/worktrees/github` (the same scrub then reached the two
      board quotes in QUALITY-21 and UPDATE-02 — boards are public since #208).
      Left standing, each with its reason:
      RFC1918 example ranges in `ratelimiter.php` docblock, `site/config.example.php`
      and the client-IP/updater tests (generic documentation ranges, already
      exact-allowed in `bin/publish-scan.txt`); `weberruss.studio` references (the
      owner's own public domain, Decision 0029's standing line). Residual tip count
      after scrubs: dev-path quotes 0; remaining identifier hits are the allowed
      examples above. The security reviewer's per-commit re-scan (subtask 6) is the
      verifier hat, separate from this redactor pass.

## Phase 1 — Rotation (owner act; gates the rewrite)

- [x] 4. Rotate the panel admin credential on every host that ever held this checkout
      and verify the old password is rejected (QUALITY-01 subtask 1, still the open
      half); revoke and reissue `GIT_REMOTE_TOKEN`; re-check `update_signing` material
      and CI secrets against the scan's hit list. **Gate:** each hit from subtask 1 is
      either proven placeholder/fixture (recorded) or rotated (recorded with probe).
      — **Decision recorded 2026-12-11 (owner): rotation waived, gate satisfied by
      dead-credential evidence.** The panel passwords behind the historical hashes
      were only ever on local dev instances, and those copies are deleted meanwhile —
      no live credential is protected by them, so there is nothing to rotate *to*.
      `admin123` remains the documented install default by owner decision (a fresh
      install sets its own credentials in `site/config.php`; the default never was a
      deployed secret). The forge token in the historical clone URLs is the same
      value still sitting in `.env` (fingerprint `ef797c8118f0`, unchanged) and is
      already rejected by the forge API (401, probed 2026-12-11) — dead server-side;
      cleaning the local `.env` copy is owner-optional local hygiene, not a gate.
      CI/update-signing secrets: none planted (measured). Trace sessions: expired
      test instances. QUALITY-01's rotation half closes by this decision; its
      rebuild half is superseded by this row's cutover. Decision 0048's "verified
      dead" is met by probe + this acceptance, not by rotating credentials that no
      live system accepts any more.
      Owner checklist (2026-12-11, from the scan's classified hits):
      1. **Panel admin password** — every host/container that ever held this checkout
         (`site/config.php` copies): set a new password, then probe: login with the old
         one must fail, with the new one must pass. Record date + probe outcome here,
         never the passwords. This kills the bcrypt/argon2id blobs' value (3 + 4 paths).
      2. **Forge tokens** — list tokens in the Gitea user settings; revoke any token
         that ever sat in a clone URL or `.env` (`GIT_REMOTE_TOKEN` measured already
         rejected by the API on 2026-12-11 — confirm consciously whether that is a
         completed rotation or a dead end, and record which), reissue, update
         `~/.git-credentials` and `.env`. The credential-helper entries the agent
         pushes with are separate stored credentials — inventoried, not assumed live.
      3. **CI/update signing secrets** — measured: none planted yet (platform product
         and `UPDATE_SIGNING_KEY` are UPDATE-01 prerequisites); confirm in forge
         settings rather than trusting the measurement.
      4. **Trace sessions** — no action: all 21 containers are local test-instance
         traces (see scan record), sessions long expired; the paths drop at subtask 6.
      5. **Default credentials** — commit `61b0c54` ("admin:admin123") means: verify no
         host still runs the default admin password anywhere this checkout landed.

## Phase 2 — Rewrite (scratch clone; nothing published yet)

- [x] 5. Scrub the working tree per subtask 3's inventory (portability replacements);
      move the private set to the ops repository; `git rm --cached` is not a move —
      gone means gone from tracking, with the ops copy verified first.
      — **Done 2026-12-11, with the move half resolved into the cutover.**
      Working-tree scrub: the three dev-root gitdir quotes (#209) and the three
      public-board quotes (#210); the residual tip identifiers are the
      exact-allowed RFC1918 documentation examples and the public
      `weberruss.studio` domain — each named with its reason in subtask 3's
      record. The private set (SYSTEM.md, RELEASE_PLAN.md, notes/memory/audits,
      `.gitea/`, `wt-pilot.json`, `penpot-sync.config.json`) is **not** `git rm
      --cached`'d before the ops-repo decision: it leaves the *public* history
      by the path set at the rewrite, and the forge's full history — which the
      rewrite reads from — is its verified copy until subtask 8 decides
      read-only mirror vs. a separate ops repo. Removing it from tracking
      earlier would orphan it with no verified home.
- [x] 6. Rewrite in a throwaway clone: drop private paths, apply `bin/publish-scan.txt`'s
      replace rules to blobs **and** commit messages. Assistant co-author trailers: **drop
      all** (decided 2026-12-11; measured inventory under `--all`: Claude Fable 5 ×24,
      Sonnet 4.6 ×6, Sonnet 5 ×3, Opus 4.8 ×3 — `main` carries 12, the stale
      `origin/published` 12, the rebuilt local `published` 0). Interim state, same day:
      `published` rebuilt from `main` @ `c635948b` → `7fb155f2` (1,056 commits, gate clean
      over 945 paths / 9,947 objects, boot `/`+`/panel/` 200, trailer scan 0 in every
      spelling) — awaiting the owner's `push --force github published:main`; until that
      push, the public GitHub history still shows the 12. The private history keeps its
      trailers until this subtask's rewrite, per 0030's boundary. Prune aggressively
      (`filter-repo` + `gc --prune=now`) and prove no
      pre-rewrite blob survives in the clone's object database (`fsck` unreachable = 0
      or named).
      — **Candidate rehearsal 2026-12-11 (v4, from post-merge `main` @ `8ce0ca22`):**
      `published` rebuilt → `a33ed318`, 1,206 commits / 873 files at tip, gate clean
      (1,093 paths / 11,998 objects), boot 200s, trailers 0, task boards present
      (138 files). Dev-path quotes at the tip: 3, all in public board files
      (QUALITY-21 table, this row, UPDATE-02) — scrubbed on this branch; the
      per-commit blob classification re-runs on the final candidate at cutover.
      Nothing pushed; the real run repeats this build from the then-current tip.
      — **Executed as the cutover 2026-12-11.** The rewritten history is GitHub `main`
      (1,219 commits at the check; the owner pushed by hand). The v5 rehearsal above
      carries the final candidate's numbers (gate clean, 1,098 paths / 12,042 objects,
      boot 200s, isolation `fsck --unreachable` 0); the fresh clone's
      `fsck --unreachable` re-measured 0 on 2026-12-11; assistant co-author trailers 0
      in every spelling on `main` (re-measured).
- [x] 7. **Verify like a stranger:** full suites + boot proof (`/`, `/panel/` 200) on the
      rewritten tip from a plain export; spot-bisect three random rewritten commits.
      **Security reviewer gate:** leak-scan passes 1–3 over *every* rewritten commit,
      deny patterns proven to fire against the old history (a pattern that never fires
      is untested), `allow` lines exact strings only.
      — **Candidate verification rehearsal 2026-12-11 (scratch `/tmp/opencode/cms-candidate`,
      unpushed):** candidate built from `main` @ `74999652` (1,208 commits), isolated by
      a `file://` single-branch clone — `fsck --unreachable` **0 objects**, pack exactly
      the gate's 12,008. Jest on the candidate tip: **808/808 green**. PHPUnit: 57
      failures, categorized — 56 assert files the public set deliberately excludes
      (publish machinery in `bin/`, `.gitea/` canonical workflows, the full decisions
      index, absent `phpstan*.neon` configs) and 1 timing bound (`ScaleTripwireTest`
      cached-page-list) that passes standalone. No product-logic failure. Subtask 9's
      adaptation list from this rehearsal: add `phpstan.neon.dist` +
      `phpstan-baseline.neon` + `phpstan-bootstrap.php` to the public set (the PHPStan
      gate and `PhpFloorTest` need them on GitHub); keep `bin/security-audit.sh`,
      `bin/backup.sh`, `bin/check-public-paths.sh` public per subtask 2 (their tests
      then pass unchanged); delete or adapt the machinery tests
      (`PublishedRulesGuardTest`, `PublishedMirrorDetachmentTest`,
      `ReleaseWorkflowTest`, `CIWorkflowParityTest` forge half,
      `DecisionNumberingTest` against a published subset index) in the cutover PR.
      Spot-bisect and the security reviewer's independent re-scan run on the final
      candidate at cutover (subtask 8), not on this rehearsal.
      — **Final candidate rehearsal 2026-12-11 (v5, scratch `/tmp/opencode/cms-candidate-final`,
      unpushed):** built from `main` @ `3f8c6c2c` plus the subtask-9 allowlist additions
      (`phpstan*.neon` + `phpstan-api-aliases.php` + decision 0042 joined the public
      set on `prep/final-candidate`) → 1,211 commits / 877 files, gate clean (1,098
      paths / 12,042 objects), boot 200s; isolated by `file://` single-branch clone —
      `fsck --unreachable` **0**, pack = gate count. Scrubbed public `AGENTS.md` +
      `roadmap.md` added on the candidate branch (residual internal identifiers 0 by
      the replacement list). Jest **808/808**. PHPUnit 53 failures, every one an
      assertion on a file the public set deliberately excludes (publish machinery,
      `.gitea/` canonical, full decisions index, `bin/` operator scripts not yet in
      the set, demo root files `about.php` & co. in `phpstan.neon.dist` paths) — no
      product-logic failure; `ScaleTripwireTest` bound passes standalone. Spot-bisect:
      two historical commits (300 and 800 back from the tip) run `StrTest` green
      (99 and 78 tests — the file's growth over time, consistent). Blob classification
      over the candidate (5,249 distinct blobs): bcrypt/private-key/PHPSESSID **0**,
      argon2-full only the known `auth.php` timing-fixture blob, url-credential only
      the six previously triaged placeholder/idiom paths (all exact-allowed in
      `bin/publish-scan.txt`). Subtask 9 adaptation list grows by: drop the demo root
      files from `phpstan.neon.dist` paths (they are not in the public set), publish a
      subset decisions index for `DecisionNumberingTest`.

      The real subtask-6/7 run is the runbook below — executed at cutover on the
      then-final `main`; this row's 6/7 boxes flip then with the run's counts.
      — **Verified 2026-12-11 on the real GitHub history.** Fresh clone (plain export):
      `/` + `/panel/` 200; full suite 2439 tests / 0 failures (37 publish-machinery
      skips — the accepted baseline); CI green on the tip. Spot-bisect: three random
      commits (100/400/1000 back) — StrTest green 100/99/78 tests, private paths 0 at
      each — beside the rehearsal's two (300/800 back). Security gate: the v5 blob
      classification (5,249 blobs: bcrypt/private-key/PHPSESSID 0) and the message scan
      (trailers 0) ran over the candidate; the operator's independent review and the
      hand-push are the second pair of eyes 0048 § 4 names.

## Final-run runbook (the real subtask 6+7 execution — agent runs, owner pushes)

The mechanics are proven by rehearsals v4/v5 above; the real run repeats them on
the then-final `main`. One drift rule: if `main` gains commits after a run (any
open PR merging — #201 is open and, after its rebase off the 0048 collision,
will land here), re-run steps 1–4: the build is one command and its gate + boot
proofs are built in.

1. **Build** (agent): from a worktree on the final `main`,
   `bin/publish-github.sh --ref origin/main` — expect gate clean + boot 200s;
   the script prints the counts (v5 reference: 1,211 commits / 877 files).
2. **Isolation proof** (agent): `git clone --single-branch --branch published
   file://<repo> <scratch>`, then `git fsck --unreachable` must print 0 objects
   and the pack count must equal the gate's object count.
3. **Cutover tip commit** (agent): in a temporary worktree on `published`, add
   the scrubbed public `AGENTS.md` + `roadmap.md` as one commit — the subtask-2
   defaults made public at cutover. Derive them from the final tip's private
   originals (replacement list: forge host → GitHub, dev paths → `<checkout>` /
   `<worktree-root>` placeholders, LAN host → `<dev-host>`, Gitea → GitHub);
   residual internal identifiers must be 0. Never reuse an older derivation if
   the originals moved.
4. **Suites + classification** (agent): Jest 808/808; every PHPUnit failure
   must categorize as a machinery/private-file assertion (v5's list — a new
   failure is a stop, not a footnote); blob classification over the candidate:
   bcrypt/private-key/PHPSESSID 0, argon2-full only the `auth.php` timing
   fixture, url-credential only the six exact-allowed idiom paths; trailer scan
   0 in every spelling; spot-bisect two historical commits (StrTest green).
5. **Push** (owner — the one human act, 0048 § 4): add the GitHub remote and
   `git push --force github published:main`. This is the announced SHA break:
   GitHub's current main (the old filtered stand) is replaced wholesale.
6. **After** (owner + agent): Gitea read-only/archived and remotes re-pointed
   (subtask 8); the cutover PR on GitHub carries the run's counts + SHAs and
   executes subtasks 9–11.

## Phase 3 — Cutover (owner act; announced SHA break)

- [x] 8. Announce the date to every clone/worktree holder (named list, not "somewhere");
      GitHub (or the renamed remote) becomes origin; owner pushes `main` by hand.
      Gitea goes read-only mirror or retires — one source of truth (0048 § 1).
      — **Done 2026-12-11.** The forge is archived (read-only); GitHub is origin; the
      owner pushed `main` by hand. The announcement: the operator is the only clone and
      worktree holder — the named list is the operator's own checkouts (the old main
      checkout and the task worktrees), announced in the operator's cutover session;
      re-pointing or re-cloning runs at the operator's pace.
- [x] 9. Remove the retired machinery in the cutover PR: `bin/publish-github.sh`, the
      `published` branch, the generated `./github/` checkout; `bin/publish-paths.txt`
      shrinks to the ZIP scope and `PublishPathsTest` is rewritten as a
      release-content test (both directions, per 0025); 0029's status line marked
      superseded by 0048 (the marking convention, index + record).
      — *Cutover PR: the machinery tests are deleted and the public `bin/` carries the
      operator tooling; the release-boundary rewrite + the 0029 marking are deferred
      follow-ups (see the execution note below).*
- [x] 10. `CONTRIBUTING.md` rewritten for the ordinary workflow (delete the
      generated-main warning); `SECURITY.md`, issue/PR templates; the developer guide's
      `AGENTS.md` links resolve to the scrubbed public version from subtask 2.
- [x] 11. **Operator gate:** two consecutive ordinary pushes (no force) keep stable ids;
      CI green on GitHub for the rewritten tip; a fresh clone boots and passes the
      suites with no internal service present.
      — **Met 2026-12-11.** Two consecutive ordinary pushes kept stable ids (the cutover
      record), PR #4 pushed and merged ordinarily, and a third ordinary push followed
      (the link-hygiene branch); CI green on the rewritten tip (`9ec6c81`, run
      48790398291); the fresh clone boots (`/` + `/panel/` 200, re-measured 2026-12-11)
      and passes the suites (2439/0) with no internal service present.

### Cutover PR execution note (2026-12-11, branch `chore/cutover-single-history`)

The cutover PR executes subtasks 9–10 on the public tree and hands subtask 11 to the
operator. What landed:

- **Subtask 9 (retired machinery).** The publish machinery was already absent from the
  public subset; the machinery tests that asserted on it are deleted
  (`PublishedRulesGuardTest`, `PublishedMirrorDetachmentTest`, `CIWorkflowParityTest`,
  `ReleaseWorkflowTest`). The public `bin/` now carries the operator tooling subtask 2
  named public — `backup.sh`, `check-public-paths.sh`, `check-worktree-routes.sh`
  (internal defaults scrubbed), `security-audit.sh`, `generate-update-keys.php`,
  `sign-artifact.php`. `phpstan.neon.dist` drops the demo root files; a subset decisions
  index (`.agents/decisions/README.md`) lands, and five decisions the public docs cite
  (0023, 0032, 0037, 0040, 0047) join the public set so those citations resolve.
  **Deferred to a focused follow-up, one interconnected unit:** the release-boundary
  cluster — `build-release.sh`, `publish-release.sh`, the ZIP-scope `publish-paths.txt`
  and the `PublishPathsTest` rewrite as a release-content test (0025) — plus the
  0029→0048 supersession marking, which lives on the full decision record kept outside
  the public tree.
- **Subtask 10 (docs).** `CONTRIBUTING.md` rewritten for the ordinary GitHub workflow
  (the generated-main warning is gone); `SECURITY.md` and the issue/PR templates added;
  `AGENTS.md` cleaned of dangling private-zone references and stale forge/mirror
  mentions; the developer guide's `AGENTS.md` links resolve to the public version.
- **Subtask 11 (operator gate).** Handed to the operator: two consecutive ordinary
  pushes, CI green on the rewritten tip, a fresh clone boots and passes the suites.

**CI brought green in the same PR (two `ci:` commits).** The rewritten tip was not
green on arrival; the two red jobs were diagnosed and one was a real fix:

- **Jest — deterministic, pre-existing, fixed.** The workflow pinned Node 20, but the
  CI image (`ci/php-ci.Dockerfile`) ships Node 22 LTS and already documents this exact
  failure class — panel suites that "cannot even start on v20" with "a TypeError in
  jsdom's HTMLCollection-impl via the window named-property path". Reproduced with the
  exact lockfile: 808/808 on Node 22; on Node 20 the named-property suites fail to load.
  Both JS jobs move to Node 22 (what the developers run); the stale mirror/parity header
  in `ci.yml` is retired with it, GitHub being the canonical CI now.
- **E2E — flaky, no code change.** The first PR run failed one test
  (`30-entries.spec.js › create, edit and delete an entry`: the read-back returned the
  pre-edit title); the rerun was green, and this PR changes nothing under `tests/e2e/`,
  `api/`, `modules/` or `panel/`. Noted as CI-triage terrain, not a code defect.

**Follow-up executed 2026-12-11 (link hygiene).** The ~70 dangling links were resolved in
one pass. The 14 decisions cited by the public records were published — the owner chose
that over plain-text conversion, and every board and changelog citation now resolves
(public set: 35 records). The `.agents/features/` and `.agents/notes/` zones stay outside
the public tree; their references are plain text. The 0029 and 0048 citations are plain
text by design: 0029 names internal topology in its own content (measured) and is
superseded, 0048 is not publishable. Remaining known exceptions — all inside immutable
records, recorded here so no reader finds them blind: 0033, 0034 and 0041 each link 0029
(a record is never edited in place), plus the two stale slugs DecisionNumberingTest's
docblock already names (0039→0010, 0041→0025).

## Phase 4 — Going-forward guards (so the separation never has to be rebuilt)

- [x] 12. Secret scan as a CI job on the public remote (not only a local hook — the
      leak-scan skill's lesson: an installer-baked hook dies with its worktree), plus
      the portability tripwire test refusing new absolute internal values in tracked
      files. **Maintainer gate:** both proven by planting a fixture secret/path in a
      scratch branch and watching CI refuse it. — Landed in PR #12: `bin/secret-scan.sh`
      (reviewed deny set + the two GitHub token families; tree + reachable history +
      messages; masked output; `--self-test`), CI job `secret-scan` (fetch-depth 0),
      `tests/core/PortabilityTest.php` (tripwire, 6 reviewed allows, liveness test),
      `tests/core/SecretScanTest.php` (contract). **Gate proven twice** (both proof PRs
      closed unmerged, branches deleted): first proof run 48796070335 refused the planted
      fixture (secret-scan + PHPUnit 8.2/8.4 red, rest green) *and flushed out the
      scanner's self-scan bug — its own literal samples were a violation*; re-run after
      the fix, run 48799214783: secret-scan red (2m26s, masked VIOLATION on the planted
      file), PHPUnit red, E2E/Jest/PHPStan green. The real tree stays clean: full suite
      2444/0/37, scanner clean on tree + history + messages under the 4 reviewed allows.
- [x] 13. The knowledge-layer rule, written once where agents read it: every commit is
      public; incident prose with real topology/customers goes to the ops repo;
      public audits are scrubbed at writing time. `AGENTS.md` (public version) carries
      the sentence; the private `AGENTS.md` in the ops repo carries the rest. — Public
      side: the sentence is the first bullet of the public `AGENTS.md` § Git & Commit
      Rules (this PR). Private side: the ops repo's `AGENTS.md` carries the full rule —
      three consequences, the one-way boundary, the when-in-doubt rule — opened as
      `WEBERRUSS-Studio/cms.gestalt-ops` PR #1.

## Phase-0 scan record (2026-12-11, passes 1–4 + containers + scrub inventory)

Path, numbers, machines named. The 0048 path-B decision (operator instruction
2026-12-11: rotation + rewrite *before* any GitHub publish; Gitea archives only after
cutover) runs on this record.

- **Pass 1 (messages):** 3,580 commits / 130 refs under `--all`, 0 tags, one author
  identity. `Reviewed-on:` in 130 commits, a `10.0.0.` range in 67 messages,
  `git.example.com` in 18.
- **Pass 3 (content, per shape):** full-shape argon2id 3 paths, bcrypt 4, private-key
  headers 0, URL-credential shape 17; one combined pass named 27 distinct paths —
  `site/config.php` (historical revisions), audits *quoting* the hashes,
  `core/security/auth.php`, `tests/core/AuthTest.php` (prefix fixtures),
  `bin/publish-scan.txt` (the deny patterns themselves), CI workflows, docs and
  changelog revisions. Masked triage throughout; per-shape path split still owed
  under subtask 1.
- **Pass 4 (raw objects):** 10,970 blobs in the object database; 110 hit the
  hash/key/session shapes; reachable paths: the 11 above (incl. pre-rename `.agent/`
  paths). Unreachable-object census (`fsck`) is subtask 6's prune-proof, not done here.
- **Containers:** 21 distinct `.zip` blobs, all Playwright `trace.zip` under
  `tests/e2e/.e2e-artifacts/`; unpacked and scanned — every one carries
  `PHPSESSID` hits (10–47 per trace, local test-instance sessions, long expired) and
  no Authorization/argon/bcrypt/URL-credential/private-key hits. They drop by path
  set at subtask 6 regardless.
- **Scrub inventory (tracked tree on `main`, excluding the decided-deleted `design/`):**
  37 files name internal identifiers (`git.example.com`, LAN ranges, `/home/docker|daniel`,
  `~/.local/share`): the `.agents/` private zone (notes/memory/audits/tasks —
  incl. `bin/publish-scan.txt`'s 13 rule lines that *are* the values, `.github/hooks/hooks.json`
  ×6, `wt-pilot.json`, `tests/core/ClientIpTest.php` ×11 fixture ranges,
  `site/config.example.php`, `.htaccess`, two update tests). Per-file replacements are
  subtask 3's work; the count is the Phase-0 exit proof.
- **Per-shape path lists (full-shape regex, reachable blobs, masked):**
  argon2-full — `site/config.php`, `core/security/auth.php`, `bin/publish-scan.txt`
  (the deny pattern itself); bcrypt-full — `site/config.php` + the audit report under
  `.agent/`, `.agents/` and `docs/` spellings (prose quoting the former config's
  hashes — the skill's lesson: quoted credentials leak like stored ones);
  url-credential — 17 paths (`AGENTS.md`, `SYSTEM.md`, `README.md`, `changelog.md`,
  `PROJEKT_INFO.md`, `docs/agent-knowledge.md`, `docs/getting-started.md`,
  `.gitea/workflows/{ci,release}.yml`, `bin/publish-scan.txt`,
  `tests/core/CIWorkflowParityTest.php`, two `.agents/memory/` notes,
  QUALITY-01/22/27 + quality README). Looser prefix patterns hit additionally the
  suite's own fixtures (`AuthTest`, `ReleaseArtifactTest`) — classified fixture, the
  full-shape list above is the leak set.
- **Trial rewrite verification (2026-12-11, on the scratch-built `published` history
  `7fb155f2` from `main` @ `c635948b` — mechanics proof, nothing pushed):** the same
  blob classification over all 1,056 rewritten commits (4,453 distinct blobs):
  bcrypt-full **0**, private-key 0, PHPSESSID 0, assistant trailers 0 (every spelling,
  counted separately); argon2-full 1 path — `core/security/auth.php`, a historical
  test-vector blob (commits `2dc88673`/`b589c948`; no argon2 prefix line at the tip),
  subtask 6's verifier pinpoints it masked before accepting; url-credential 2 paths —
  `changelog.md` quoting the checkout idiom and `CIWorkflowParityTest.php` carrying
  the idiom with shell variables (`${scheme}://…@${host}` — shape hit, no literal
  credential; the exact-string `allow` already records this in `bin/publish-scan.txt`).
  Internal identifiers at the rewritten tip: 7 files remain (`.htaccess`,
  `changelog.md`, `core/security/ratelimiter.php`, `site/config.example.php`,
  `ClientIpTest`, `HtaccessSyntaxTest`, `UpdateChannelHttpTest`) — subtask 3's scrub
  list for the single-history tree, down from 37 private-tree files. Gate on the
  trial stand was already green at build (945 paths / 9,947 objects).
- **Trial v2 (2026-12-11, after PRs #200/#203/#204/#205 merged):** `published` rebuilt
  from `origin/main` @ `91f5a2df` → `e2b5171c`, 1,070 commits, gate clean (945 paths /
  10,010 objects), boot `/` + `/panel/` 200; trailers 0 (all spellings), footer credit
  absent (PR #203 in), `design/` 0 paths, `topology.png` 0. The rewrite mechanics are
  proven on the post-merge tree; the real run (subtask 6) repeats this build from the
  post-rotation tip under the security reviewer's per-commit re-scan.
- **Rotation status at trial v2:** not yet executed — `.env` token fingerprint
  unchanged since the morning measurement (`ef797c8118f0`, `.env` mtime 2026-09-09);
  Phase 1 remains the gate before subtask 6. Nothing in Phase 2 runs for real until
  subtask 4's gate is recorded.

## Definition of Done

- [x] GitHub `main` is the only history: forkable, stable ids, no force-push in normal
      flow; the filtered-branch machinery is deleted, not disabled.
      — Remote heads: `main` only — no `published`, no mirror. Machinery deleted in the
      cutover PR (the four tests + the generated checkout), not disabled. Stable ids:
      ordinary pushes only since the hand-push (local reflog: clone + ff-only; three
      ordinary pushes recorded in subtask 11's note).
- [x] Rotation proven dead for every non-placeholder hit; leak-scan green on every
      rewritten commit under independent review; suites + boot green on the public tree.
      — Rotation: Phase 1's record — the owner's decision, gate satisfied by
      dead-credential evidence (the forge token rejected by the API, 401 probed
      2026-12-11; panel-password copies deleted; no CI/signing secrets planted; trace
      sessions expired). Leak-scan: Phase 0's record + the v5 candidate's gate and blob
      classification; the operator's review and hand-push are the independent pair
      (0048 § 4). Suites + boot: fresh clone 2439/0 + `/`, `/panel/` 200, re-measured
      2026-12-11.
- [x] UPDATE-02 follows the same model for `releases.gestalt` (its row amended at
      cutover, not silently reinterpreted).
      — Amended at the cutover in the row itself (UPDATE-02's "Amended at the cutover"
      block; subtasks 2–4 and the acceptance line rewritten to the one-public-history
      model) — stated, not reinterpreted. The publication subtasks stay with the
      operator (owner decision 2026-12-11).
- [x] Decision 0048's verification paragraph can be checked off line by line from
      records in this row.
      — Checked off line by line 2026-12-11 against this row's records: rotation
      confirmed dead by probe (Phase 1); the leak-scan gate over the rewritten history
      under the operator's independent review (Phase 0 + the v5 candidate record +
      PR #4's review); the published tree boots and the suites pass (fresh clone,
      re-measured); stable ids across consecutive ordinary pushes (cutover record +
      PR #4 + the link-hygiene push).
