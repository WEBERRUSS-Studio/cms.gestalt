# QUALITY-21: The published mirror's refusal is asserted against the wrong file

> **Priority:** 🟠 P1 | **Status:** 🟡 Partial (interim act 2026-12-08: mirror detached; guard landed 2026-12-08: PR #72 asserts the mirror’s own rule files. The placement choice — (a)/(b)/(c) below — is still the maintainer’s, so the row is not closed)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `c123b305`, live Apache at the app route
> **Source:** verification of PR #67 after merge · related memory: `.agents/memory/generated-mirror-is-a-served-second-copy.md`

`bin/publish-github.sh` attaches the published branch as `./github` — a full checkout
inside the served root — and refuses to do so unless both shipped configs carry a refusal
for that path (`bin/publish-github.sh:454-462`: it greps `.htaccess` for
`RewriteRule ^github/ - [F,L]` and `nginx.conf` for the matching location). Its comment
says it plainly: the mirror "is attached only while both shipped configs refuse that path".

**That assertion checks a rule the mirror itself neutralises.** A nested checkout that
carries its own `.htaccess` answers for itself — the C23 limit, seen from the other side.
The mirror is a checkout of the filtered branch, so it always carries one, and that copy is
the *published* revision, not the current one. Measured 2026-12-08 on this host, two hours
after PR #67 put the general dot rule into `main`:

| Request at `$DEV_URL` | Answer |
| --- | --- |
| `GET /github/` | **200, 8 156 B** — a second, stale CMS instance |
| `GET /github/panel/` | **200, 11 702 B** — a second admin panel |
| `GET /github/.git` | **200, 66 B** — `gitdir: /home/docker/pi.dev/www/cms.gestalt/.git/worktrees/github` |
| `GET /github/.github/workflows/ci.yml` | **200, 6 518 B** — the CI configuration, runner labels, internal service names |
| `GET /content/` at the same root | 403 — the root-anchored rules work **at the root** |

The mirror's `.htaccess` was 10 783 B / 12 `RewriteRule` lines, dated **2026-12-01**, while
`main`'s was 14 695 B / 14 lines dated 2026-12-08. So the project hardened its dot-path
policy in `main` and the exposed copy kept serving dot paths, because the hardened file
never governs requests into `github/`. `bin/check-public-paths.sh` said it correctly the
first time anyone ran it at the app route: **FAIL — 3 of 24 protected paths reachable**,
while every CI job stayed green — `HtaccessSyntaxTest` pins rule *literals*, not a running
mirror.

## Subtasks

- [x] 1. **Interim act on this host (2026-12-08)**: `git worktree remove github` — the mirror
      worktree was clean (0 modified, 0 untracked), branch `published` intact locally and on
      the forge, nothing lost. Re-measured after: `/github/`, `/github/panel/`, `/github/.git`
      all **404** (the app's own 404 page), `index.php` 200, and
      `bin/check-public-paths.sh http://…/cms.gestalt` → **OK — 24 protected paths refused
      (site serves: root 200)**.
- [ ] 2. **Fix the guard, not the symptom.** The pre-flight has to assert what actually serves.
      Options, smallest first:
      (a) **detach at the end of the build** — the mirror exists only while the operator looks
      at it; a folder to inspect does not have to be a URL surface. The script already knows
      how to detach (it re-attaches after building), so this is a few lines and one message.
      (b) **place the mirror outside the docroot** (e.g. `<worktreeRoot>/published-mirror`) and
      point `AGENTS.md`/the release note there. Removes the whole class.
      (c) if it must stay: after `worktree add`, **replace the mirror's `.htaccess` with the
      current one** and assert the *mirror's own* file, not the parent's. Keeps a stale copy
      from outliving a policy change — which is what happened here.
- [x] 2b. **Assert the copy's own rule files, and let a live host be checked without
      rebuilding (2026-12-08, PR #72).** `bin/check-published-rules.sh` requires every
      non-comment rule line the app carries to be present in the published copy — comments may
      drift, a refusal may not — in two modes: against the staged tree (called by
      `bin/publish-github.sh` **before** the worktree exists, so a stale copy is never
      attached even briefly; ordering pinned by a test comparing the call site with the
      `worktree add` line), and `--mirror <app-root>` against an attached `github/`, which
      is the mode that would have named today's exposure before anyone probed it. Shape taken
      from measurement: the publish filter does not rewrite these files (diffing this
      repository's own `published` tip against `main` gave one published-only rule line, an
      older `.git` variant), so subset-not-equality is the honest predicate. Measured against
      the real `published` tip it refuses, naming all five refusals the copy lacks
      (`(^|/)\.git(/|$)`, the `uploads/` RewriteCond, `(^|/)\.`, `^github/`, and nginx's
      `location ^~ /github/`). No mirror reports "nothing compared" rather than a pass.
      **What it does not settle:** it makes a weak copy refuse to be attached; it does not
      decide where the copy lives — that is (a)/(b)/(c), still open.
- [ ] 3. **Make the release gate probe the app route.** Today `check-public-paths.sh` and
      `check-worktree-routes.sh` appear in **neither** `.gitea/workflows/ci.yml` nor
      `.github/workflows/ci.yml`, and `bin/publish-github.sh` does not run them (grep: 0 hits).
      `AGENTS.md` tells sessions to run them; nothing runs them automatically, so the finding
      needed a human verifying a merge to be seen. Pin the app-route probe in the release job
      (against a route the job can reach — if CI has no reachable served instance, then the
      script's own "assert the root serves" rule from QUALITY-16 must make that a visible skip,
      not a green tick).
- [ ] 4. **Correct the stored guidance.** `.agents/memory/generated-mirror-is-a-served-second-copy.md`
      recommends a *parent* directory-prefix refusal (`^github/`) as the remedy. Measured, that
      remedy does not hold for a nested copy carrying its own `.htaccess` — which the mirror
      always does. The memory needs that correction appended (memories are corrected, decision
      records are not).
- [ ] 5. **Board note**: if (a) or (b) is chosen, `HtaccessSyntaxTest::PROTECTED_DIRS` keeps
      its `github/` entries only while `./github` remains inside the docroot; the row states
      which of the three places moves with which choice.

## Definition of Done

- [ ] **Not met by the guard alone (PR #72).** The guard prevents attaching a weaker copy and
      detects an attached one; it does not make an existing mirror unreachable. The DoD below
      still needs the placement decision.
- [ ] A published mirror cannot be reachable at the app route, whichever option is chosen —
      proven by `bin/check-public-paths.sh` at `$DEV_URL` reporting 24/24 refused **with the
      mirror built**, or by the mirror no longer being inside the served root.
- [ ] The build's pre-flight asserts the file the request actually consults.
- [ ] The app-route probe runs in the release path, or is recorded as impossible there with
      the skip made visible.
- [ ] The memory carries the measured correction.

## Notes

- Why this is P1 and not hygiene: the exposed surface is a working admin panel of an older
  revision, plus the installation's absolute paths and the CI inventory. It existed on a
  LAN-served host while every CI job was green.
- The general dot rule from PR #67 *is* correct and did bite at the root and at task-worktree
  routes (measured `/.github/workflows/ci.yml` → 403). The mirror is not a task worktree: its
  own rule set is the published branch's, and it is the one the request consults.
