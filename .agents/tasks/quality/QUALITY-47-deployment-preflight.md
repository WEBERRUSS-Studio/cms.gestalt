# QUALITY-47: A deployment preflight that proves the shipped deny rules are in effect

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 — confidentiality depends on
> the shipped `.htaccess`/`nginx.conf` (AGENTS.md, Deployment target rule 2): a default
> Apache/nginx serves `content/`, `.env`, `.logs/`, `vendor/` as readable text. The probe
> exists (`bin/check-public-paths.sh`, 28 paths, run against a *running* server and pinned by
> `HtaccessSyntaxTest`) but nothing at install or first-run time tells an operator: PHP floor
> unmet, directory unwritable, deny rules not loaded.
> **Source:** third multi-role pass, operator lens
> (`.agents/notes/revision-plan-2026-12-11.md` § 6); pairs with QUALITY-44 (floor leg) and
> UPDATE-01 (the `0.1.0` pass is its first user)

Routing needs no rewrites; confidentiality needs the shipped server rules — and the second
half is where deployments actually break (shared hosting ignoring `.htaccess`, a vhost that
never included the `nginx.conf`, a subdirectory install where root-anchored rules don't
reach — the `.htaccess` comments are a catalogue of measured instances). Every one of those
was found by a human probing a live server. The preflight turns that probe into a product
surface an operator runs *before* the site is announced.

Shape, following the house pattern of one policy with several doors (the CLI's `create:admin`
reuses the users endpoint's checks): a `doctor` command on the shipped CLI
(`cli/gestalt doctor`, mechanics in `core/cli/`, domain checks beside the content module if
they name content), also answerable from the panel's Updates/settings area later — not in
this row unless trivial. Checks, each failing loud by name:

- PHP version ≥ the floor `PhpFloorTest` pins, `mbstring` present (or the measured fallback
  stated), `gd` absence stated as the thumbnail consequence it is;
- writable: `content/`, `uploads/`, `.backups/`, `.cache/` (named per directory);
- `site/config.php` exists and is not web-readable by probe when a base URL is given;
- deny rules effective: with `--url=`, run the same probe set `bin/check-public-paths.sh`
  uses — **one probe list, one source**: the doctor reads it from the same file the shell
  script and `HtaccessSyntaxTest` pin, it does not copy it (a second list is QUALITY-37's
  drift class). Without `--url=`, the file-level check (both shipped configs present,
  pinned set equal) plus the printed instruction to probe the live server;
- a dead or unservable base URL is a failure, never a vacuous pass (the probe script's own
  rule: "a refusal result on a dead host is vacuous").

Non-goals: no installer (`cli/gestalt init` was decided against in the CLI row — the checkout
is the product), no config rewriting, no probing of third-party hosts beyond the operator's
own `--url`.

## Subtasks

- [ ] 1. **One probe list.** Decide the single source the doctor, `bin/check-public-paths.sh`
      and `HtaccessSyntaxTest` all read; if the shell script keeps the list, the doctor
      executes the script (one policy, the `backup` command's pattern) instead of
      re-implementing it in PHP.
- [ ] 2. **Checks red-first:** a test per check (unwritable dir fixture in `tests/tmp/`,
      floor unmet via a stubbed version source, dead URL refused as failure), then the
      command. Exit code and named messages are the contract, mirroring `cli/gestalt`'s
      existing refusal vocabulary.
- [ ] 3. **Run it for real, twice:** on the main checkout against `$DEV_URL` and on a fresh
      worktree route (the shape where deny rules silently miss — `bin/check-worktree-routes.sh`
      territory). Both runs recorded in this row with their answers; a preflight that has
      never seen a worktree shape has not seen the failure class it exists for.
- [ ] 4. **Docs:** installation section of `docs/user-guide.md` / developer guide gains the
      doctor as step 0 of going live, and the `0.1.0` release pass (UPDATE-01) names it as a
      gate. `HtaccessSyntaxTest` still pins both configs after any probe-list move
      (mutation: drop one path from the list → red).

## Definition of Done

- [ ] `cli/gestalt doctor [--url=]` answers every check by name with a truthful exit code on
      both recorded runs (main checkout + worktree route).
- [ ] One probe list feeds doctor, shell probe and `HtaccessSyntaxTest`; shrinking it loosens
      nothing silently (mutation-proven).
- [ ] Developer guide's install path starts with the doctor; the 0.1.0 pass gates on it.
