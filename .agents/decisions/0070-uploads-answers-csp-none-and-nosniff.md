# 0070 — Uploaded SVG keeps its external references; every static uploads/ response answers CSP `default-src 'none'` + nosniff

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** agent (SEC-10, measurement, record) against the approved board
row; the row recommended headers and named the alternative, this record
decides and binds it

**Related:** the structural SVG sanitizer (its constraint note lives in the
project's knowledge layer — substance inline, no published number),
Decision 0057 (the protected-media tree, whose deny blocks ride the same
config files), and the security-header posture of PHP responses (this
record extends the promise to the static half the header class cannot
reach).

## Context

Measured: the sanitizer parses SVG to a DOM and allowlists graphic
elements, but URI attributes with an `https:` scheme pass **by design** —
a designer's export with an external image reference is the legitimate
case. Direct-opened under `/uploads/`, such an SVG is a same-origin
document: the browser fetches those references from the victim's own
connection (tracking, IP leak). Static responses — served by the web
server, not PHP — carried no CSP at all. A constraint note had recorded
the boundary as open and put the fix "outside the codebase, in server
config" — that premise measured wrong the same day: the repository
**ships** both server configs (the Apache per-directory file and the
nginx reference), and both are gate-pinned.

## Alternatives (briefly)

- **Re-open the sanitizer to strip external URIs**: rejected — re-argues
  the structural design against a real product feature (external image
  references in a designer's export), and it still leaves every other
  static response without headers.
- **Serve uploads/ out of the web root**: rejected — a larger deployment
  change than a header, and the inline-open path is a feature (clicking a
  file in the browser).
- **Headers only, no record**: rejected — the boundary acceptance existed
  only as a note; the numbering rule makes this the record.

## Decision

1. **D1 — The sanitizer boundary stands.** `https:` (and `data:image`) URI
   attributes stay allowed; refusing foreign references is a product
   feature decision, not a sanitizer bug, and nothing here changes it.
2. **D2 — Both shipped configs answer the static uploads/ tree with
   `Content-Security-Policy: default-src 'none'` and
   `X-Content-Type-Options: nosniff`.** Apache: the per-directory file
   inside `uploads/` (mod_headers). nginx: the uploads-serving blocks
   (`add_header … always`, so error statuses carry it too). The headers
   ride the **direct-open** path; an `<img>` embed of the same file is
   unaffected — a subresource response's CSP does not apply to the
   embedding document, whose own page CSP (which already allows
   `img-src 'self'`) governs embeds.
3. **D3 — The generated directories inside `uploads/` carry the same
   headers** (the two named derived blocks in both configs): one tree, one
   posture; the deny blocks of the protected tree answer no files, so they
   need none.

## Consequences

- The direct-opened SVG can fetch **nothing** — the external-reference
  boundary is narrowed at the response, exactly where the harm happened,
  while the upload feature keeps its semantics.
- The headers ride every uploads/ response, not only SVG: a CSP of
  `default-src 'none'` on an image opened directly is a no-op (images do
  not fetch), and so is nosniff on a correctly-typed image — the
  narrowing costs nothing on the legitimate paths.
- Both configs are pinned in CI (the syntax gate now pins the two headers
  into the uploads blocks of both files) — drift reddens.
