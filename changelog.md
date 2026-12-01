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
- The dev server now runs the endpoint a request names. `router.php` had resolved any `/api/<dir>/<file>.php` to that directory's `index.php`, so under `php -S … router.php` — the command the release process and AGENTS.md tell you to boot — the named file never executed and its auth and permission checks were skipped: `GET /api/pages/show.php?slug=about` answered with the listing from `index.php`. A named `.php` inside the document root is now handed to the server; the handoff is limited to `/api/`, so internal scripts (`/core/update/runner.php`, `/site/config.php`) cannot be made executable through a verification route. Production was never affected (nginx maps the URL to the file) — which is what made this expensive: nothing in the output looked wrong, and it produced a false “verified”.
- The panel design file (`design/cms.gestalt-panel.figcraft`) is carried in the repository as the verified model for UI work (Decisions 0027 and 0028: the design is the model, the code stays the measurement authority). Its six boards — the five screens and the entry editor — were re-drawn from screenshots of the running panel (Playwright, 1440×900) and pixel-diffed against those renders at threshold 97, so a board can be trusted as a reference again; `design/measurements/` carries the reads and the imported icon SVGs, and `design/tokens.from-figcraft.css` is the token bridge regenerated from the file.

### Security
From the full-tree audit of 2026-11-28 (`.agents/audits/2026-11-28-security-audit-full-tree.md`); each fix is red-first tested, the audit record carries the measurements.
- **A page's `template:` value can no longer name a file outside the template directory.** An editor (not only an admin) could set `template: ../../core/version` and have `Router::renderPage()` `require_once` any readable PHP file. Resolved at the sink: `Router::templateFile()` accepts a *name* (`^[a-zA-Z0-9._-]+$`, no `..`) and requires the resolved path to sit inside `SITE_TEMPLATES_DIR` — the rule `Renderer::component()` already applied, now shared by all three render methods.
- **File-endpoint containment compares path segments, not prefixes.** `strpos($realTarget, $realUploadDir) !== 0` also accepted a *sibling* directory whose name starts with the root name, so `folder-delete.php?path=../uploads-backup&recursive=1` recursive-deleted a tree outside uploads. One predicate now, `PathValidator::isInsideRoot()`, separator-correct, refusing an empty root and failing closed on an unresolved path that carries `..`; it also covers the case where `realpath(UPLOADS_DIR)` is `false` on an install without `uploads/` — which had made every path look inside.
- **API token verification no longer hashes every stored token for one bogus header** (SHA-256 lookup field selects the candidate; measured 903 ms for a single wrong token with 7 stored, under a 100 reads/min limiter).
- **Resource permissions became a real gate rather than a denial of ordinary role rights**, with an exemption map that carries a reason, and 19 endpoints that name a collection, page or entry now ask before touching a file.
- **Login timing no longer answers “does this username exist”** (5.4 ms unknown user vs 184.7 ms wrong password on main; a pad hash is generated once per installation at `0600` — re-measured ratio 0.99).
- **The plugin-upload endpoint enforces CSRF** (`Csrf::require()`, POST-only, rate limit after auth) and calls the installer that exists; the preview key file is `0600` and an old world-readable key is tightened on read.
- **`PathValidator` is armed by default** (`/etc/passwd` used to validate when `init()` had not run), and `.htaccess` now denies `vendor/`, `node_modules/`, `tests/` and the package manifests — the two shipped configs had disagreed about the same files in opposite directions. `bin/check-public-paths.sh` is step 5 of the release process and probes files *inside* protected directories, because the directory refusal was the thing that hid the exposure.
