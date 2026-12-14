# Changelog — Demo Design

All notable changes to this extension will be documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.0.2] - 2026-12-14
### Added
- `"assets": ["css"]` in the manifest (DES-05, Decision 0067 R3): the static export now collects declared package asset roots instead of a hardcoded list — this reference design is the dogfood, its stylesheet rides every freeze that has the design active.

## [1.0.1] - 2026-12-13
### Changed
- Renamed from `demo-theme` to `demo-design` (Decision 0066: a design extension, not a theme) — directory, slug, display name, stylesheet and CSS classes. Pre-release rename; no installation migrates.

## [1.0.0] - 2026-12-11
### Added
- Initial release: the shipped theme reference (v1.3 TASK-14) — a `templates` manifest directory overriding `news-item`, with one package-served stylesheet. Inert when deactivated.
