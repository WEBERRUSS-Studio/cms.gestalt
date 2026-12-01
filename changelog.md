# Changelog

This file is the human-readable summary of notable changes, features, and fixes. It focuses on what changed and why, not on commit-level detail.

The full technical history lives in Git history and the version history in the code.

## [Unreleased]

The first public release is planned as `0.1.0`; it is not published yet, so this section stays `[Unreleased]` until the publish act.

### Added
- Public source publication: a filtered `published` branch of the same repository carries the GitHub history (`bin/publish-github.sh`), with one allowlist (`bin/publish-paths.txt`) deciding what is public in the install ZIP and in the repository, a content gate for the whole history, and a push guard that refuses private paths anywhere but the private forge.
- Flat-file CMS with Markdown and YAML content, pages, collections, blueprints, revisions, and media management.
- Vanilla JS admin panel and REST API with session-based authentication.
- Plugin system with ZIP uploads (no marketplace).
- Security layer: CSRF, rate limiting, CSP headers, path validation, and input sanitization.

### Changed
- Documentation now separates Git history (technical record) from `changelog.md` (human summary).
- The panel design file (`design/cms.gestalt-panel.figcraft`) is carried in the repository as the verified model for UI work (Decisions 0027 and 0028: the design is the model, the code stays the measurement authority). Its six boards — the five screens and the entry editor — were re-drawn from screenshots of the running panel (Playwright, 1440×900) and pixel-diffed against those renders at threshold 97, so a board can be trusted as a reference again; `design/measurements/` carries the reads and the imported icon SVGs, and `design/tokens.from-figcraft.css` is the token bridge regenerated from the file.
