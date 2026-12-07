# 0008 — The Penpot sync working directory is never repository content

- **Status:** Accepted
- **Date:** 2026-09-21
- **Deciders:** user + agent
- **Language:** normalized to English on 2026-12-07, when the development foundation of `.agents/` was opened up. Decision, wording and measurements unchanged; the German original is in the git history.

## Context

The penpot-sync pipeline keeps its working directory in `.penpot-sync/`: helper scripts, DOM and screen dumps, generated payloads, token catalogs — and `auth-state.json`, a Playwright storageState with a **live PHPSESSID**, generated at runtime from `.env` (`.penpot-sync/capture-auth.mjs`). On 2026-09-17 the directory was committed in full with `feat/design-markers` (68e2ba7) and reached the master branch's history with the merge into `main` on 2026-09-21 (c89d48c). Throwing the directory out of the merge result cleans **only the tip tree**: `git show 68e2ba7:.penpot-sync/auth-state.json` still yields the value. The session was already invalid (`/api/pages/index.php` answers with the cookie exactly as an anonymous request does, `401 Authentication required`, and `/panel/` renders the login screen without the `cms_is_logged_in` injection), and it was the only secret among the 37 files: the other "token" hits are design tokens, and `capture-auth.mjs` reads the panel password from `.env` at runtime and stores it nowhere.

## Decision

1. **`.penpot-sync/` is never repository content** — neither in `cms.gestalt` nor in the site snapshot, and there already ignored before the first pipeline run. What travels between sessions and machines is the committed sync contract: `penpot-sync.config.json` plus the `@design` markers in the CSS. Everything under `.penpot-sync/` is regenerable and therefore ballast.
2. **Revocation beats rewriting.** A leaked credential is killed where it has effect (the session, the key) — not in the git history. The reverse path is work on archaeology instead of work on security.
3. **The tripwire is a test, not a hook:** `tests/core/RepoHygieneTest.php`. (a) No tracked path under `.penpot-sync/`; `.env`, `.git-credentials` and `auth-state.json` never tracked by basename. (b) No credential **values** in the tracked tree: session/CSRF hex, private-key blocks, URLs with an embedded password. Mentions of cookie *names* and file names stay legal — documentation and specs talk about them constantly. The test was verified with a planted fake leak (both rules fire with `file:line`), not merely run green.

## Consequences

- Anyone using the pipeline has to regenerate the state directory (`node .penpot-sync/capture-auth.mjs` and others). The price is accepted; it is cheaper than a session identifier in the master branch of a product.
- The 2026-09-17 cookie remains **readable in the main history forever**. It has no value (invalid, dev instance). Removing it would mean rewriting main: force-push, `git gc --prune=now` on the forge server, every consumer re-cloning — and the second reset of that same branch within two days (the incident of the previous day, 2026-09-20). With the same leak *shape* on a production instance the calculation tips: then one does rewrite.
- New sync tooling writes exclusively into `.penpot-sync/`. A branch that adds files *outside* it is a review question, not a merge.
- The test is the maintenance point: a documentation file with a real example cookie value would make it fail. The right fix then is the placeholder example, not a weakened regex.
- The helper scripts therefore exist nowhere under version control, only in working directories. A deliberate bus factor; the generic part belongs long-term in the penpot-sync skill (versioned, repository-independent), not in the core.

## Alternatives (briefly)

- **Rewrite the history (`git filter-repo`/BFG)** — rejected: forces main's history for a credential with no value, breaks every existing clone/snapshot, needs server-side GC, and risks exactly the force-reset incident that was cleaned up on 2026-09-20.
- **Silently remove only the merged files** (the first state) — rejected: creates a false sense of security because the tip tree is clean and the history is full; without a gitignore and a test the next capture goes back in.
- **A local pre-commit hook** — rejected: per machine, not versioned, powerless against `git add -A` from another clone and against CI.
- **Keep the entry in main and document the handling** — rejected: that is the starting state this record abolishes.
