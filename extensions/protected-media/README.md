# Protected Media

Token service for protected media: signs per-file URLs and manages revocable
audience links, so the gated media endpoint is the only door to the protected
tree.

This slice ships the signing/verification library (MEDIA-03 of the protected
media campaign). The endpoint (`media.php`, MEDIA-04), the render rewrite
(MEDIA-05), the derivatives (MEDIA-06), the protect/unprotect tooling
(MEDIA-07) and the bypass battery (MEDIA-08) follow on their own rows. The
contract every row implements against is
[`docs/protected-media.md`](../../docs/protected-media.md); the decision is
[0057](../../.agents/decisions/0057-protected-media-is-an-extension-with-signed-urls.md).

## What it does

The library issues and verifies signed media URLs — the Preview token shape
(`<expiry-unix>.<hmac-sha256>`, `hash_equals`, a 0600 runtime key) — and
manages revocable per-audience links stored as hashes only (argon2id via the
house `Auth::hash` pattern). The `auth_mode` decision (`signed | session |
either`) is one pure method the endpoint consumes. **Protection means no
unauthenticated fetch and no search indexing — explicitly not DRM** (the
decision records the non-goals: no watermarking, no referer checks, no
per-file ACLs, no transcoding).

Nothing in this slice serves HTTP: the endpoint is the next row. Deactivated
means inert — the loader never reaches this lib, and the endpoint answers 404
without it.

## Install

Copy or ZIP upload into `extensions/`, then activate in the panel. Activation
arms nothing: the service is lazy — the runtime tree (signing key, audience
store, and the deny guard that travels with it) is created at first use. The
protected storage root (`uploads/protected/`) is refused by both shipped
server configs (MEDIA-02); this extension is the door that reads it.

## Configuration

| Key | Type | Default | What it does | Where to change it |
| --- | --- | --- | --- | --- |
| `protected_dirs` | list | `[]` | Directories under the uploads root that are protected (directory scope in v1; per-file ACLs are a recorded non-goal) | site config / panel settings |
| `auth_mode` | `signed` \| `session` \| `either` | `signed` | The door: the signature (default), a covered password-gate session, or either | site config / panel settings |
| `link_ttl` | int (seconds) | `3600` | Signed-URL lifetime; bounds 60 s … 604800 s (1 min … 7 days) | site config / panel settings |
| `audience_ttl_max` | int (seconds) | `604800` | Cap for audience-link TTLs; floor 60 s, ceiling 31536000 s (1 year) | site config / panel settings |

Committed defaults live in `config.json` (portable — a fresh install protects
nothing until told); per-site values live in the machine-local
`runtime/config.json` (never committed). Every write goes through one
settings gate (`updateConfig()`) that validates types and ranges.

## Library surface

- `TokenService::sign(path, ttl?, now?)` → `{e, s}` — the URL pair; the
  signature binds path to expiry.
- `TokenService::verify(path, e, s, now?)` → `valid | expired | invalid` —
  shape → signature → expiry, in that order: a tampered token that is also
  expired reports `invalid` (403 upstream), `expired` (410) is reserved for
  well-formed signatures.
- `TokenService::rotateKey()` — the documented operator act: every
  outstanding signed URL dies. Stated, not hidden.
- `TokenService::createAudience(label, ttl?)` / `listAudiences()` /
  `revokeAudience(id)` / `verifyAudienceToken(token)` — audience links: the
  token is returned once, stored as a hash only; revocation fails links
  immediately and rotates no file signature. (The panel card that drives
  issuance and revocation is a handoff: the library methods are the seam it
  consumes.)
- `TokenService::resolveAccess(mode, signatureOk, gateAuthed)` — the one pure
  auth_mode decision; an unknown mode fails closed.
- `TokenService::gateSessionAuthed()` — the read-only coupling to the password
  gate: the gate answers through its own public API; no gate logic is copied
  and no stamp re-implemented. Without the gate loaded there is no covered
  session — session mode denies, fail closed.

## Hooks used

None in this slice. The render rewrite (MEDIA-05) registers `page.html` and
`content.markdown`; the manifest's hooks block arrives with it.

## Endpoints

None in this slice. The endpoint (`media.php?f=&e=&s=`, MEDIA-04) is the first
runtime consumer; its gate status is decided in the spec: in the default mode
it must answer **without** a gate session — the signature is the door — so it
is listed in the password gate's `public_paths` (Decision 0019 rule 2).

## CLI

None yet — the protect/unprotect tooling (MEDIA-07) owns the CLI surface.

## Known limits

- **No DRM.** An authorized viewer can screenshot and download; protection
  means no unauthenticated access and no search-engine indexing. Watermarking
  is out of scope by decision.
- Directory scope only (`protected_dirs`); per-file overrides are a recorded
  non-goal.
- The signing key is machine-local: rotation kills every outstanding URL, and
  a second machine needs the same key to verify (there is no key exchange —
  named, not solved).
- Audience verification is a hash scan over the store (one link per audience;
  the family-link case). A store of thousands of audiences would want an
  index — not built, not assumed.
- The canonical signature string (`path/expiry`) is pinned by the test suite,
  not by prose; a consumer that re-implements signing outside this library
  breaks the binding.