# Protected media — the normed spec

**Status:** normed 2026-12-12 by Decision
[0057](../.agents/decisions/0057-protected-media-is-an-extension-with-signed-urls.md).
This is the contract the MEDIA rows (ops board `.agents/tasks/media/`,
MEDIA-02…08) implement against — a reader who has seen no other session can
state the storage rule, the token contract and the header set from this
document alone.

Protected media: originals leave the publicly served `uploads/` tree into a
server-denied storage root, and every render rewrites protected references to
signed, expiring URLs served by one endpoint. **Protection means no
unauthenticated fetch and no search-engine indexing — explicitly not DRM** (an
authorized viewer can still screenshot and download; watermarking is out of
scope by decision).

## 1. Storage rule

- Protected originals live under `uploads/protected/<scope>/…`, a root **both
  shipped server configs deny** (`nginx.conf` deny block + the `.htaccess`
  rewrite rule, pinned by `HtaccessSyntaxTest` against the probe list — the
  MEDIA-02 seam), **and** the extension writes its own deny guard (`.htaccess`)
  into the tree whenever it creates the root, so any install carries the guard
  in the tree (the C23 lesson — the guard travels). Denied twice, on purpose:
  the shipped configs decide on nginx (where in-tree `.htaccess` is ignored),
  the in-tree guard decides on Apache (where a parent guard is not final).
- **The endpoint is the only door.** Every read resolves through
  `PathValidator` inside the protected root; traversal shapes are test pins
  (§ 8), not hopes.
- Derivatives (thumbs, image variants) of protected originals are generated
  **inside the protected tree** (`uploads/protected/<scope>/.variants/…`) —
  never into the public `uploads/.image-variants/` / `uploads/.thumbs/` dirs,
  and served only through the endpoint.
- Scope is directory-level: `protected_dirs` (config, § 5) lists directories
  relative to the uploads root. Per-file overrides are a v1 non-goal (§ 9).

## 2. Endpoint contract

`GET /extensions/protected-media/media.php?f=<scope/file>&e=<expiry>&s=<hmac>`

An extension-owned endpoint (the password/webhooks precedent — a real file, no
rewrite involved), inert while the extension is deactivated (deactivated = 404,
the switch contract). Verification order, each step a named pin:

| # | Condition | Answer |
| --- | --- | --- |
| 1 | Extension deactivated | **404** (inert — nothing about the root leaks) |
| 2 | `f` missing or the request malformed | **400** |
| 3 | Path not contained in the protected root (traversal, encoded traversal, null byte, case variants, outside the root) | **403** + the full header set (§ 4) |
| 4 | Signature missing, or tampered (path/signature/expiry swapped) | **403** + the full header set |
| 5 | Signature well-formed but expired | **410** + the full header set (the de-indexing signal) |
| 6 | Audience/session check (per `auth_mode`, § 5) fails | **403** + the full header set |
| 7 | File not found inside the root | **404** + the full header set |
| 8 | All checks pass | **200** (or **206** under `Range`, § 6) + the full header set |

No special-casing of crawler user-agents: the signature *is* the door — a
crawler without one is denied like everyone else.

## 3. Token contract

- **Format:** `<expiry-unix>.<hmac-sha256>` — the `Preview` shape
  (`core/security/preview.php`), verified with `hash_equals`.
- **What the signature binds:** the path (`f`) to the expiry (`e`) — neither
  can be swapped without invalidating the other. The exact canonical string is
  pinned by MEDIA-04's tests, not by prose.
- **Key:** `extensions/protected-media/runtime/signing.key` — 32 random bytes
  (hex), generated on first use, mode **0600**, inside the denied runtime tree
  (the shipped configs deny `extensions/*/runtime/`; the package's own
  `runtime/.htaccess` travels with it). Never logged, never exported, never a
  content field. Rotation = generate a new key; URLs signed with the old key
  die — acceptable, and named.
- **TTL bounds:** `link_ttl` (config) — default **3600 s**, bounds
  **60 s … 604800 s** (1 min … 7 days). Pages render per request, so the
  rewrite signs fresh URLs on every view; the TTL only has to cover a view and
  a reasonable sharing window.
- **Audience links:** revocable per-audience tokens (one link per family, the
  children's-book case) stored as **hashes only** in the extension's runtime
  state; issuance and revocation in the panel card (MEDIA-03).

## 4. Header contract — success AND denial

Every response the endpoint emits carries the full set — a denial is exactly
when a crawler must learn not to come back:

```
X-Robots-Tag: noindex, nosnippet, noarchive, noimageindex
Cache-Control: private, no-store
X-Content-Type-Options: nosniff
Content-Disposition: inline
```

`private, no-store` keeps a signed URL out of shared caches; `inline` lets
audio/video play in-page. Protected paths are never listed in `robots.txt` or
sitemaps — they are not filename-reachable at all.

## 5. `auth_mode` (config)

`signed | session | either`, default **`signed`** — the only mode that works
for emailed links and for visitors whose cookie the gate session does not
cover.

- `signed`: the signature is required; the session is ignored.
- `session`: a covered password-gate session serves without a signature; the
  endpoint verifies the session through the gate's own state seam — the
  extension never re-implements the gate.
- `either`: either door works.

**Gate status (Decision 0019 rule 2):** in the default mode the endpoint must
answer **without** a gate session — a visitor legitimately holds none — so
`media.php` is listed in the password gate's `public_paths` (it carries its own
auth: the signature). The README states this per endpoint.

