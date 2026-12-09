# QUALITY-21: The published mirror's refusal is asserted against the wrong file

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress (branch `fix/quality-21-mirror-detached`, PR → `main`; closes with the merge — placement (a) chosen by the maintainer 2026-12-09, recorded as Decision 0041)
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
- [x] 2. **Fix the guard, not the symptom.** The pre-flight has to assert what actually serves.
      Options, smallest first:
      (a) **detach at the end of the build** — the mirror exists only while the operator looks
      at it; a folder to inspect does not have to be a URL surface. The script already knows
      how to detach (it re-attaches after building), so this is a few lines and one message.
      (b) **place the mirror outside the docroot** (e.g. `<worktreeRoot>/published-mirror`) and
      point `AGENTS.md`/the release note there. Removes the whole class.
      (c) if it must stay: after `worktree add`, **replace the mirror's `.htaccess` with the
      current one** and assert the *mirror's own* file, not the parent's. Keeps a stale copy
      from outliving a policy change — which is what happened here.
      — **(a) chosen by the maintainer 2026-12-09**, recorded as Decision
      [0041](../../decisions/0041-published-mirror-is-never-attached.md) with (b) and (c)
      rejected on measured cost. Implemented: the build no longer attaches the mirror at all
      — the attach block became `"$APP_DIR/bin/detach-published-mirror.sh" "$MAIN_ROOT"
      "$WORKTREE_DIR" "$BRANCH"` (new script, idempotent: no mirror attached is exit 0;
      a dirty generated mirror is discarded **and reported**; the removal failure is an
      error, never a silent pass). The report line that advertised `./github` as an output
      now prints the inspect command instead:
      `git -C <repo> worktree add github published`. Measured on this host after the change:
      `/github/`, `/github/panel/`, `/github/.git` all **404**, and
      `bin/check-public-paths.sh` → **OK — 24 protected paths refused**.
      Guards kept on purpose — parent refusals and `check-published-rules.sh` still run on
      every build, because an operator may attach the folder by hand: `git worktree add`
      is a human act, and the next build must then refuse a weaker copy.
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
- [x] 3. **Make the release gate probe the app route.** Today `check-public-paths.sh` and
      `check-worktree-routes.sh` appear in **neither** `.gitea/workflows/ci.yml` nor
      `.github/workflows/ci.yml`, and `bin/publish-github.sh` does not run them (grep: 0 hits).
      `AGENTS.md` tells sessions to run them; nothing runs them automatically, so the finding
      needed a human verifying a merge to be seen. Pin the app-route probe in the release job
      (against a route the job can reach — if CI has no reachable served instance, then the
      script's own "assert the root serves" rule from QUALITY-16 must make that a visible skip,
      not a green tick).
      — **Impossible in CI, so pinned in the release act, with the skip made visible.**
      Why impossible, measured: the refusal set belongs to Apache/nginx, and CI's own boot
      proof runs `php -S`, which ignores `.htaccess` entirely — a CI probe would report
      "nothing refused" for reasons of harness, not of policy. What landed instead: the
      build's **pre-flight** (before a single object is rebuilt) reads `DEV_URL` (env or
      `.env`) and runs `bin/check-public-paths.sh` against it; a refusing or dead host stops
      the build (`exit 1` — the script's own "the site must serve" rule from QUALITY-16 is
      what makes a dead host a failure, not a vacuous pass), and a host with no configured
      route prints `SKIP (visible, not a green tick)`. All three paths measured with the
      block extracted from the file at `:311-325`: served host → 24/24 refused, exit 0; no
      `.env` → the SKIP line, exit 0; `DEV_URL=http://127.0.0.1:1` → ERROR, exit 1.
      Pinned by `PublishedMirrorDetachmentTest::testTheReleasePathProbesTheServedRouteOrSaysItSkipped`
      (probe present, skip visible, probe precedes the clone).
- [x] 4. **Correct the stored guidance.** `.agents/memory/generated-mirror-is-a-served-second-copy.md`
      recommends a *parent* directory-prefix refusal (`^github/`) as the remedy. Measured, that
      remedy does not hold for a nested copy carrying its own `.htaccess` — which the mirror
      always does. The memory needs that correction appended (memories are corrected, decision
      records are not).
      — Done: the bullet is struck through in place, the "prefer a directory-prefix refusal"
      bullet is qualified (it covers the pointer and nested paths **only where that file
      governs the request** — measured with the refusal present, the copy still answered 200),
      frontmatter gains `corrected: 2026-12-09` and a description that no longer states the
      removed attach as current behavior, and a dated correction section carries the
      2026-12-08 table (with the parent refusals in place), the mechanism (innermost
      `.htaccess` governs its subtree; the copy's rules lag by a publish cycle — Decision
      0025), what the project does now, and the general rule: *a surface whose rules you
      cannot guarantee is a surface you do not leave in place* — for anything generated into
      a docroot: prefer not creating it, then the generator's own guard, then the parent
      refusal, in that order.
- [x] 5. **Board note**: if (a) or (b) is chosen, `HtaccessSyntaxTest::PROTECTED_DIRS` keeps
      its `github/` entries only while `./github` remains inside the docroot; the row states
      which of the three places moves with which choice.
      — (a): nothing moves. `./github` can still be created by hand (`git worktree add
      published`), so the `github/` literals stay pinned in `HtaccessSyntaxTest`, the
      `check-worktree-routes.sh` mirror probe keeps its entries (measured: it skips an absent
      mirror, probes an attached one), and the pre-commit guard against committing into
      generated output stays for the same reason. `PublishedMirrorDetachmentTest` asserts all
      three survive — the literals are a tripwire, not an attach.

## Definition of Done

- [x] **Not met by the guard alone (PR #72)** — true, and now exceeded: the guard plus
      placement (a). The build never leaves the copy attached, so there is no existing
      mirror to make unreachable; an attached one (human act) is still refused or probed.
- [x] A published mirror cannot be reachable at the app route, whichever option is chosen —
      met by the second half of the alternative: the copy is **no longer inside the served
      root** when the build ends. Measured after the change: `/github/`, `/github/panel/`,
      `/github/.git` → 404 and `bin/check-public-paths.sh` at `$DEV_URL` → **OK — 24
      protected paths refused** (the three `/github/…` probes included, answered 404). The
      detach itself is proven on a scratch repository (`PublishedMirrorDetachmentTest`:
      attach → detach → folder gone, worktree registration gone, branch intact).
- [x] The build's pre-flight asserts the file the request actually consults — PR #72's
      `bin/check-published-rules.sh` (the copy's own rule lines, subset predicate), still
      called before the build finishes; `PublishedRulesGuardTest`'s ordering test moved from
      "before the attach" to "before the build ends", same invariant, stricter target.
- [x] The app-route probe runs in the release path, or is recorded as impossible there with
      the skip made visible. — Impossible in CI (php -S ignores `.htaccess`), pinned in the
      build's pre-flight with a visible `SKIP` and a hard `exit 1` for a refusing/dead host;
      three paths measured (subtask 3).
- [x] The memory carries the measured correction. — struck-through remedy, qualified
  directory-prefix advice, `corrected: 2026-12-09` frontmatter, dated correction section.

## Notes

- Why this is P1 and not hygiene: the exposed surface is a working admin panel of an older
  revision, plus the installation's absolute paths and the CI inventory. It existed on a
  LAN-served host while every CI job was green.
- The general dot rule from PR #67 *is* correct and did bite at the root and at task-worktree
  routes (measured `/.github/workflows/ci.yml` → 403). The mirror is not a task worktree: its
  own rule set is the published branch's, and it is the one the request consults.
