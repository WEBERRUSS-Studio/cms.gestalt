# QUALITY-16: Make the path-refusal check fail when the site does not serve

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `7dd974ee`
> **Source:** `.agents/audits/2026-12-07-content-pipeline-sanitizer-markdown-render.md` § 8

`bin/check-public-paths.sh` is the product's own confidentiality check (security audit
2026-11-28, finding 11): it probes the protected paths on a running server, and `AGENTS.md`
§ Deployment target tells every session to run it instead of trusting the config files. Its
header documents that a path counts as refused when the final status is **403 or 404**.

Consequence, measured 2026-12-07 against a base URL that is not served
(`http://LAN-HOST:8080/cms.gestalt/worktrees/cms.gestalt/docs-content-pipeline-audit`, a
worktree Apache does not serve):

```
front page:            404
/package.json          404   refused
… 17 more              404   refused
OK — 18 protected paths refused
exit 0
```

The check passes on a dead route. A deny-rule that is missing **and** a site that does not boot
look identical to a hardened site, which is the exact failure mode the script exists to prevent:
its own header records that "is `/vendor/` blocked" said yes while
`/vendor/composer/installed.json` answered 200 with the whole dependency inventory.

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
      the check ran against a live site: `site serves at <url> (200); 18 protected paths
      refused`.
- [ ] 4. **Non-vacuity proof**: point the fixed script at a served route and confirm 18/18
      refusals still pass; point it at an unserved route and confirm exit 1.

## Definition of Done

- [ ] A wrong or dead base URL exits 1, with the reason in the message.
- [ ] A served route still exits 0 at 18/18 — the dev stack measured green before the change
      (main checkout route, `$DEV_URL`), so the fix must not turn the passing case red.
- [ ] No protected path list changed; the list stays pinned by `tests/core/HtaccessSyntaxTest.php`.
- [ ] The AGENTS.md § Troubleshooting line about the check still describes the behaviour.

## Notes

- This is not about 404-vs-403 for protected paths — 404 is a legitimate refusal there, and the
  header explains why redirects are followed. The vacuity is only about the **root**.
- The same trap applies to any future HTTP tripwire in `bin/`: assert the subject is alive before
  judging that something is absent.
