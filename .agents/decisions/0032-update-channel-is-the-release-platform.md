# 0032 — The update channel is a release-platform channel

- **Status:** Accepted
- **Date:** 2026-11-26
- **Deciders:** user + agent
- **Renumbered:** 0027 → 0032 at merge (2026-12-05) — main had assigned 0027–0031 in the meantime; numbers are never reused.

## Context

The self-updater had a complete trust chain and no counterpart: `CMS_UPDATE_MANIFEST_URL`
pointed at `https://updates.gestalt.page/manifest.json`, a host that was never reachable
(0007 and the self-update feature record (ops zone) — REL-2: „kein Release-Prozess, der Updater hat
aktuell kein Gegenstück"). Since 2026-11 the release platform
[`releases.weberruss.studio`](https://releases.weberruss.studio) exists for exactly this
job: products, immutable releases, channels, Ed25519-signed artifacts, audit log, a CI
publishing pipeline and a tested reference client (`wp-plugin/` in that repository).

Two things had to be settled before a channel could be named, and both are recorded here
because they are choices, not details. First, an installation that belongs to the studio
itself must not need a license key — but the platform's `POST /download` answers 401
without a credential even for a public release (`releases.gestalt/app/routes/api.php`,
`auth.caller:runtime`). Second, an update now moves bytes onto a live installation, so what
may and may not be written there is part of the channel design, not an afterthought: what
Git tracks is the release and installation state is never release content (Decision
[0025](0025-release-ships-what-git-tracks.md)) — for the `password` plugin that state is the
gate's `password_hash` in `plugins/*/runtime/config.json`.

## Decision

1. **The release platform is the update source.** Product `cms-gestalt`,
   `platform=generic`, `type=application`. `site/config.php` addresses it through
   `update.platform_url` / `update.product`; the shipped defaults live in
   `core/version.php` (`CMS_UPDATE_PLATFORM_URL`, `CMS_UPDATE_PRODUCT_SLUG`).
   The static manifest is removed: `CMS_UPDATE_MANIFEST_URL`, the `manifest.json`
   fetch and its `.sig`, `bin/sign-manifest.php`. `bin/publish-release.sh` stays — it is
   the publish act of the release-process rule (carried in the ops zone) — but it now publishes to the
   platform instead of writing a manifest.

2. **Releases are public, downloads are anonymously reachable.** Published with
   `access_key=public`, so `GET /api/v1/products/cms-gestalt/releases` answers without a
   credential. The platform change that makes this sufficient — `POST /download` accepting
   an anonymous caller for a public release, with its own per-IP limiter — is a
   precondition owned by the platform repository, not a workaround here.
   `update.license_key` stays available: when it is set, the client sends
   `Authorization: Bearer` and the platform authorizes per license again. That keeps the
   switch to the license model a config line for a project that sells the CMS.

3. **The channel is a client preference matched against the release's channel.**
   `update.channel` is `stable` (default) or `beta`; the client filters the release list by
   its `channel` field and takes the highest version. Which channel a release is in is
   decided by the tag in this repository — `v0.2.0` → `stable`, `v0.2.0-beta.1` → `beta` —
   so a version is assigned to a channel at publish time and never moved by an installation.

4. **The trust anchor stays pinned in the code.** `CMS_UPDATE_TRUSTED_KEYS` is a
   `key_id => base64 ed25519 public key` map. Before a package is applied, its SHA-256 is
   compared against the digest the platform reported **and** the platform's Ed25519
   signature is verified with the pinned key named by `signature.key_id` (the signed
   message is the hex digest, the platform's contract — ADR-008 there). An unknown key id,
   a missing signature or a mismatch is a refusal: the invariant of 0007 („no permissive
   fallback") is unchanged, only its object moved from manifest to artifact.
   `GET /api/v1/keys` is never the authority — the same host serves the key and the bytes.

5. **The product gets its own signing key.** The private half exists only as a CI secret of
   this repository; its public half is registered on the platform. A shared platform key
   would make every product's CI a signing authority for this one.

6. **An update never writes an installation's state.** The artifact carries what Git tracks
   (0025) — including tracked plugin code, which a core update is expected to replace — and
   `Updater::isUserOwnedFile()` refuses the state paths on apply: `content/`, `uploads/`
   (except `uploads/.htaccess`), `site/config.php`, `.env`, the cache and log directories,
   `plugins/.settings.json` and `plugins/*/runtime/*`. The build exclusion and the apply
   refusal are the same rule from both sides, and both have to hold: an apply that trusted
   its package would let a hand-built artifact arm every installation's gate at once.

7. **Version ordering is SemVer-correct.** A channel makes pre-releases reachable, so
   `0.2.0-beta.1 < 0.2.0` must hold; `VersionComparator::compareSemVer()` implements the
   spec ordering (pre-release has lower precedence, build metadata ignored) and the update
   channel uses it. The existing numeric `compare()` is untouched — plugin dependencies
   rely on its behaviour.

Self-update remains opt-in (`update.enabled`, 0007) and remains blocked inside a git
checkout (0015). Checking for updates works either way.

## Consequences

- The platform pull request (anonymous download for public releases) gates the feature end
  to end; until it is merged and deployed, an installation can see an update but not fetch it.
- Public visibility plus anonymous download means the core ZIP is downloadable by anyone who
  asks. For software that only runs under the studio's own roof this is the WordPress-core
  model; it is the door that must not be opened by accident, which is why it is decided here
  in writing rather than falling out of a config default.
- A key rotation means shipping a new `CMS_UPDATE_TRUSTED_KEYS` map to every installation, so
  the map carries both keys during the overlap — an installation cannot learn a new key from
  the host it is verifying.
- A beta installation is promoted to the stable release once it publishes, because stable is
  in the same list and sorts higher; that is intended and is what makes a beta channel useful
  instead of a dead end.

## Alternatives

- **A static signed mirror** (the original `updates.gestalt.page` plan) — no platform change,
  but a second copy of the artifact that `revoke` and the audit log do not reach.
- **A license key per installation** — works today with zero platform change, but for the
  studio's own sites the key is an identifier, not a secret, and rotating it means touching
  every site. Kept as the optional `update.license_key`.
- **Reusing the shared platform key `ws-2026-04`** — no new secret to provision, and one
  compromised CI in any product signs an update every CMS installation would accept.
- **Reusing the 0007 key pair** — fewer keys, but that key lives outside the platform's
  rotation runbook and its secret half is not in the CI where the pipeline needs it.
- **A channel filter on the platform side** — the entitlement hierarchy
  (`level(channel) ≤ level(entitlement)`, ADR-002 there) only has something to enforce once
  callers carry a license; for public releases it would be a parameter that cannot deny
  anything.
