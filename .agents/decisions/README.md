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
| [0014](0014-test-suite-never-writes-versioned-content.md) | 2026-10-03 | 0014-test-suite-never-writes-versioned-content.md | `accepted` |
| [0019](0019-every-plugin-is-documented-and-portable.md) | 2026-10-25 | 0019-every-plugin-is-documented-and-portable.md | `accepted` |
| [0021](0021-gate-coverage-is-one-tracked-config-list.md) | 2026-10-31 | 0021-gate-coverage-is-one-tracked-config-list.md | `accepted` |
| [0023](0023-first-public-release-is-0-1-0.md) | 2026-11-26 | 0023-first-public-release-is-0-1-0.md | `accepted` |
| [0025](0025-release-ships-what-git-tracks.md) | 2026-11-26 | 0025-release-ships-what-git-tracks.md | ``accepted`` |
| [0031](0031-name-the-layers-core-modules-extensions.md) | 2026-12-04 | Name the layers: Core, Modules, Extensions; the plugin layer becomes the Extensions layer | `accepted` |
| [0032](0032-update-channel-is-the-release-platform.md) | 2026-11-26 | The update channel is a release-platform channel | `Accepted` |
| [0037](0037-module-manifests-may-declare-hook-names.md) | 2026-12-09 | Module manifests may declare their own hook names | `accepted` |
| [0040](0040-module-identity-is-physical-not-namespaced.md) | 2026-12-09 | Module identity is physical: directory, manifest, and registry refusal — not a namespace | `accepted` |
| [0042](0042-core-is-decoupled-not-sized.md) | 2026-12-09 | Core is described by its boundary, not by its size | `accepted` |
| [0047](0047-api-alias-seam-empty-and-retired-endpoints-bind-by-import.md) | 2026-12-11 | The `api/` alias seam is empty and retired; endpoints bind classes by explicit import | `accepted` |
| [0049](0049-every-pull-request-traces-back-to-a-forge-issue.md) | 2026-12-10 | Every pull request traces back to a forge issue | `accepted` |
| [0050](0050-content-format-is-yaml-frontmatter.md) | 2026-12-11 | The content format is YAML frontmatter; hard cut, migrated by one CLI | `accepted` |
