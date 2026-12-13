# 0062 — The protected freeze is a host-auth precondition, never application-level

**Date:** 2026-12-13
**Status:** accepted
**Deciders:** maintainer (the protected-freeze decision row of the exit campaign) + agent
(measurement, record)
**Related:** [0061](0061-static-export-is-a-product-surface.md) (static export is a product
surface — § 5 left the protected profile's shape to this decision, § 6's honesty clause
is the reason for it), [0057](0057-protected-media-is-an-extension-with-signed-urls.md)
(protected media is an extension with signed URLs — the live-system half of the
protected-freeze decision's Option B; this record decides the static half),
[0049](0049-every-pull-request-traces-back-to-a-forge-issue.md) (every PR traces to an
issue).

## Context

The protected-freeze question was costed in three options: **A** — protected freeze not
offered as an application feature; host basic auth documented as the precondition.
**B** — gated-media endpoint in the product; the freeze exports references, the live
system stays the protected runtime. **C** — encrypted-at-rest export (rejected unless a
vertical demands it).

Measured facts at the decision:

- **B's live-system half landed first.** Decision 0057 + the protected-media campaign
  (merged 2026-12-12, [`docs/protected-media.md`](../../docs/protected-media.md) norms
  it): protected originals leave the public `uploads/` tree into a server-denied root,
  one endpoint serves signed expiring URLs (range support for audio/video), the no-index
  header set rides success *and* denial, derivatives stay inside the protected tree —
  proven by a bypass battery and live-host probes. The live-system media bypass the
  decision row measured (direct `uploads/` URLs served by the web server, bypassing the
  PHP page gate — measured 2026-12-11) **no longer exists**. It is named here as a
  finding of the decision row regardless of the freeze choice, and it is closed by 0057.
- **A freeze cannot inherit that protection.** Signed URLs verify against the live
  signing key through the live endpoint; an export has no endpoint to verify against
  (0057, Consequences). Static hosting has no PHP gate: a frozen site's HTML and media
  are readable by URL. Any "protected freeze" claim on plain static hosting is false.
- **What a static export can carry** is the host-level half — basic-auth on the storage
  tree, the hosting provider's mechanism. 0057 delegated exactly this to the
  protected-freeze decision.
- 0061 § 5 fixed the protected profile out of v1 and left its shape here; 0061 § 6's
  honesty clause is normative until this record lands: v1 freezes public sites only —
  and says so.

## Decision

1. **The static half is Option A: a host-auth precondition, never application-level.**
   The export format's profile set stays `{public}` at v1.0.0. A protected freeze, if it
   is ever offered, is offered as: host-level auth (`htpasswd` / hosting-panel auth)
   covering the whole frozen tree is a **precondition, documented**; the protection
   quality is the hosting provider's, named as such. The product claims no
   application-level protection for a static export — ever.
2. **The in-product honesty mechanism ships and stays:** the static freeze command
   refuses `--profile=protected` (v1 builds one profile), and refuses an installation
   with an armed password gate unless `--force` — the override rides the manifest's lossy
   list (0061). A frozen protected site's protection is the host's; nothing in the
   product says otherwise.
3. **Protected media does not ride the freeze.** 0057's signed URLs are a live-system
   mechanism; protected originals stay in the live system's protected root. Freezing a
   protected installation exports the public tree under host auth — the lossy list names
   the gap (protected media is not in the freeze; it stays on the live runtime), never
   implies it survives.
4. **The demanding case is named:** a children's-book vertical with per-family audience
   links wants more than host basic auth — which is all-or-nothing and does not serve
   it. If that vertical is built first and demands per-audience protection on a static
   target, this decision is revisited: Option C (encrypted-at-rest, per-audience key
   management) or the B-hybrid (the freeze exports references; the live system stays the
   protected runtime — the frozen site couples to the live endpoint and its downtime).
   Neither is built speculatively; 0061's rule holds — the decision owns the shape or
   the absence.
5. **The CLI refusal's pointer cites this record.** The `--profile=protected` refusal
   currently points at the open decision row; it becomes a pointer at this record — a
   one-line follow-up in the next code PR. This decision ships no code.

## Consequences

- The specification's protected-profile line reads "host-auth precondition, documented"
  ([`docs/exit-specification.md`](../../docs/exit-specification.md), updated with this
  record).
- No document anywhere claims application-level protection for a static export — the
  honesty clause (0061 § 6) is now complete: the question it deferred has an answer,
  and the answer is the host's.
- The versioning contract holds: a protected profile in the format, if ever, arrives
  with a minor bump + a spec-table line + a successor record. This decision pre-commits
  the shape, not the format.
- The protection story is coherent and never claims the other half: live = signed URLs
  (0057), static = host auth (this record).
- Follow-ups: none for the media endpoint (the protected-media campaign owns it,
  merged). The CLI pointer update is a one-line follow-up, recorded in the decision
  above.

## Alternatives (briefly)

- **Option B's full shape on the static half** (a gated-media endpoint serving the
  frozen tree) — rejected: a static host has no PHP; a "protected static" site with an
  endpoint is no longer a static export. The live half landed (0057) and stays live.
- **No protected profile, no precondition** — rejected: it answers the question by
  silence. The honest text is "if you freeze a protected site, your host's auth is the
  protection, named as such" — a precondition a stranger can act on, not a void.
- **Option C (encrypted-at-rest)** — rejected unless the children's-book vertical
  demands it (key-management UX, search/print/viewing constraints). Revisit clause above.
- **Amending 0061 in place** — rejected: records are never edited in place; this is the
  successor decision 0061 § 5 named.
