# Design Decisions

One Markdown file per design decision — ADR style (Architecture Decision Records).
Numbers strictly increasing and never reused; records are immutable — a change is a
new record, never an in-place edit.

## Index

| Nr | Date | Decision | Status |
| ---- | ------ | -------------- | -------- |
| [0002](0002-feature-pr-workflow.md) | 2026-09-09 | Feature branches + PRs for all work | `superseded by 0004` |
| [0004](0004-merge-into-main.md) | 2026-09-09 | Merge feature PRs into main (retire main-development) | `accepted` |
| [0006](0006-no-plugin-marketplace.md) | 2026-09-09 | No plugin marketplace | `Accepted` |
| [0007](0007-update-manifest-signing-required.md) | 2026-09-15 | Update manifest signature is mandatory, self-update is opt-in | `Accepted — the invariants still hold; the mechanism (static manifest + `manifest.json.sig`) was replaced by Decision 0032 — internal record, not published — (signature over the artifact, source: the project's own release platform). The scripts named here, `bin/sign-manifest.php` and `bin/publish-release.sh`, no longer exist.` |
| [0008](0008-penpot-sync-workdir-never-committed.md) | 2026-09-21 | The Penpot sync working directory is never repository content | `Accepted` |
| [0010](0010-plugins-template-code-free.md) | 2026-09-29 | Plugins deliver behaviour without template code | `Accepted` |
| [0011](0011-agentic-cms-learning-loop.md) | 2026-09-29 | cms.gestalt as an agentic CMS: `.agents/` is the learning-loop point | `Accepted` |
| [0012](0012-spacing-ladder-variables-and-optical-corrections.md) | 2026-10-01 | Numeric values: variable before literal, ladder grid, optical corrections individually | `Accepted` |
| [0014](0014-test-suite-never-writes-versioned-content.md) | 2026-10-03 | A test run never writes into versioned content | `accepted` |
| [0019](0019-every-plugin-is-documented-and-portable.md) | 2026-10-25 | Every plugin is documented to be publishable, and its switch is the contract | `accepted` |
| [0021](0021-gate-coverage-is-one-tracked-config-list.md) | 2026-10-31 | What the gate covers is one tracked config list — and a deploy-time key never lands in machine-local state | `accepted` |
| [0022](0022-stay-under-1.0-until-first-public-release.md) | 2026-11-25 | The project stays under 1.0 until the first public release | `superseded by [0023](0023-first-public-release-is-0-1-0.md) — the reset and its measured facts stand; the number rule ("`1.0.0` is the first number to be published") does not. The first public release is `0.1.0`.` |
| [0023](0023-first-public-release-is-0-1-0.md) | 2026-11-26 | The first public release is 0.1.0 — that is the number being worked toward | `accepted` |
| [0024](0024-0-1-0-ships-the-current-tree.md) | 2026-11-26 | `0.1.0` ships the current tree; the v1.3 board is not part of it | `accepted` |
| [0025](0025-release-ships-what-git-tracks.md) | 2026-11-26 | A release ships what Git tracks — and an update never writes an installation's state | `accepted` |
| [0026](0026-plugin-minimum-defaults-to-first-public-release.md) | 2026-11-26 | Ein Plugin ohne deklariertes Versionsminimum meint das erste öffentliche Release | `accepted` |
| [0031](0031-name-the-layers-core-modules-extensions.md) | 2026-12-04 | Name the layers: Core, Modules, Extensions; the plugin layer becomes the Extensions layer | `accepted` |
| [0032](0032-update-channel-is-the-release-platform.md) | 2026-11-26 | The update channel is a release-platform channel | `Accepted` |
| [0033](0033-purge-credential-history.md) | 2026-12-06 | The credential-bearing history of `site/config.php` is purged, not carried | `accepted` |
| [0034](0034-sanitising-policy-is-single-and-dependency-free.md) | 2026-12-07 | The HTML sanitising policy is single, and it carries no dependency | `accepted` |
| [0035](0035-content-field-is-markdown-not-html.md) | 2026-12-07 | A content field is Markdown; it is not an HTML field | `accepted` |
| [0036](0036-same-field-concurrency-is-last-write-wins.md) | 2026-12-08 | Same-field concurrent saves are last-write-wins, with revision recovery | `superseded by 0063` |
| [0037](0037-module-manifests-may-declare-hook-names.md) | 2026-12-09 | Module manifests may declare their own hook names | `accepted` |
| [0038](0038-api-alias-seam-is-accepted-shrinking-debt.md) | 2026-12-09 | The `api/` alias seam is accepted debt with a shrinking baseline | `superseded by [0047](0047-api-alias-seam-empty-and-retired-endpoints-bind-by-import.md) (the seam was emptied to zero and its mechanism removed — the debt this record accepted is paid)` |
| [0039](0039-privilege-is-stated-and-tested-not-a-manifest-marker.md) | 2026-12-09 | Privilege of the password gate is stated and tested, not a manifest marker | `accepted` |
| [0040](0040-module-identity-is-physical-not-namespaced.md) | 2026-12-09 | Module identity is physical: directory, manifest, and registry refusal — not a namespace | `accepted` |
| [0041](0041-published-mirror-is-never-attached.md) | 2026-12-09 | The published mirror is never attached inside the served root | `accepted` |
| [0042](0042-core-is-decoupled-not-sized.md) | 2026-12-09 | Core is described by its boundary, not by its size | `accepted` |
| [0043](0043-static-analysis-sees-api-seam-is-read-not-mirrored.md) | 2026-12-10 | The static-analysis surface includes `api/`; the alias seam is read, not mirrored | `accepted` |
| [0044](0044-hook-registry-lists-only-names-that-fire.md) | 2026-12-10 | The hook registry lists only names that fire; a hook name is spelled by a constant, not a string | `accepted` |
| [0045](0045-html-escaping-has-one-sink-and-one-dialect.md) | 2026-12-10 | HTML escaping has one sink, and its dialect is PHP's own default | `accepted` |
| [0046](0046-third-party-ci-actions-are-vendored-not-fetched.md) | 2026-12-09 | Third-party CI actions are vendored, not fetched at job time | `accepted` |
| [0047](0047-api-alias-seam-empty-and-retired-endpoints-bind-by-import.md) | 2026-12-11 | The `api/` alias seam is empty and retired; endpoints bind classes by explicit import | `accepted` |
| [0049](0049-every-pull-request-traces-back-to-a-forge-issue.md) | 2026-12-10 | Every pull request traces back to a forge issue | `accepted` |
| [0050](0050-content-format-is-yaml-frontmatter.md) | 2026-12-11 | The content format is YAML frontmatter; hard cut, migrated by one CLI | `accepted` |
| [0052](0052-one-api-response-path-the-jsonapi-helpers-emit.md) | 2026-12-11 | One API response path: the `jsonApi*` helpers emit; the other idioms retire under a ratchet | `accepted` |
| [0053](0053-the-markdown-subset-is-frozen.md) | 2026-12-11 | The Markdown subset is frozen — tables, fenced code, blockquotes and nested lists stay refused | `accepted` |
| [0054](0054-skill-ids-carry-the-product-name.md) | 2026-12-11 | Skill IDs carry the product name of the series; the design skill is tool-agnostic | `accepted` |
| [0055](0055-the-storage-seam-stays-open-for-a-database-driver.md) | 2026-12-11 | The storage seam stays open for a database driver; identity is not a path | `accepted` |
| [0056](0056-mcp-is-an-editorial-interface.md) | 2026-12-12 | MCP is an editorial interface; the catalog is normed before any endpoint | `accepted` |
| [0057](0057-protected-media-is-an-extension-with-signed-urls.md) | 2026-12-12 | Protected media is an extension with signed URLs as the default door; not DRM | `accepted` |
| [0059](0059-extensions-are-managed-from-the-terminal.md) | 2026-12-13 | Extensions are managed from the terminal: install/toggle/remove live on the CLI/harness layer, the panel keeps list + settings only | `accepted` |
| [0060](0060-managed-mode-is-installation-level-the-operator-is-a-channel.md) | 2026-12-13 | Managed mode is installation-level (`site/managed.php`), the operator is a channel (`cli/gestalt`), not a role; structure + update mutations leave the panel in managed mode, content stays free | `accepted` |
| [0061](0061-static-export-is-a-product-surface.md) | 2026-12-13 | Static export is a product surface: the manifest format is versioned (semver — breaking = major, additive = minor), the lossy list is normative per profile; v1 freezes public sites only (the protected-freeze honesty clause); the manifest never carries secrets | `accepted` |
| [0063](0063-save-conflicts-are-visible.md) | 2026-12-13 | Save conflicts are visible: a same-field collision at a wire door answers 409 with the current state (strong per-locale version token + per-field fingerprints over the canonical serialization, checked inside the write lock); missing token → 400; required from day one, no legacy-LWW window; C55's different-field merge and the revision-before-write survive in force; the conflict dialog (keep editing / load theirs / overwrite) and the autosave pause are the decided UX | `accepted`, supersedes 0036 (wire doors) |
| [0062](0062-the-protected-freeze-is-a-host-auth-precondition.md) | 2026-12-13 | The protected freeze is a host-auth precondition, never application-level: the format's profile set stays `{public}`; a frozen protected site's protection is the host's (basic-auth, named as such); protected media does not ride the freeze (0057's signed URLs are live-system); the children's-book vertical is the revisit clause | `accepted` |
| [0064](0064-update-trust-anchor-is-operator-owned.md) | 2026-12-13 | The update trust anchor is operator-owned (additive): the code pin (`CMS_UPDATE_TRUSTED_KEYS`) stays the product's official anchor; `site/update-trust.php` (CLI-only, outside every panel write path — 0060's pattern) adds an operator key; resolution is a union that fails closed on a key_id collision; no suppression, 0032's rotation overlap, the file joins backups | `accepted` |
| [0067](0067-design-extensions-resolve-at-runtime-under-a-site-contract.md) | 2026-12-13 | Design extensions resolve at runtime under a site contract: `site/` = identity, an overlay not a fork, enforced by a CI tripwire; the runtime form holds under five conditions (one-sentence precedence chain, server-level guard rule, manifest-declared export roots, activation never copies files, contract-as-test); staging is a site, not an environment (staging-first, strictly one-way content pull, preview token minted at the operator door); the operator-artifact form rejected with costs as the pilot's fallback | `accepted` |
| [0068](0068-rate-limiter-fails-open-with-a-bounded-alarm.md) | 2026-12-14 | The rate limiter fails open when the counter store fails — availability first, the panel's other gates still stand — but never silent: a named `[RATE-LIMIT]` alarm, bounded one per window with the suppressed count carried forward, the line names store path and reason and never client data | `accepted` |
| [0069](0069-password-rotation-kills-stale-credentials.md) | 2026-12-14 | Password rotation kills stale credentials: the auth door compares the session's password stamp (one place; nulls a bounded legacy seam), tokens die by removal and the answer names them, an admin reset kills the target user's sessions and tokens and now stamps the change | `accepted` |
| [0070](0070-uploads-answers-csp-none-and-nosniff.md) | 2026-12-14 | Uploaded SVG keeps its external https: references (product feature, the sanitizer boundary stands) — but both shipped server configs answer every static uploads/ response with CSP default-src 'none' + nosniff, narrowing the direct-open path where the harm measured; the generated directories ride the same posture | `accepted` |
| [0071](0071-a-shipped-package-may-ask-for-activation-only-the-trust-list-grants-it.md) | 2026-12-14 | A shipped package may ask for activation (`default_activated`, boolean-gated, module-blocklisted) but only the operator's trust list grants it; explicit state always wins; resolved activation state is the only gate — wiring and registries no longer read the raw settings file | `accepted` |
| [0072](0072-the-010-update-story-git-deploy-primary-channel-promised.md) | 2026-12-14 | The 0.1.0 update story: git-deploy is the primary day-one path; the signed channel is promised with named prerequisites (anchor, first artifact, drill, public endpoint); install-time sentence in README + runbook; roadmap's minisign drift corrected to Ed25519-over-SHA-256 | `accepted` |
| [0073](0073-api-wire-no-prefix-stability-contract-named-public-surface.md) | 2026-12-14 | The API wire: no version prefix — a written stability contract within a major line (deprecations get a changelog cycle, the panel moves first); an 18-endpoint named allow-list is the public surface, the rest is panel surface, ops endpoints are not public at all; extensions consume PHP services, never their own HTTP wire | `accepted` |
