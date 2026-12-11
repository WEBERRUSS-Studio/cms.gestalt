# UPDATE-02 — Publish `releases.gestalt` (the release platform) under the MIT license

> **Status:** 🔴 Open — recorded 2026-12-11 from the operator's instruction that the release
> platform's source is published under MIT alongside this product. The work itself happens in
> the sister repository `releases.gestalt` under its own workflow; this row is the cms.gestalt
> side of the commitment and stays the place the outcome is recorded.
> **Sister repo:** `releases.gestalt`, checked out next to this one (Laravel 13 platform behind
> `releases.weberruss.studio`, Decision [0032](../../decisions/0032-update-channel-is-the-release-platform.md))
> **Evidence base:** measured 2026-12-11 in the sister repo — no `LICENSE` file exists; its
> README states "Go-Live steht aus (T-406)"; the app is a Laravel monolith with an admin UI,
> a publishing pipeline (`publishing/`) and a WordPress client (`wp-plugin/`)

## What this task is

The platform that will serve cms.gestalt's signed releases is itself unpublished source.
Publishing it under MIT is a separate act from both (a) the platform's go-live and (b)
this product's `0.1.0` release, and the three must not be conflated (see § Boundaries).
This row sequences and gates the publication; the implementation PRs live in
`releases.gestalt` and follow that repository's rules, board (`agents/TASKS.md`) and merge
gate. Nothing here authorizes a push of the sister repo's raw history anywhere.

## Boundaries (stated so they stop being assumed)

- **Published ≠ live.** MIT source publication says nothing about operating
  `releases.weberruss.studio` for the public; go-live remains the sister repo's T-406,
  with its own runbook. A published codebase with no public instance is a coherent state.
- **Not UPDATE-01's remainder.** Creating the `cms-gestalt` product on the platform and
  letting `POST /download` serve anonymous callers for public products are prerequisites
  of the *update channel* (`.agents/notes/update-channel-platform-prerequisites.md` § 1–2)
  and stay UPDATE-01's human acts. This row publishes source; that row makes it serve.
- **No raw history.** The sister repo's history is private until proven clean by the same
  standard this repo applies to itself (Decision 0029: the public source is a filtered
  branch, built against an allowlist, gated before push).

## Subtasks (executed in `releases.gestalt`; recorded here)

- [ ] 1. **Decision record there:** publish under MIT — first-party ownership verified per
      component (app, publishing pipeline, wp-plugin, e2e, scripts), and the dependency
      inventory taken from `composer.lock` / `package-lock.json` with each license named
      (Laravel itself is MIT; anything else must be compatible or excluded from the
      publish set). Incompatible or unownable parts are named exclusions, not discoveries
      after the push.
- [ ] 2. **History leak scan:** every commit, blob, message, trailer, ref and tag searched
      for values that must not reach a public repo — signing-key material, CI credentials,
      tokens, customer/license data, backup paths. Triage by credential *shape*, route
      every finding into that repo's publish filter/allowlist (its equivalents of
      `bin/publish-scan.txt` / `bin/publish-paths.txt`), and rebuild the filtered branch
      until the gate is clean. A pattern hit that is a placeholder or test fixture is
      recorded as noise with its reason, never silently allowed.
- [ ] 3. **Publish set:** allowlist private-by-default, mirroring Decision 0029's machine —
      source, tests/check surface and public docs in; operator material out (runbooks with
      credential handling, `AGENTS.md` internals, `.env` shapes, any runtime state). Add
      `LICENSE` (MIT text) and `THIRD-PARTY-NOTICES.md`; README gains a license section.
- [ ] 4. **Gate and publish:** the filtered branch passes its gate (scan clean, allowlist
      enforced both directions, boot check on the published tree), then is pushed to the
      public remote under the MIT terms. Counts (commits, files, bytes) recorded here.
- [ ] 5. **Record the outcome on this row:** public location, gate numbers, the decision
      record's number in the sister repo, and what stayed private by name. If any piece
      cannot be published (license, secret that cannot be filtered), the row stays open
      naming the piece — a partial publication announced as complete is the failure mode
      this row exists to prevent.

## Acceptance

- [ ] `releases.gestalt` source is publicly available under MIT (LICENSE + notices in the
      published tree), from a filtered, gate-clean history — never the raw private history.
- [ ] The sister repo's decision record number and the gate's counts are recorded above.
- [ ] UPDATE-01's platform prerequisites (§ 1 product, § 2 anonymous download) remain
      tracked exactly where they are — this row neither closes nor reopens them.
