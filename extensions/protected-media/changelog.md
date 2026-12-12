# Changelog — Protected Media

All notable changes to this extension are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/), and the
version follows [SemVer](https://semver.org/).

## [0.5.0] - 2026-12-12

### Added

- The bypass battery + live verification (MEDIA-08): the plan's seven shapes
  as one named test each (`BypassBatteryTest`) — direct storage URL, unsigned
  403 + expired 410 with the full header set, tampered path/signature/expiry
  (traversal, encoding, null-byte, case), crawler simulation, Range slices on
  audio/video fixtures, the panel read path, public byte-identity — plus the
  wire-wiring pin the live battery caught (below). The live battery probed a
  running server on two shapes (Apache on the dev host's worktree route;
  nginx with the shipped config in containers): storage refused (original +
  derivative), endpoint unsigned/expired refused with the no-index set and an
  empty body, fresh signature serves the stored bytes, every decision logged
  without signature material.
- The panel settings card (MEDIA-08): `panel.php` (standalone + fragment) +
  `api.php` — the single write gate (admin permission, CSRF on every write,
  rate limit; emission the one path): access rules (auth_mode, link_ttl,
  audience_ttl_max, the protected-directory manager through the one
  validator) and audience links (create → token once, list, revoke). The card
  auto-detects through the extensions API — no core change.

### Fixed

- The endpoint's wire require set lacked `core/helpers.php`: every logged
  decision fataled after the headers (`site_config_file()` undefined — the
  audit log runs before serving), so over the wire the signed body never
  served and refusals carried error HTML instead of their empty body. Caught
  by the live battery on the Apache worktree route (2026-12-12); pinned by
  `BypassBatteryTest::testTheWireRequireSetCarriesTheLogPathDependency`,
  which replays the endpoint's own require set in a fresh process.

## [0.4.0] - 2026-12-12

### Added

- The protect/unprotect tooling (MEDIA-07): `cli/gestalt media:protect` /
  `media:unprotect` (`--scope=<dir> [--dry-run]`) — the operator door that
  makes a scope protected (or releases it again). One real run moves the
  files (hash-verified before/after, item-level containment, collisions
  refused by name and never overwritten, failures stopping the run before
  references move, the re-run converging), rewrites every content reference
  through the shipped save paths (`Entry::save()` / `Page::save()` — every
  rewrite carries a revision; the pre-write snapshot is the undo history;
  unchanged documents are not saved, no empty-revision churn), registers the
  scope in `protected_dirs` (a site config that shadows the write is named in
  the report), and postchecks: every moved file is refused by the endpoint
  without a signature, in-process. Unprotect is the same tool backwards and
  says in plain words that the scope is publicly served again.
- The tool library (`lib/scope-tool.php`, `lib/scope-move.php`): `ScopeTool`
  (validate/move/rewrite/register/postcheck orchestration, one report shape),
  `ScopeMover` (the hash-verified move with husk pruning + the in-process
  postcheck). The reference rewrite is a **seam** (Decision 0031 § 2): the
  extension declares the `hits`/`rewriter` contract, the transport wires
  `gestalt\ContentReferenceRewriter` — the content domain owns the save paths,
  the extension never reaches a module's classes (`CoreBoundaryTest` proved
  the first placement wrong, the gate did its job).
- The rewriter's reference shape carries the trailing slash: a near-prefix
  scope (`gallery2` next to `gallery`) is never touched. Legacy
  `content/pages/*.md` documents have no save path — reported by name, never
  silently rewritten or silently skipped.
- 17 tests (12 library + 5 command doors): dry-run writes nothing; real run
  moves + rewrites frontmatter and Markdown references; revisions are the
  undo history; second run is a no-op with zero revision churn; unprotect
  round-trips; a planted moving-failure is reported by name and the rest
  completes; the direction flip, the collision guard, husk pruning, failure
  containment, the save-path bypass, registration, the postcheck, the scope
  gate, dry-run and the needle boundary are mutation-proven (12/12 caught).

### Notes

- The MEDIA-06 note assigned "the panel's protected-file workflow" to this
  row; the row's acceptance criteria carry no panel surface, and MEDIA-08
  carries the panel settings card (protected dirs + audience links). The
  record is reconciled here so no sentence dangles: the panel workflow is
  MEDIA-08's ship, and the thumbnail-endpoint widening MEDIA-06 named as
  "its own row" is named in the row's PR for the operator to open or fold.
- The rollback story, as the spec's own wording defines it: revisions are the
  undo history (stated in every report), and unprotect is the inverse act.

## [0.3.1] - 2026-12-12

### Added

- Derivatives parity (MEDIA-06), recorded: the in-tree generator writes beside
  the original, so a protected original's derivative lands inside the protected
  mirror by construction and rewrites like any protected reference; the public
  derived dirs (`.thumbs/`, `.image-variants/`) are public named exceptions
  generated by an out-of-repo pipeline — no in-tree PHP writes them; no second
  generator (a responsive-variants generator, if it arrives, gets hooked, not
  forked). The README carries the section; the test battery pins the routing
  both ways (byte-exact path assertions) plus the no-leak pins (JSON responses
  never carry rewritten content; `page.html` is the only registered seam).
