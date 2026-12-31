# 0098 — The self-updater uses GitHub Releases

- **Date:** 2026-12-31
- **Status:** accepted
- **Deciders:** user + agent

## Context

The previous release platform supplied signature fields that GitHub Releases does not provide. The update source needed to move without weakening the existing pinned-key trust chain or the Stable/Beta and SemVer behavior. This record supersedes the source choice in Decisions 0032 and 0072; their verification invariants remain in force.

## Decision

1. The updater discovers releases through the GitHub Releases API for the configured `owner/repository` (`update.github_repository`, with `update.github_api_url` for the API root). Git/`git pull` remains a separate deployment path and is not the self-updater source.
2. A CMS release has exactly one canonical `gestalt-<version>.zip` asset and one sibling `gestalt-<version>.zip.sig.json` asset. The metadata (format 1) names the version, artifact, SHA-256 digest, key id, Ed25519 signature and `minimum_requirements`. A package without usable metadata is not a downloadable candidate.
3. The tag supplies the SemVer version and channel: a pre-release is `beta`, a final release is `stable`. Beta also reads stable releases. Existing channel filtering and `VersionComparator` ordering remain authoritative.
4. SHA-256 verification and Ed25519 verification over the hexadecimal digest remain mandatory against `CMS_UPDATE_TRUSTED_KEYS` and the operator trust anchor. Missing, mismatched, unknown-key and invalid signatures fail closed; GitHub is not a trust anchor.
5. Asset downloads follow at most four manually validated redirects. Only HTTPS GitHub asset/CDN origins are allowed (loopback HTTP only for the local fixture), and API credentials are never sent to browser-download or CDN URLs. Authenticated releases use the API asset endpoint so a private repository can redirect without forwarding its token.
6. `bin/publish-release.sh` uses a GitHub token with `contents:write`, creates or completes a draft release, uploads both assets, and then publishes it. Creating a tag, creating a release and pushing remain separate owner acts; this implementation does not perform them.

## Consequences

- GitHub API availability and rate limits become update-check dependencies; failures remain visible through the existing stale-cache behavior.
- Every published CMS release needs the signed metadata asset, and key rotation still requires pinned-key overlap in installations.
- The release publisher needs a GitHub token and the existing Ed25519 secret; neither secret belongs in the repository or release assets.

## Alternatives

- Keeping the previous release platform was rejected because its signature fields are not available from GitHub Releases.
- Git/`git pull` was rejected for this self-update path in favor of signed GitHub release assets.
- Unsigned metadata or a permissive verification fallback was rejected: the pinned-key chain is unchanged.
