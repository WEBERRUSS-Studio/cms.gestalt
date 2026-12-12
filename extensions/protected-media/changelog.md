# Changelog — Protected Media

All notable changes to this extension are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/), and the
version follows [SemVer](https://semver.org/).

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