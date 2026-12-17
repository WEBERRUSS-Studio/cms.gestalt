# 0023. The first public release is 0.1.0 — that is the number being worked toward

**Date:** 2026-11-26
**Status:** accepted
**Deciders:** user (explicit reversal of Decision 0022's number rule)
**Supersedes:** [0022](0022-stay-under-1.0-until-first-public-release.md)
**Task:** Release preparation (cms.gestalt), second pass

## Context

Decision 0022 reset the version to `0.1.0` and stated two rules: stay under 1.0 until the
first public release, and **`1.0.0` is the first number to be published** — `0.1.0` being an
internal pre-1.0 milestone on the way there.

The maintainer reversed the second rule: the first public release **is `0.1.0`**, and the work
is aimed at shipping that number. That is a different thing than 0022 said, and it changes
what the constant and the changelog mean today:

| | Decision 0022 | This record |
| --- | --- | --- |
| `0.1.0` | internal milestone, deliberately not a public commitment | the first public release — a commitment, made when it is published |
| `1.0.0` | the first number to be published | an ordinary later version, reached by the usual semver steps (0.1.x → 0.2.0 → … when a breaking change calls for it) |
| the gap from `0.1.0` to publishing | "means nothing publicly" | **open scope**: what still has to happen before `v0.1.0` is tagged is the release plan |

The measured facts of 0022 are unaffected and are **not** re-argued here: no tag has ever
existed (`git tag` is empty), `bin/publish-release.sh` was never run with the signing key (the
key is offline by Decision 0007), the updates manifest is unpublished, and the only
production-like host runs a working tree rather than a release artifact.

## Decision

1. **`0.1.0` is the first public release.** `GESTALT_VERSION = '0.1.0'`
   (`GESTALT_VERSION_CODE` = 100) is not a placeholder and carries no promise to become
   `1.0.0` at some point. It is the number that gets tagged, built, signed and published.
2. **Publishing is still the release** (unchanged from 0022, rule 2): a release happens when
   the maintainer runs `bin/publish-release.sh <signing-key>` and tags `v0.1.0` on `main`
   after merge. Until then `0.1.0` is the target, and the tree says so honestly.
3. **While unreleased, the changelog names the target instead of dating it.** The accumulated
   work sits under `## [Unreleased]`; the publish act performs the documented conversion
   `## [Unreleased]` → `## [0.1.0] - YYYY-MM-DD` (the release-process rule’s step 2, carried in the ops zone).
   A dated `[0.1.0]` heading before publishing would state a release date that never was.
4. **Semver proceeds normally from there**: `+0.0.1` patch, `+0.1.0` feature, `+1.0.0` when a
   breaking change is actually made. Nothing reserves or pre-commits `1.0.0`.
5. **One source of truth stays** (unchanged from 0022, rule 4): the panel badge and the update
   check both read `core/version.php`.

## Consequences, stated

- **The pre-release gap is now the release plan.** 0022 could say "no number means anything
  publicly"; this record cannot. Whatever stands between this tree and `v0.1.0` (release
  artifact, signed manifest, the v1.3 board's open rows, packaging) is scope that has to be
  closed or explicitly descoped before publishing — it is no longer hideable behind a number.
- **Update-path semantics are unchanged in effect, and still asymmetric.** `parseManifest()`
  compares `remoteCode > currentCode`. A checkout that still carries `1.2.0` (code 10200) will
  never accept a `0.1.0` manifest (code 100) as an update. Accepted, as in 0022: there is no
  public consumer to protect — no release has been published. A 1.x-era internal checkout
  updates from the working tree.
- **`core/migrations/10200_to_10201-harden-api-tokens.php` is unreachable, and the deadline for
  deciding it is now `0.1.0` itself** — not an unspecified "first real public release". At the
  publish act the migration is re-pointed into the 0.x window or deleted; a fresh `0.1.0`
  install runs no migrations anyway (`from == to`), and the current code already chmods
  `content/api_tokens.json` to `0600` on every write, so deleting it loses no protection.
  Keeping it until then is deliberate: it stays the reference implementation of a migration.
- **Bundled plugins keep `gestalt_min_version: "0.1.0"`** — under this record that is not a
  lowered floor but the true statement: the plugins require the first public core.
- **`CMS_RELEASE_DATE` tracks the build, not a publish date** (`2026-11-25`). The publish act
  sets it to the day of the release, per the release rule.

## Alternatives (briefly)

- **Stay with 0022** (publish as `1.0.0`): rejected by the maintainer — it would make the first
  public appearance a major-version claim, which under semver advertises a stable public API
  this project has never promised to anyone.
- **Publish `0.1.0` and later re-tag the same tree as `1.0.0`**: rejected — two numbers for one
  artifact is exactly the double-bookkeeping 0022 was written to remove.
- **Keep the dated `## [0.1.0] - 2026-11-25` heading**: rejected — the date would be a release
  date for a release that has not happened.
