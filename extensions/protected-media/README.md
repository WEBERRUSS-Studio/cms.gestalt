# Protected Media

Signed, revocable access to protected media: the library issues and verifies
the credentials, the endpoint (`media.php`) is the only door to the protected
tree, and every response carries the no-index header set.

This package carries the protected-media campaign (Decision 0057): the
signing/verification library (MEDIA-03), the gated media endpoint (MEDIA-04),
the render rewrite (MEDIA-05), the derivatives discipline (MEDIA-06), the
protect/unprotect tooling (MEDIA-07) and the bypass battery + live
verification (MEDIA-08) — the media board's rows, all merged. The contract
the campaign implements against is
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

The endpoint turns a signed request into served bytes: verification order
(door → path inside the protected root → existence → range), streaming
serving under a pinned memory ceiling, and the full header contract on every
response — a denial is unindexable too. Deactivated means inert: the
endpoint answers 404 and the tree's guard stays, so files stay unreachable
rather than becoming public.

## The proof (MEDIA-08)

"Protected" is a measured fact, not a claim. The bypass battery names every
shape the plan lists — direct storage URL, unsigned/expired endpoint requests,
tampered path/signature/expiry (incl. traversal, encoding, null-byte, case),
crawler simulation, Range slices on audio/video, the panel read path, public
byte-identity — as one named test each, and the live battery probes a running
server on two shapes: Apache on the dev host's worktree route, and nginx with
the shipped config in containers. Measured facts the probes carry: the storage
shapes (original AND derivative) are refused, the endpoint refuses an unsigned
and an expired request with the full no-index set and an empty body, a fresh
signature serves the stored bytes, and every decision lands in the audit log
without signature material.

## Install

Copy or ZIP upload into `extensions/`, then activate in the panel. Activation
arms the protected tree's deny guard; the service itself is lazy — the
runtime tree (signing key, audience store) is created at first use, and the
endpoint's guard check re-arms it on every request. The protected storage
root (`uploads/protected/`) is refused by both shipped server configs
(MEDIA-02); this extension is the door that reads it.

## Configuration

| Key | Type | Default | What it does | Where to change it |
| --- | --- | --- | --- | --- |
| `protected_dirs` | list | `[]` | Directories (relative to the uploads root, under `protected/`) whose references the render rewrite signs. The endpoint protects everything under `uploads/protected/` regardless — this key decides which references become working signed URLs | site config / panel settings |
| `auth_mode` | `signed` \| `session` \| `either` | `signed` | The door: the signature (default), a covered password-gate session, or either | site config / panel settings |
| `link_ttl` | int (seconds) | `3600` | Signed-URL lifetime; bounds 60 s … 604800 s (1 min … 7 days) | site config / panel settings |
| `audience_ttl_max` | int (seconds) | `604800` | Cap for audience-link TTLs; floor 60 s, ceiling 31536000 s (1 year) | site config / panel settings |

Committed defaults live in `config.json` (portable — a fresh install protects
nothing until told); per-site values live in the machine-local
`runtime/config.json` (never committed). Every write goes through one
settings gate (`updateConfig()`) that validates types and ranges.

## Panel card (the operator surface)

The extensions card ships a settings page (`panel.php`, embedded by the panel;
`api.php` is the single write gate — admin permission, CSRF on every write, a
rate limit):

- **Access rules** — `auth_mode`, `link_ttl`, `audience_ttl_max` and the
  protected-directory manager (entries relative to uploads/, under
  `protected/`). Every save runs through the one validator (`updateConfig()`)
  — the endpoint shapes the POST, the library decides.
- **Audience links** — create (the token is answered ONCE and stored as a
  hash only), list (labels and state — never tokens, never hashes), revoke
  (every link the audience minted fails immediately; no file signature is
  touched).

The card and its endpoint are auth-gated and never public: managing media
protection is not a public need.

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
  immediately and rotates no file signature. (The panel card drives issuance
  and revocation through these methods — the library is the seam it
  consumes.)
