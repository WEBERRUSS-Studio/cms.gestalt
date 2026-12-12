# 0057 — Protected media is an extension with signed URLs as the default door

**Date:** 2026-12-12
**Status:** accepted
**Deciders:** maintainer (the board plan 2026-12-11, the audit § 6 children's-book
vertical) + agent (measurement, spec, record)
**Related:** [0010](0010-plugins-template-code-free.md) (zero template code — the
extension delivers through hooks),
[0019](0019-every-plugin-is-documented-and-portable.md) (every extension is
documented; its switch is the contract; every endpoint states its gate status),
[0031](0031-name-the-layers-core-modules-extensions.md) (the three pillars — Core
knows shapes, never names; the core seam is its own core PR),
[0039](0039-privilege-is-stated-and-tested-not-a-manifest-marker.md) (privilege is
stated and tested), the ops board `.agents/tasks/media/` (MEDIA-01…08), the exit
board's EXIT-07 (the protected-freeze decision this record supplies Option B to),
[`docs/protected-media.md`](../../docs/protected-media.md) (the normed spec every
MEDIA row implements against)

## Context

Media protection was assessed on 2026-12-11 (plan § 1, measured table) and the
consequence is blunt: **today's "protected" protects HTML pages only.**

- Media lives under `uploads/` and is served **statically by the web server**
  (unique-suffix names, one-year immutable cache). A direct media URL
  bypasses every PHP gate: knowing or guessing an `uploads/…` URL returns the
  file with no session, no token, no `X-Robots-Tag`. Measured: no
  `X-Robots-Tag` exists anywhere in core/api/site (grep 2026-12-11) — a search
  engine indexes protected-looking media as freely as any public file.
- The `password` extension gates frontend *pages* in PHP before routing; it
  never loaded into the panel/API path, and it cannot gate a static file the
  server hands out directly.
- The signed-token mechanism is proven in-tree: `Preview`
  (`core/security/preview.php`) — `<expiry>.<hmac-sha256>`, key file mode 0600,
  `hash_equals` verify, 900 s TTL. The shape needs no invention.
- Extension-owned endpoints outside the page gate are an established pattern
  (`extensions/password/`'s own login/api entries; `extensions/webhooks/api.php`
  — a real file, no rewrite involved).
- The per-package state precedent exists: `extensions/*/runtime/` is denied in
  both shipped configs, and each package writes its own `runtime/.htaccess` —
  the guard travels with the package (the C23 lesson).
- The audit § 6 vertical demands it concretely: a children's-book site with
  protected images and video, no search indexing, per-family audience links.

The alternatives the decision weighed: **gate the pages only** (rejected — the
measured bypass: the embedded files stay public), **host basic-auth on the
storage tree** (rejected as the default — it breaks embeds, emails and the
per-family audience case, and it is the static-export half's mechanism, owned by
EXIT-07), **core-managed media domains** (rejected by Decision 0031 — Core knows
shapes, never names; a media-protection domain is extension behaviour).

## Decision

Protected media is built as three statements, normed here and specified in
[`docs/protected-media.md`](../../docs/protected-media.md):

1. **It is an extension — `extensions/protected-media/` — with one minimal core
   seam.** The core seam is the server-config deny rules for the protected
   storage root (MEDIA-02, its own core PR per Decision 0031, pinned like the
   `extensions/*/runtime/` deny set). Everything else — storage discipline, the
   signed-URL endpoint, the render rewrite, the derivatives, the protect/
   unprotect tooling — is extension behaviour, delivered through hooks and
   config; the extension is inert while deactivated (Decisions 0010/0031). No
   core domain is created; no template carries extension code.
2. **Signed URLs are the default door.** Every protected reference renders as a
   freshly signed, expiring URL — the Preview token shape — served by the
   extension's own endpoint. `auth_mode` is config (`signed | session | either`,
   default `signed`): the signature is the mechanism, not the session, because
   the signature is the only mode that works for emailed links, for crawlers the
   site chooses to admit, and for visitors whose cookie the gate session does
   not cover. Revocable per-audience links (hashes only, in the extension's
   runtime state) serve the family-link case.
