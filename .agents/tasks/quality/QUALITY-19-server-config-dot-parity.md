# QUALITY-19: Both shipped server configs must refuse the same dot paths

> **Priority:** 🟠 P1 | **Status:** ✅ Merged — PR #67 (`main` `66fd0cd8`) carried the general dot rule; the follow-up branch narrows the exception and closes the residual. Measured on the worktree route 2026-12-08.
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `56bc87b7`, live Apache
> **Source:** `.agents/audits/2026-12-08-pillars-and-panel-refactor-review.md` § 3 F4

The product ships two server configs and `AGENTS.md` says routing must work under either.
On dot paths they were not the same policy: `nginx.conf` denied **every** dot path from the
start (`location ~ /\. { deny all; }`), `.htaccess` denied the four dot paths it happened to
name — `.git`, `.cache/`, `.logs/`, `.backups/`. The stricter config is the one this project
does not run on the dev host, and the looser one is what an Apache install inherits.

Measured on the live Apache stack, with CI green on the same commit:

```
GET /cms.gestalt/.github/workflows/ci.yml                 200  6 518 B
GET /worktrees/cms.gestalt/<br>/.github/workflows/ci.yml  200  6 518 B
GET /.github/                                             403    239 B   ← from `Options -Indexes`, an unrelated reason
```

The directory answered as if protected while the file inside it — the CI configuration, its
runner labels, its internal service names — was served, at the app route **and at every task
worktree route**. A deny list that names directories is only as current as the day it was
written: any dot directory a later feature adds (a cache, a runtime state dir, `.well-known`)
is public on Apache and closed on nginx.

This is the same failure family the board already knows: finding C23 (a docroot guard is not
final when the directory has its own rules) and QUALITY-16 (a check that reports "blocked" for
the wrong reason).

## Subtasks

- [x] 1. **Red first**: `HtaccessSyntaxTest` asserts the general rule and the single exception
      literally — fails on the pre-fix file.
- [x] 2. **One general rule** in `.htaccess`: `RewriteRule (^|/)\. - [F,L]`, unanchored so a
      nested checkout (task worktree, published mirror) is covered at its own depth — the
      lesson `^\.git/` taught in C23.
- [x] 3. **One exception, exactly as wide as nginx's** (`location ^~ /uploads/.`): derived
      *(superseded by subtask 6: the shape `uploads/.` was as wide as nginx's, and both were
      wider than the feature — the two generated directories are named now.)*
      media. `uploads/.image-variants/` and `uploads/.thumbs/` are the delivered images, not
      internals; the cache rules at the bottom of the file key on them. Wider → Apache serves
      what nginx refuses; narrower → the shipped front page loses its images.
- [x] 4. **Probe the shape that leaked**: `bin/check-public-paths.sh` gains `/.github/` and
      `/.github/workflows/ci.yml` — a dot **file** that exists, because probing only the
      directory would have reported 403 and called it clean.
- [x] 5. **Verify live at the worktree route** (never `$DEV_URL`): before 200 6 518 B → after
      403 239 B; `.git`, `.git/HEAD`, `.env` still 403; derived media still 200 with
      `Cache-Control: public, max-age=0, must-revalidate`; a plain upload still
      `max-age=31536000, immutable`; `index.php` 200; the script: OK, 24 refused, root 200.
- [x] 6. **Decide the residual** (the open half of this row): a dot file placed directly in
      `uploads/` is served by **both** configs — measured `/uploads/.leak-probe.txt` → 200,
      14 B — because the shipped exception is the whole `uploads/.` prefix. Options:
      (a) keep it (the exception stays one line and matches what the shipped generator writes
      today), (b) narrow both configs to `uploads/.image-variants/` and `uploads/.thumbs/` —
      the two directories the generator actually writes — which changes the production nginx
      reference and re-pins `testNginxReferenceCarriesTheDerivedMediaLocation`. The choice is
      the maintainer's; it is recorded here rather than taken as a side effect.
      **Decided 2026-12-08: (b), narrow.** Both configs now name the two generated directories
      and nothing else — Apache: two ANDed `RewriteCond … !(^|/)uploads/\.image-variants/` /
      `…\.thumbs/` before `RewriteRule (^|/)\. - [F,L]`; nginx: two `location ^~` blocks, so
      anything else with a dot under `uploads/` falls through to `location ~ /\. { deny all; }`
      (the narrow form fails closed for the next dot directory instead of opening it). The cache
      marking was narrowed with the same two names, so a dot file in `uploads/` is neither served
      nor marked as derived media. Re-measured at the worktree route with a real file in place:
      `/uploads/.leak-probe.txt` 200 14 B → **403 239 B**; `/uploads/.image-variants/probe/1440w.avif`
      and `/uploads/.thumbs/tiny.png` still **200** with `max-age=0, must-revalidate`; a plain
      upload still `max-age=31536000, immutable`; `/.env`, `/.github/workflows/ci.yml`, `/content/`
      still 403; `index.php` 200; `bin/check-public-paths.sh` OK, 24 refused.
      Two known costs, stated: the production nginx reference changed shape (`nginx -t` is not
      runnable here — no nginx binary on this host, so the file is pinned by tests, not parsed),
      and `testNginxReferenceCarriesTheDerivedMediaLocation` plus the parity test were re-pinned
      to the named blocks, with a per-line negative pin of the wide shape (a substring assertion
      would pass on the named rules and prove nothing).
- [x] 7. **Merge** PR #67 (decision [0004](../../decisions/0004-merge-into-main.md)).

## Definition of Done

- [x] A dot path that no rule names is refused by both configs, measured at two depths.
- [x] The probe list contains a dot **file**, pinned by `HtaccessSyntaxTest` so the two files
      and the script cannot drift apart.
- [x] Derived media unchanged: same status, same `must-revalidate` header (the regression this
      change could have caused, measured rather than argued).
- [x] The `uploads/` residual is decided: narrowed in both configs to the two generated
      directories, tests re-pinned, live re-measurement above.

## Notes

- Deliberate consequence, stated in the config: `/.well-known/` is now refused on both configs.
  HTTP-01 validation against this vhost would need an explicit exception in **both** files;
  on this deployment TLS terminates at the reverse proxy in front, which is where that
  challenge belongs.
- The named rules (`.git`, `.cache/`, `.logs/`, `.backups/`) stay although the general rule
  subsumes them: they are what the probe checks by name. A general rule with no named probes
  is a policy nobody can see failing — and `HtaccessSyntaxTest` pins each literal, so deleting
  one breaks a test rather than a site.