- `TokenService::resolveAccess(mode, signatureOk, gateAuthed)` — the one pure
  auth_mode decision; an unknown mode fails closed.
- `TokenService::gateSessionAuthed()` — the read-only coupling to the password
  gate: the gate answers through its own public API; no gate logic is copied
  and no stamp re-implemented. Without the gate loaded there is no covered
  session — session mode denies, fail closed.
- `ScopeTool::protect(scope, dryRun, hits, rewriter, uploadsRoot?)` /
  `ScopeTool::unprotect(...)` — the tool the CLI doors assemble (same
  signature, direction flipped inside): move + rewrite + register + postcheck,
  one report shape, failures named with reasons. `hits`/`rewriter` are the
  reference-rewrite seam (callables; the transport wires
  `gestalt\ContentReferenceRewriter`).
- `ScopeTool::validateScope(scope)` → `null | refusal` — the grammar gate:
  plain subdirectory names pass, `protected` and its children, the empty
  string and any traversal are refused.
- `ScopeMover::move(from, to)` — the hash-verified move with item-level
  containment and husk pruning (the tool's phase 1 engine).
- `ScopeMover::postcheck(scope, protectedRoot, movedFiles, authMode)` — the
  in-process post-condition: every moved file refused by the endpoint's door
  without a signature.

## Hooks used

- **`page.html`** (`hooks/page-html.php`) — the render rewrite: every HTML
  response passes through this filter before send, so protected references
  become freshly signed URLs at render time. DOM-based walk over
  `img`/`audio`/`video`/`source` (`src`) and `video` (`poster`) — a protected
  path appearing as text is never mangled. Public references pass through
  byte-identical; the filter is idempotent and inert while deactivated (the
  manager loads hook files only for activated extensions).
- **`content.markdown` — deliberately not registered** (the row's recorded
  measurement): every `Str::markdown()`/`Field::html()` call site lands in a
  page response that passes through `page.html`; no feed/RSS/JSON context
  renders markdown outside it in this tree. If such a context arrives, the
  hook is added then — the rewrite is idempotent, so it collides with nothing.

## Cache-TTL guidance (read this before caching pages)

Signed URLs expire (`link_ttl`, default 1 h). A **full-page cache must not
freeze them**: if a cached page is served past its URLs' expiry, visitors
meet the endpoint's 410 (the de-indexing signal). Two honest shapes:

- cache full pages for **at most `link_ttl`** — then a cached page's URLs are
  still valid for the whole cache window;
- or exclude pages with protected media from full-page caching — the rewrite
  signs fresh URLs per render, which is the shape the filter assumes.

Fragment caches, CDN edge caches and service workers that store signed URLs
carry the same rule. The signing key rotation kills every outstanding URL at
once — a cache holding them serves 403s until it refills.

## Derivatives (thumbnails & variants)

A derivative is the same content at a smaller size — it must not become the
public back door (MEDIA-06, measured):

- **The in-tree generator writes beside the original.** `File::generateThumbnail()`
  (`core/files/file.php`) targets `thumbnailPath()` — the SAME directory as the
  source. An original under a protected dir therefore produces its derivative
  inside the protected mirror by construction (`…/protected/<scope>/<name>_thumb.jpg`),
  and that derivative reference rewrites through the `page.html` filter like
  any protected reference — same endpoint, signed; there is no separate public
  variant URL shape for protected scopes.
- **The public derived dirs are public named exceptions.** `uploads/.thumbs/`
  and `uploads/.image-variants/` are served by the shipped rules.
  `uploads/.image-variants/` gained an in-tree writer with EDT-03
  (`ImageVariants`, `core/files/image-variants.php`, Decision 0077) — and
  that writer refuses the protected tree by construction: its portable-path
  door (`uploadsPath()`) answers null for anything under `uploads/protected/`
  (the `PROTECTED_PREFIX` guard, pinned in `ImageVariantsTest`). A protected
  reference therefore stays in the shape the `page.html` filter signs, never
  a public variant URL; a derivative URL guessed from the public pattern
  under a protected scope stays refused by the core deny (MEDIA-02) — the
  live probe is MEDIA-08's battery. `uploads/.thumbs/` still has no
  in-tree writer.
- **No second generator — and the named arrival happened.** The rule: if a
  responsive-variants generator arrives, the protected-media extension hooks
  it rather than forking it. It arrived (EDT-03, as a core seam): the
  generator never touches protected paths (bullet above), and protected-scope
  variant serving is a named non-goal of that phase (Decision 0077 rule 6).
  If that story grows, this extension hooks the seam — the hook is named in
  the row then.
- **Format consequence:** AVIF/WebP derivatives of a protected photo are still
  the photo. "Only the small version is public" is a teaser decision, never a
  default side effect of resizing.

## Endpoints

`media.php?f=<path>&e=<expiry>&s=<signature>` — the only door to the
protected tree (`uploads/protected/`), a real `.php` file on disk (no
rewrite dependency).

- **Verification order:** the token/session decision (the library above) →
  path resolution inside the protected root (no traversal/encoding/null-byte
  shapes) → existence → range. A refusal answers an empty body and never
  discloses a path.
- **Response matrix:** 200 (full file), 206 (single range, RFC 9110),
  400 (no `f`), 403 (denied door, traversal shape, directory, outside the
  root), 404 (inert — deactivated; or missing file), 410 (well-formed but
  expired signature — the de-indexing signal), 416 (unsatisfiable range).
- **Header contract on every response**, denial included:
  `X-Robots-Tag: noindex, nosnippet, noarchive, noimageindex`,
  `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`,
  `Cross-Origin-Resource-Policy: same-origin`.
- **Gate status (Decision 0019 rule 2):** in the default mode (`signed`)
  the endpoint must answer **without** a gate session — the signature is
  the door. On a gated site, add
  `extensions/protected-media/media.php` to the password gate's
  `public_paths`; that listing is deployment state, not code. In `session`
  or `either` mode the gate's session is read through the gate's own public
  API (the read-only seam above).
- **Deactivated means inert:** the endpoint answers 404 and the protected
  tree's guard stays — files stay unreachable, never become public.

`api.php` — the management endpoint behind the panel card: GET `state`
(config + audience listing), POST `save-config` / `create-audience` /
`revoke-audience`. Gate status: admin session, CSRF on every write, a rate
limit; it is not listed in any `public_paths` — managing media protection is
never a public need. Emission is the one path (Decision 0052).

## The protected tree's guard

The extension writes its own deny guard (`Require all denied`) into
`uploads/protected/` at activation and at endpoint boot — the C23 lesson:
on Apache a parent guard is not final, so the tree carries its own (the
shipped core configs deny the tree as defense in depth; this is the second
layer). **nginx ignores `.htaccess`** — there the shipped core config
(`nginx.conf`, MEDIA-02) carries the deny half; nothing extra to do.

## CLI

The protect/unprotect tooling (MEDIA-07) ships as two doors on `cli/gestalt`:

```
php cli/gestalt media:protect   --scope=<dir> [--dry-run]
php cli/gestalt media:unprotect --scope=<dir> [--dry-run]
```

The scope is a plain directory name under `uploads/` (e.g. `gallery`);
`protected` itself, anything under `protected/` and any traversal are
refused before the first write. `--dry-run` reports what would happen —
files, referencing documents, new paths, the registration act — and writes
nothing. One real run does five things, in order:

1. **Move** — every file between `uploads/<scope>/` and
   `uploads/protected/<scope>/`, hash-verified before/after, item-level
   containment: a file that cannot move is named with its reason and the
   rest continue. A target that exists with **different** content is a
   collision — refused by name, never overwritten. Move failures stop the
   run **before** references move (a reference to a file that never landed
   would be broken): fix the named failure and re-run — the run converges,
   a second protect of an in-place scope reports `already protected`.
2. **Rewrite references** — `/uploads/<scope>/` becomes
   `/uploads/protected/<scope>/` (and back on unprotect) in every content
   document, through the shipped save paths (`Entry::save()` /
   `Page::save()`) — never hand-written files. Every rewrite carries a
   revision, and the pre-write snapshot **is** the undo history. Documents
   whose values do not change are not saved (no empty-revision churn); the
   reference shape carries the trailing slash, so a near-prefix scope
   (`gallery2` next to `gallery`) is never touched. Legacy
   `content/pages/*.md` documents have no save path: they are reported by
   name, never silently rewritten or silently skipped.
3. **Register** — the scope joins (or leaves) `protected_dirs` in the
   runtime config, so the render rewrite signs its references. The merge
   order is defaults → file config → runtime config → site config; if a
   site config (`extensions.protected-media.protected_dirs`) shadows the
   write, the report says so and names the operator act.
4. **Postcheck** (protect only) — every moved file is refused by the
   endpoint without a signature (403, in-process). The static deny of
   `uploads/protected/` is the shipped server configs' half (MEDIA-02);
   the live probe is the bypass battery's (MEDIA-08).
5. **Report** — the lines name what moved, what rewrote, the revision
   fact, the registration fact and the storage-deny boundary; failures
   exit 1 carrying the reason (the `content:migrate` door pattern).

The tool lives in this extension: the doors refuse cleanly, naming the
install, when it is missing. The reference rewrite is a **seam** (Decision
0031 § 2): the extension declares the contract (`hits`/`rewriter`
callables), the transport wires the domain implementation
(`gestalt\ContentReferenceRewriter` — the domain owns the save paths), so
the extension never reaches a module's classes.

## The honest residual (verbatim)

> An authorized viewer can save what they can see/play; the guarantee being
> proven is *unauthenticated fetch refused + search indexing refused*.

This is not DRM, in plain words: a visitor who is allowed to watch or listen
can always keep a copy of what reached their screen. What this package proves
— by the battery above, on the wire — is the other half: nobody who is not
allowed gets the bytes, and search engines are told to stay away.

## Static exports carry no protection (EXIT-07)

A static export is frozen HTML plus files; the static host serves them and no
PHP runs — there is no endpoint, no gate, no signature check. A "protected
freeze" on plain static hosting is a false claim. If a protected profile of
the export is ever needed, the precondition is the host's own auth
(basic-auth / hosting-panel auth), documented as such — this extension's
guarantee is the live system's.

## Known limits

- **No DRM.** An authorized viewer can screenshot and download; protection
  means no unauthenticated access and no search-engine indexing. Watermarking
  is out of scope by decision.
- Whole-root scope: everything under `uploads/protected/` is protected;
  per-file overrides are a recorded non-goal.
- The signing key is machine-local: rotation kills every outstanding URL, and
  a second machine needs the same key to verify (there is no key exchange —
  named, not solved).
- Audience verification is a hash scan over the store (one link per audience;
  the family-link case). A store of thousands of audiences would want an
  index — not built, not assumed.
- The canonical signature string (`path/expiry`) is pinned by the test suite,
  not by prose; a consumer that re-implements signing outside this library
  breaks the binding.
- **Panel thumbnails are flat-only (measured, MEDIA-06):** the media browser
  lists subdirectories (`FileService::list` accepts `protected/<scope>` as a
  subdir), but `api/files/thumbnail.php` resolves a flat filename only
  (`PathValidator::validateFilename` refuses `/`) — protected files in
  subdirectories are not reachable from that endpoint today. Editor previews
  of flat files keep working through the panel's own authenticated path;
  widening the endpoint for subdirectories is a core-endpoint change and its
  own row (the MEDIA-02 precedent). The panel's protected-file workflow is
  MEDIA-07's tooling scope.