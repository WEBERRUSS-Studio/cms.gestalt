# Changelog — Default Design

All notable changes to this extension will be documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.0.0] - 2026-12-14
### Added
- The product's starter design, extracted from `site/` into the first real
  design extension (DES-06, Decision 0067): the 16 page templates, the 7
  components and the whole `css/` tree ride the manifest `templates`,
  `components` and `assets` keys. `default_activated` makes the design answer
  on a fresh install — the default fires only for packages on the operator's
  trust list (`extensions.verified`), and `ext:deactivate` is the rollback.
- Font URLs inside the stylesheets were relative to the old root `css/`
  location and resolved to a path nothing served (latent 404, measured while
  moving); they are now relative to the package and answer.
