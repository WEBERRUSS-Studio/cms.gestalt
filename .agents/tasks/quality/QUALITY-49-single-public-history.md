# QUALITY-49: Migrate to one public history on GitHub — the filtered branch retires

> **Priority:** 🔴 P0 (sequencing, not urgency of code) | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Decision:** [0048](../../decisions/0048-one-public-history-no-filtered-branch.md)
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

- [ ] 1. **Finish the leak scan** per the `git-history-leak-scan` skill (user-level):
      pass 3 path lists for the hash shapes (masked triage — counts and shapes, never
      credential values in output), the URL-credential shape, pass 4's raw-object pass
      for blobs no path names, and the binary-container inventory (distinct compressed
      blobs unpacked and scanned, or dropped by the path set with the reason named).
      Record the re-measured numbers here — the skill's verified-against line predates
      this tree (1,282 commits then; 3,580 under `--all` now).
- [ ] 2. **Public set, decided path by path:** start from `bin/publish-paths.txt`'s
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
- [ ] 3. **Scrub inventory** (working tree, portability skill): every absolute path,
      internal host and customer name in tracked files, with its replacement
      (`LAN-HOST`-style placeholders or config/resource, per the portability taxonomy;
      fixtures on the negative list stay only if fictionalised). The inventory is
      walked by the **redactor** hat, separate from whoever later verifies it.

## Phase 1 — Rotation (owner act; gates the rewrite)

- [ ] 4. Rotate the panel admin credential on every host that ever held this checkout
      and verify the old password is rejected (QUALITY-01 subtask 1, still the open
      half); revoke and reissue `GIT_REMOTE_TOKEN`; re-check `update_signing` material
      and CI secrets against the scan's hit list. **Gate:** each hit from subtask 1 is
      either proven placeholder/fixture (recorded) or rotated (recorded with probe).

## Phase 2 — Rewrite (scratch clone; nothing published yet)

- [ ] 5. Scrub the working tree per subtask 3's inventory (portability replacements);
      move the private set to the ops repository; `git rm --cached` is not a move —
      gone means gone from tracking, with the ops copy verified first.
- [ ] 6. Rewrite in a throwaway clone: drop private paths, apply `bin/publish-scan.txt`'s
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
- [ ] 7. **Verify like a stranger:** full suites + boot proof (`/`, `/panel/` 200) on the
      rewritten tip from a plain export; spot-bisect three random rewritten commits.
      **Security reviewer gate:** leak-scan passes 1–3 over *every* rewritten commit,
      deny patterns proven to fire against the old history (a pattern that never fires
      is untested), `allow` lines exact strings only.

## Phase 3 — Cutover (owner act; announced SHA break)

- [ ] 8. Announce the date to every clone/worktree holder (named list, not "somewhere");
      GitHub (or the renamed remote) becomes origin; owner pushes `main` by hand.
      Gitea goes read-only mirror or retires — one source of truth (0048 § 1).
- [ ] 9. Remove the retired machinery in the cutover PR: `bin/publish-github.sh`, the
      `published` branch, the generated `./github/` checkout; `bin/publish-paths.txt`
      shrinks to the ZIP scope and `PublishPathsTest` is rewritten as a
      release-content test (both directions, per 0025); 0029's status line marked
      superseded by 0048 (the marking convention, index + record).
- [ ] 10. `CONTRIBUTING.md` rewritten for the ordinary workflow (delete the
      generated-main warning); `SECURITY.md`, issue/PR templates; the developer guide's
      `AGENTS.md` links resolve to the scrubbed public version from subtask 2.
- [ ] 11. **Operator gate:** two consecutive ordinary pushes (no force) keep stable ids;
      CI green on GitHub for the rewritten tip; a fresh clone boots and passes the
      suites with no internal service present.

## Phase 4 — Going-forward guards (so the separation never has to be rebuilt)

- [ ] 12. Secret scan as a CI job on the public remote (not only a local hook — the
      leak-scan skill's lesson: an installer-baked hook dies with its worktree), plus
      the portability tripwire test refusing new absolute internal values in tracked
      files. **Maintainer gate:** both proven by planting a fixture secret/path in a
      scratch branch and watching CI refuse it.
- [ ] 13. The knowledge-layer rule, written once where agents read it: every commit is
      public; incident prose with real topology/customers goes to the ops repo;
      public audits are scrubbed at writing time. `AGENTS.md` (public version) carries
      the sentence; the private `AGENTS.md` in the ops repo carries the rest.

## Definition of Done

- [ ] GitHub `main` is the only history: forkable, stable ids, no force-push in normal
      flow; the filtered-branch machinery is deleted, not disabled.
- [ ] Rotation proven dead for every non-placeholder hit; leak-scan green on every
      rewritten commit under independent review; suites + boot green on the public tree.
- [ ] UPDATE-02 follows the same model for `releases.gestalt` (its row amended at
      cutover, not silently reinterpreted).
- [ ] Decision 0048's verification paragraph can be checked off line by line from
      records in this row.
