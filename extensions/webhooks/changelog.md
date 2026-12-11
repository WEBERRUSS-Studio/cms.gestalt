# Changelog — webhooks

All notable changes to this extension are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/), this project adheres to [Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-11

### Added
- First release (v1.3 TASK-07): ten content/file lifecycle events made
  subscribable — each delivery is a JSON POST signed with HMAC-SHA256, the
  payload normalized (ids/slugs/titles, never object graphs, never absolute
  paths). Management through the extensions card (`panel.php` + `api.php`,
  auth + permission + CSRF + rate limit), the secret answered once. The
  delivery budget answers the row's own "delivery blocks the request" risk
  honestly: bounded per attempt and per request, skipped deliveries logged.
- Notes: generic — no project values; per-site values live in
  `runtime/config.json` (gitignored, refused at the URL layer by
  `extensions/.htaccess` since core #192). The auto-queue the old sketch
  imagined does not exist in this product and this package does not fake
  one.