3. **Protection means no unauthenticated fetch and no search indexing —
   explicitly not DRM.** The contract is: no file leaves the protected root
   without a valid signature (or, in session modes, a covered session), and
   every response the endpoint emits — success *and* denial — carries the
   no-index header set. An authorized viewer can still screenshot and download;
   watermarking, referer-based hotlink economics, per-file ACLs and transcoding
   are out of scope, recorded here so they are not assumed later.

## Consequences

- **The storage rule:** protected originals live under `uploads/protected/<scope>/…`,
  a root both shipped configs deny, with the package's own guard travelling in the
  tree. Derivatives of protected originals are generated inside the protected
  mirror — never into the public `uploads/.image-variants/` / `uploads/.thumbs/`
  dirs. The endpoint is the only door: every read resolves through
  `PathValidator` inside the protected root; traversal shapes are test pins, not
  hopes.
- **The header contract rides every response:** `X-Robots-Tag: noindex, nosnippet,
  noarchive, noimageindex` plus `Cache-Control: private, no-store` on success and
  on denial alike; expired well-formed signatures answer **410** (the de-indexing
  signal), tampered or unauthenticated ones **403**.
- **The rewrite is DOM-based and reversible:** protected references become fresh
  signed URLs through the existing `page.html` / `content.markdown` filters; a
  protected path appearing as *text* is never mangled, and public references pass
  through byte-identical.
- **Scope is directory-level in v1** (`protected_dirs` config): auditable, matching
  how uploads are organized, keeping per-file semantics out of content files.
  Per-file overrides are a later row if a real case demands them — recorded, not
  assumed.
- **EXIT-07 is resolved in text:** this architecture is **Option B** (the
  gated-media endpoint) of the exit board's protected-freeze decision. A *static
  export* of a protected site cannot inherit this protection — signed URLs are a
  live-system mechanism (a signature verifies against the live key; the export
  has no endpoint to verify against). What a static export *can* carry is the
  host-level half (basic-auth on the storage tree), which stays EXIT-07's
  decision to own; the spec states the boundary so the exit board can cite it
  either way it lands. Live-system protection ≠ static protection.
- **The extension skeleton carries Decision 0019's duties from the first commit:**
  the manifest (`extension.json`) declares its hooks (`page.html`,
  `content.markdown`); the config schema (`config.json`: `protected_dirs`,
  `auth_mode`, `link_ttl`, audience-link settings) has portable defaults and
  survives the settings gate; runtime state (the signing key, audience hashes)
  lives in `extensions/protected-media/runtime/` — mode 0600, deny-guarded by the
  shipped configs *and* by the package's own `runtime/.htaccess` (the guard
  travels, C23); the README carries the publishable sections including the
  endpoint's gate status (`media.php` states its gate rule: it must answer
  without a gate session in the default mode — the signature is the door — so it
  is listed in the password gate's `public_paths`, the 0019 rule-2 application);
  the changelog follows Keep a Changelog and the version bumps with the change.
- **The spec is the contract:** `docs/protected-media.md` norms the storage
  root + deny discipline, the endpoint URL contract (`media.php?f=&e=&s=`), the
  token format and TTL bounds, `auth_mode`, the header set for success *and*
  denial, the Range/206 contract, the directory scope model and the non-goals.
  The MEDIA-02…08 rows implement against it; the plan's bypass-shape list (§ 5)
  is carried verbatim into MEDIA-08's battery.
- **Migration is a content operation, not a config flip:** moving a file into
  protection rewrites references through the shipped creation/save paths (the
  importer rule), with a dry-run report and a named rollback — MEDIA-07 owns the
  tool; no silent moves.