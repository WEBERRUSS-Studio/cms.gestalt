# Changelog — Protected Media

All notable changes to this extension are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/), and the
version follows [SemVer](https://semver.org/).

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