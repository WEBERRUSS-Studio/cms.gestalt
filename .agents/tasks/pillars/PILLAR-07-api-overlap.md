# PILLAR-07: Resolve the `api/` ↔ domain overlap

> **Priority:** 🟡 P2 | **Status:** 🟡 In progress — subtask 1 landed, moves planned in the classification table
> **Created:** 2026-12-03 | **Evidence base:** `2e77516`, re-measured 2026-12-05 | **Depends on:** PILLAR-02

`project.md` puts a module's **routes** inside the module (co-location). Today every route is
in the `api/` tree: measured at `2e77516`, **85 tracked files**, grouped by resource —
`plugins` 12, `files` 10, `entries` 8, `pages` 8, `update` 7, `collections` 6, `users` 6,
`trash` 4, `tokens` 4, `locales` 4, `blueprints` 3, `revisions` 3, `activity` 1,
`components` 1. The two shapes collide on one hard rule: **no route may depend on a rewrite
rule**, and the repository enforces that rule in code in a way that assumes the `api/` tree
exists.

Reproduce: `git ls-files api | xargs -n1 dirname | sort | uniq -c | sort -rn`

---

## The measured constraint, in full

Three places assume `api/` is where executable URLs live:

| Place | What it does | Consequence for module routes |
| --- | --- | --- |
| `router.php:137` | `if (strpos($urlPath, '/api/') !== 0) return null;` — the dev harness executes a named `.php` script **only inside the API tree**, deliberately, because "only the dev server" does not make looseness free | A route at `/modules/<name>/routes/x.php` is not executable on the PHP built-in server unless this check is widened — which widens an intentional restriction, so it must be widened against a list, not by dropping the condition |
| `nginx.conf:68,76` | `location ~ \.php$` executes PHP; `location /api/ { index index.php; }` gives the API its directory index | A module route outside `api/` executes as a bare file with no directory index and no per-location settings; adding a location for it is a **routing config change**, which the deployment rule tells us to keep minimal |
| `.htaccess` + `nginx.conf` deny sets | protect `content/`, `site/`, `tests/`, `vendor/`, `node_modules/` | A new top-level directory that contains PHP is a new executable surface; `bin/check-public-paths.sh` and `tests/core/HtaccessSyntaxTest.php` must be updated together, never one without the other |

## The decision to make (in PILLAR-01, implemented here)

**Recommended: keep `api/` as the transport layer, module-owned logic behind it.** A thin
`api/<resource>/*.php` entry that authenticates, validates CSRF and delegates; the domain
lives in the module. Co-location then covers the data model, blueprints, helpers and
templates — the parts that actually cause cross-domain breakage — while the URL surface stays
exactly as it is. The alternative (routes inside `modules/`, reachable by URL) buys purity and
costs: the `router.php` widening above, new server locations, and every panel call reviewed.

`panel/js/api.js` builds every request path and they must end in `.php`, so **no URL changes
in any variant of this task** — that is the invariant to hold.

## Subtasks

- [x] 1. Classify each of the 85 `api/` files: *transport only* (thin, delegates today) vs.
      *carries domain logic* (the file itself queries, writes files, formats). The count of
      the second group is the size of this task — measure it, don't guess it.
      **Landed 2026-12-05:** `.agents/notes/pillar-07-api-classification.md` — measured at
      `79bb9c05`: **81 files** (the board's 85 minus the 4 marketplace files PILLAR-03
      deleted), 9 967 lines → **59 transport / 17 domain-carrying (2 738 lines) / 5
      borderline**. The 17 have destinations named, ordered against the PILLAR-04 slice so
      the two move waves do not collide: bundle-shaped moves ride the content-bundle slice,
      `files/*` + `extensions/delete` are independent core refactors, `locales/*` goes to
      the i18n service.
- [ ] 2. For each domain that moves: logic goes into the module, the `api/` entry keeps its
      path, its auth check and its CSRF validation untouched. — planned per file in the
      classification table; the content-bundle-shaped moves wait for the PILLAR-04 slice,
      the file-lifecycle and extension-delete moves can land independently first.
- [ ] 3. Panel regression check per touched resource: the resource's screen in `/panel/` with
      **zero console errors**, plus one `curl` smoke of each endpoint.
- [ ] 4. If a module is meant to expose its own URL surface at all, that is a separate,
      explicit sub-decision with the three config places above changed in one commit and
      `tests/core/HtaccessSyntaxTest.php` extended in the same branch. — **not taken**
      (2026-12-05): the recommended shape stands, `api/` stays the only executable URL
      surface; the three config places are untouched.

## Definition of Done

- [ ] Measured before/after counts committed: `api/` files (must not change), lines of domain
      logic found in `api/` (must fall), module files (must rise by the same amount).
- [ ] `php vendor/bin/phpunit` and the panel E2E job green; **no URL changed** — proven by the
      E2E suite passing unmodified.
- [ ] `bin/check-public-paths.sh <base-url>` exits 0 on the worktree route.
- [ ] PILLAR-05's boundary test passes: no `api/` file reaches into a module's internals; the
      dependency points one way.
