# 0022. The project stays under 1.0 until the first public release

**Date:** 2026-11-25
**Status:** superseded by [0023](0023-first-public-release-is-0-1-0.md) — the reset and its measured facts stand; the number rule ("`1.0.0` is the first number to be published") does not. The first public release is `0.1.0`.
**Task:** Release preparation (audit of cms.gestalt); everything in this record is derived from `core/version.php`, `bin/publish-release.sh`, and the absence of any tag/manifest/release artifact

## Finding (measured)

No public release of this project has ever happened:

| Claim | Evidence |
| --- | --- |
| No tag exists | `git tag` — empty |
| No published manifest | `CMS_UPDATE_MANIFEST_URL` points at `https://updates.gestalt.page/manifest.json`; `bin/publish-release.sh` (the only writer of that directory) was never run with the signing key — the key is deliberately kept offline and is not in the repository |
| No installed public consumer | the only production-like install is the internal host; it runs a working tree of this repository, not a release artifact |

The versions `1.0.0` (2026-05-29), `1.1.0` (2026-05-31) and `1.2.0` (2026-09-07) in `changelog.md` are **internal milestone bookkeeping**, not public releases. `core/version.php` carried `GESTALT_VERSION = '1.2.0'` with `CMS_RELEASE_DATE = '2026-09-07'`, and the panel displayed "CMS 1.2.0" — a visible claim of a public milestone that never occurred.

## Decision

1. **Stay under 1.0 until the first public release.** `GESTALT_VERSION` is reset to `'0.1.0'` (`GESTALT_VERSION_CODE` = 100), `CMS_RELEASE_DATE` = 2026-11-25. The 1.x milestone numbers are kept in `changelog.md` as history only and are not a release claim; the `[1.2.0]` heading and its entries are left in place with a note that they describe the internal state, not a public release.
2. **Publishing is the release.** A release happens when the maintainer runs `bin/publish-release.sh <signing-key>` (builds the ZIP, signs `manifest.json`, uploads to the updates host) and then tags `vX.Y.Z` on `main` after merge. Until that happens, the version number means nothing publicly — no number is promise of anything.
3. **`1.0.0` is the first number to be *published*,** not merely written. It is cut deliberately at the first public release, with the tag and the signed manifest.
4. **The panel and the update check stay wired to `core/version.php` unchanged** — the visible version and the updater-comparison are always the same truth, one source of truth, no cosmetic second number.

## Consequences, stated

- **Update-path semantics invert for existing 1.x-era checkouts.** `parseManifest()` compares `remoteCode > currentCode`; a consumer already carrying `GESTALT_VERSION = '1.2.0'` (code 10200) will NEVER see a `0.1.0` manifest (code 100) as an update — `update_available` stays false, and `current_version` displays `0.1.0` vs its manifest baseline of `1.2.0`. A consuming install that wants the reset commit must update from the working tree, not from a manifest. This is accepted: there is no public release to protect today, and the consuming host runs this repository's working tree, not a release artifact.
- **`core/migrations/10200_to_10201-harden-api-tokens.php` is unreachable under the 0.x line** (`to = 10201` must be `<=` target code 100). The file is kept, not deleted: its purpose (chmod `content/api_tokens.json` → `0600` for legacy files) is unchanged, the current code already chmods on every write, and the hardening is a no-op for files already at `0600`. At the first real public release the migration window must be re-pointed (0.1.0 → next) or the migration deleted — that is an explicit release-time act, not silent.
- **Bundled plugins carry `gestalt_min_version: "0.1.0"`** (down from `1.2.0`/`1.1.0`): the plugins are required to be compatible with the current build, and the full test suite proves they run on `0.1.0`. If one ever needs a newer core, its minimum rises in the same change that introduces the newer core.
- **The reset is deliberately not cosmetic.** The date string in `core/version.php` tracks the reset, not a fabricated public release date.
