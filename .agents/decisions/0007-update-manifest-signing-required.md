# 0007 — Update manifest signature is mandatory, self-update is opt-in

- **Status:** Accepted — the invariants still hold; the mechanism (static manifest + `manifest.json.sig`) was replaced by Decision 0032 — internal record, not published — (signature over the artifact, source: the project's own release platform). The scripts named here, `bin/sign-manifest.php` and `bin/publish-release.sh`, no longer exist.
- **Date:** 2026-09-15
- **Deciders:** user + agent
- **Language:** normalized to English on 2026-12-07, when the development foundation of `.agents/` was opened up. Decision, wording and measurements unchanged; the German original is in the git history.
- **Citations:** normalized the same day for publication — the superseding record stays internal, so it is named rather than linked (a published link to an unpublished file is a 404 for exactly the reader the published half exists for). Decision and measurements unchanged.

## Context

The release-readiness audit (`.agents/audits/pending/release-readiness-audit-2026-09-09.md`, § 1.3) found two independent defects in the self-updater's chain of trust: `CMS_UPDATE_PUBLIC_KEY` was `null`, which made signature verification **disabled** ("manifests are accepted unsigned"), and `CMS_UPDATE_MANIFEST_URL` pointed at `https://updates.gestalt.page/manifest.json`, a host unreachable at the time of the audit. A self-update that is enabled by default and pulls an unsigned manifest from an unobserved host means: compromised manifest host = arbitrary code on every installed site. The verification and signing pipeline itself already existed and was tested (`Updater::verifyManifestSignature()`, `bin/generate-update-keys.php`, `bin/sign-manifest.php`, `bin/publish-release.sh`) — what was missing was baking the key and deciding the default.

## Decision

1. **The public key is baked in.** `core/version.php` defines `CMS_UPDATE_PUBLIC_KEY` (ed25519, base64). That activates the existing hard stop in `Updater::fetchRemoteManifest()`: missing `.sig`, unreadable signature or foreign signature ⇒ the manifest is discarded. **There is no permissive fallback for "key is null" and there must not be one.**
2. **The secret key never leaves the repository.** Stored outside the repo and the webroot (`chmod 600`), `.gitignore` contains `*.key`, and a test (`UpdateTrustChainTest::testNoSigningKeyInsideRepository`) guards it. Releases are published with `bin/publish-release.sh <key-file>`.
3. **Self-update is opt-in.** `update.enabled` defaults to `false` (`Updater::selfUpdateBlockedReason()`), and the config example documents that. An installation that wants to update itself has to switch it on explicitly. Update *checking* (`checkForUpdates`) stays possible independently, so the panel can still show "update available".

## Consequences

- Publishing a release requires the secret key; without it `publish-release.sh` is useless. **If the key is lost, existing installations can never again be served through the self-update** — which is why the offline copy (password manager plus a second medium) is part of the process.
- Key rotation is not a per-release mandate but an exceptional event: it requires a new version whose `core/version.php` carries the new key, and it affects only installations that have not applied that update.
- The unreachable manifest host is no longer a risk, only a missing convenience: the updater is inert by default, and whoever enables it configures `update.manifest_url` themselves anyway.
- Existing installations that relied on "self-update is on" must set `update.enabled => true`. That is deliberate (a conscious step instead of a silent default) and documented in the changelog.
- The `UpdateTrustChainTest` test is the regression window: a null key, a foreign signature or a `*.key` in the repo makes the suite fail.

## Alternatives (briefly)

- **Bake the key, leave `update.enabled` at `true`** — rejected: assumes the manifest host goes productive immediately and is monitored permanently; neither holds.
- **Set the manifest URL to empty/placeholder** — rejected: takes the release infrastructure out of the documentation although it is built, and turns operating `updates.gestalt.page` into a later one-off decision instead of a configured possibility.
- **Allow unsigned manifests as long as no key is set** (the old state) — rejected: exactly the supply-chain vector the audit named.
- **Remove self-update from the core entirely** — rejected: the mechanics including backup/rollback exist, are tested, and are useful for flat-file sites without git access; the problem was the default, not the feature.