- Known limit named (measured): the panel's thumbnail endpoint is flat-only —
  the media browser lists `protected/<scope>` subdirs but the endpoint cannot
  reach files inside them; widening it is a core-endpoint change and its own
  row (the MEDIA-02 precedent), and the panel's protected-file workflow is
  MEDIA-07's scope.

## [0.3.0] - 2026-12-12

### Added

- The render rewrite (MEDIA-05): the `page.html` hook rewrites every in-scope
  media reference in a rendered response to a freshly signed endpoint URL —
  DOM-based (parse, walk `img`/`audio`/`video`/`source` + `poster`), never
  string-replace, so a protected path appearing as text is never mangled.
  Public references pass through byte-identical; the filter is idempotent
  (an already-signed URL is not a portable reference) and answers `null`
  when nothing changed.
- The reference shape is the FileUrls contract: stored references are
  portable (`/uploads/<scope>/<file>`, root-absolute); panel-inserted URLs
  carrying the install base are normalized by stripping exactly that base.
- The config gate widened: `protected_dirs` entries must live under the
  protected root (`protected` or `protected/...`) — an entry outside it
  could never be served by the endpoint and would mint dead links.
- `content.markdown` deliberately NOT registered — measured: every
  `Str::markdown()`/`Field::html()` call site lands in a page response that
  passes through `page.html`; no feed/RSS/JSON context renders markdown
  outside it. The row records the decision either way; the rewrite is
  idempotent, so adding the hook later collides with nothing.

### Notes

- The rewrite never probes the filesystem (the row's performance shape): a
  protected reference whose file is missing is signed like any other; the
  endpoint's 404 is the visible failure, logged there. The only "leave the
  original" failure is a `sign()` refusal — no half URL, no render exception.
- Full-page caches must not freeze signed URLs — see the cache-TTL guidance
  in the README.

## [0.2.0] - 2026-12-12

### Added

- The gated media endpoint (`media.php`, MEDIA-04): the only door to the
  protected tree. Verification order — token/session decision (0.1.0's
  service) → path resolution inside `uploads/protected/` → existence →
  range. Refusals (400/403/404/410) carry no body and never disclose a
  path; a well-formed expired signature answers 410, the de-indexing signal.
- The full header contract on EVERY response, denial included:
  `X-Robots-Tag: noindex, nosnippet, noarchive, noimageindex`,
  `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`,
  `Cross-Origin-Resource-Policy: same-origin`.
- Range support (RFC 9110): single ranges answer 206 with `Content-Range`,
  suffix ranges count from the end, over-long ranges clamp; malformed,
  multi-range and reversed specs are ignored (the full 200 answers);
  unsatisfiable ranges answer 416.
- Streaming serving — fopen/fread chunks under a pinned memory ceiling,
  never a whole-file read (audio/video seeking).
- The travelling guard (MEDIA-04 criterion 5, the C23 lesson): the
  extension writes `Require all denied` into the protected tree at
  activation and at endpoint boot; a guard that stopped denying is
  rewritten. nginx ignores `.htaccess` — there the shipped core config
  (MEDIA-02) carries the deny half.
- Inert means inert (criterion 6): deactivated ⇒ 404 with the full header
  set; the guard stays, files stay unreachable rather than becoming public.

## [0.1.0] - 2026-12-12

### Added

- The token service (MEDIA-03, Decision 0057): per-file signed URLs in the
  Preview shape (`<expiry-unix>.<hmac-sha256>`, `hash_equals`, 0600 runtime
  key with the touch → chmod → write custody order, tightened on read),
  revocable per-audience links stored as hashes only (argon2id via the house
  `Auth::hash` pattern), key rotation as a documented operator act, and the
  one pure `auth_mode` decision (`signed | session | either`, fail closed on
  an unknown mode) with the read-only password-gate session seam.
- The settings gate (`updateConfig()`): one validator for every write path —
  `protected_dirs`, `auth_mode`, `link_ttl` (60 s … 7 d), `audience_ttl_max`
  (floor 60 s, ceiling 1 year).
- The runtime tree carries its own deny guard at first use (the C23 lesson —
  the guard travels), on top of the shipped configs' deny of every package's
  runtime/ (MEDIA-02).
- The test battery (24 tests): sign/verify round-trip, the tamper matrix
  (path, expiry, signature, case), the expiry boundary (valid at `e-1`,
  invalid at `e`), key custody (0600 from the first byte, tightened on read,
  rotation kills outstanding URLs), audience create/list/revoke/verify
  (hashes only, revocation immediate, file signatures untouched), the
  auth_mode matrix, the config gate, the travelling guard, and the log
  tripwire (no `Log::` call names signature material).

### Notes

- Generic, product-worthy: this extension lives in the core master
  (`cms.gestalt` `extensions/`). No project values are baked in — the
  directory scope, the door mode and the TTLs are config.
- The endpoint (`media.php`), the render rewrite, the derivatives, the
  protect/unprotect tooling and the bypass battery are later rows of the
  campaign; this slice is the library they consume.