## 6. Range / streaming contract (audio/video)

- `Accept-Ranges: bytes` on success responses.
- `Range: bytes=start-end` → **206 Partial Content** with the correct
  `Content-Range: bytes start-end/total` — seek-safe for `<audio>`/`<video>`.
- Malformed range → **416** (with `Content-Range: bytes */total`) or a full
  **200** per RFC 7233 — either is valid; MEDIA-04 pins one and the pin is the
  claim.
- MIME is sniffed from the file (`finfo`, the house pattern in
  `File::mimeType()`) — never trusted from the client or the extension alone.

## 7. Rewrite seam

Rendered HTML is rewritten through the **existing filters** —
`content.markdown` (field bodies) and `page.html` (the full response, which
catches template-rendered field URLs too). The rewrite is **DOM-based**: parse,
walk `img`/`audio`/`video`/`source` + `poster`, rewrite `src` — never string
replace, so a protected path appearing as *text* in a paragraph is never
mangled. Public references pass through **byte-identical** (pinned). The filter
is idempotent (already-signed URLs pass untouched) and inert while the
extension is deactivated (a non-vacuity test proves absence).

## 8. The bypass battery (the shapes, pinned)

Each shape is a named test before it is a claim (Iron Loop). This list is
carried **verbatim** into MEDIA-08's battery:

1. Direct URL to the protected storage path → refused by server config (probe
   added to `bin/check-public-paths.sh`, pinned in `HtaccessSyntaxTest`).
2. Endpoint without signature → 403 + `X-Robots-Tag`; expired → 410 + header.
3. Tampered path/signature/expiry → 403 (covers `../`, encoded traversal,
   null-byte, case variants).
4. Crawler simulation: no cookie, no signature → denied; with a valid signature
   the file serves but carries the full no-index header set.
5. Range: `Range: bytes=…` on audio/video → 206 correct slice; malformed range
   → 416 or full 200 per RFC, pinned either way.
6. Panel regression: editors still see thumbnails/previews of protected files
   (panel session path untouched).
7. Public files unaffected: unprotected media renders byte-identical URLs.

## 9. Non-goals (stated so they are not assumed)

- **No DRM.** An authorized viewer can screenshot/download — protection here
  means *no unauthenticated access and no search-engine indexing*, nothing
  more. Watermarking is out of scope.
- No hotlink-economics (referer checks) as a protection mechanism: referers are
  forgeable and break legitimate embeds; the signature is the mechanism.
- No per-file ACL matrix in v1 (directory scope + audience links).
- No transcoding pipeline: derivatives are the existing thumbnail/variant
  generators pointed at the protected mirror; audio/video transcoding (HLS
  renditions) is a later row if a vertical demands it.
- No core domain: this is extension behaviour (Decision 0031) with one core
  config seam (the server-config deny rules, MEDIA-02).

## 10. Migration (protect / unprotect)

Moving a file from public `uploads/` into protection is a **content operation,
not a config flip**: references live in frontmatter fields and Markdown bodies
across entries and pages. MEDIA-07 owns the tool — shipped as
`cli/gestalt media:protect` / `media:unprotect` (`--scope=<dir> [--dry-run]`):

- **Dry-run first**: files to move, referencing documents (with hit counts),
  the registration act and the resulting request shape — writes nothing.
- **Move**: hash-verified before/after, item-level containment (a file that
  cannot move is named with its reason, the rest continue); a target that
  exists with different content is a collision, refused by name, never
  overwritten. Move failures stop the run **before** references move; the
  re-run converges, a second protect of an in-place scope reports
  `already protected, 0 moved`.
- **Reference rewrite through the shipped creation/save paths** (never
  hand-written files — the importer rule): every rewrite carries a revision,
  and the pre-write snapshot **is** the rollback history — stated, not
  hidden; documents whose values do not change are not saved. Legacy
  `content/pages/*.md` documents have no save path: reported by name, never
  silently rewritten or silently skipped.
- **Registration**: the scope joins (or leaves) `protected_dirs`; a site
  config that shadows the write is named in the report.
- **Post-condition** (protect only): every moved file is refused by the
  endpoint without a signature, asserted inside the tool's own verification
  step; the static deny of `uploads/protected/` is the shipped server
  configs' half (MEDIA-02), the live probe the bypass battery's (MEDIA-08).

Unprotect is the same tool backwards, and says in plain words that the scope
is publicly served again. **No silent moves.**

## 11. The static-export boundary (EXIT-07)

This board protects the **live** system. A *static export* of a protected site
cannot inherit signed-URL protection: a signature verifies against the live
key through the live endpoint, and an export has neither. What a static export
*can* carry is the host-level half — basic-auth on the storage tree — which
stays the exit board's EXIT-07 decision to own. Live-system protection ≠
static protection; the exit board cites this boundary either way it lands.