# QUALITY-16: Make the path-refusal check fail when the site does not serve

> **Priority:** 🟡 P2 | **Status:** ✅ Merged 2026-12-08 — branch `fix/quality-16-path-check-vacuity`, merge commit `814a8228` — the line had never been flipped; corrected 2026-12-10 against the board table
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `13795134`
> **Source:** `.agents/audits/2026-12-07-content-pipeline-sanitizer-markdown-render.md` § 8

`bin/check-public-paths.sh` is the product's own confidentiality check (security audit
2026-11-28, finding 11): it probes the protected paths on a running server, and `AGENTS.md`
§ Deployment target tells every session to run it instead of trusting the config files. Its
header documents that a path counts as refused when the final status is **403 or 404**.

Consequence, measured 2026-12-07 on `main` @ `13795134`, where the protected set has grown to
**22** paths — pointed at a base URL that certainly does not serve
(`…/gibtedoesnotexist-xyz/`):

```
/package.json          404   refused
… 20 more              404   refused
OK — 22 protected paths refused
exit 0
```

The check passes on a dead route. A deny rule that is missing **and** a site that does not boot
look identical to a hardened site, which is the exact failure mode the script exists to prevent:
its own header records that "is `/vendor/` blocked" said yes while
`/vendor/composer/installed.json` answered 200 with the whole dependency inventory.

The class is not new in this repository, and the second script confirms the pattern: `bin/check-worktree-routes.sh`
records in its own header a run that "probed one route and reported 20 checkouts as clean"
because `curl` ate the loop's stdin. That script gets its exit code right (measured: `FAIL` lines
present, **exit 1**) — the defect here is only the missing root assertion.

The wrong route form is the easy way into this trap: a worktree route is **origin-relative**
(`http://LAN-HOST:8080/worktrees/cms.gestalt/<branch>/`, measured 200 at `/` and `/panel/`), not
under `$DEV_URL`'s path (`$DEV_URL/worktrees/…` answers 404). Running the check against the wrong
form and reading "OK — 22 refused" is how a green line is produced for a URL that was never served.

## Subtasks

- [ ] 1. **Red first**: run the script against a base URL whose root answers 404 and assert it
      exits 1 naming the base URL and the root status. There is no PHPUnit home for a shell
      script probe today — put it where `HtaccessSyntaxTest` already pins the shipped configs,
      or as a dedicated `tests/core/CheckPublicPathsTest.php` that runs the script against a
      route known not to serve. The test must be red on the current script.
- [ ] 2. **Assert the site serves before judging refusals**: probe the base URL (and one known
      real path, e.g. `index.php`) and fail with `the site does not serve at <url> — the refusal
      result is vacuous` if the root is not 2xx/3xx. Keep the 403/404 rule for the protected
      paths — 404 there is legitimate, it is the *root* that must be alive.
- [ ] 3. **Print the root status in the success line**, so a human reading the output can see
      the check ran against a live site: `site serves at <url> (200); 22 protected paths refused`.
- [ ] 4. **Non-vacuity proof**: point the fixed script at a served route and confirm 22/22
      refusals still pass — a worktree route measured green with 403s on 2026-12-07
      (`.git`, `.git/HEAD`, `content/`, `.env`, `vendor/composer/installed.json`); point it at an
      unserved route and confirm exit 1.

## Definition of Done

- [ ] A wrong or dead base URL exits 1, with the reason in the message.
- [ ] A served route still exits 0 at 22/22 — measured green before the change, so the fix must
      not turn the passing case red.
- [ ] No protected path list changed; the list stays pinned by `tests/core/HtaccessSyntaxTest.php`.
- [ ] The AGENTS.md § Troubleshooting line about the check still describes the behaviour.

## Notes

- This is not about 404-vs-403 for protected paths — 404 is a legitimate refusal there, and the
  header explains why redirects are followed. The vacuity is only about the **root**.
- The same trap applies to any future HTTP tripwire in `bin/`: assert the subject is alive before
  judging that something is absent.
