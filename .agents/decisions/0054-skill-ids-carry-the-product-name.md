# 0054 — Skill IDs carry the product name of the series; the design skill is tool-agnostic

**Date:** 2026-12-11
**Status:** accepted
**Deciders:** maintainer (the request and the mapping, planning conversation
2026-12-11) + agent (measurement, implementation, record)
**Related:** [0011](0011-agentic-cms-learning-loop.md) (skills are the distribution
unit of workflows), Decision 0028 (studio workshop record, not shipped here —
FigCraft: code is the measurement authority), QUALITY-40 (the row this record
implements), `.agents/skills/` (the renamed set)

## Context

"gestalt" has become the product **series** word (cms / ops / re …), not the product
name — the product is `cms.gestalt`. The skill set nevertheless carried the bare
series word in its IDs (`gestalt-template`, `gestalt-extension`, `gestalt-workflow`),
and the design workflow was named and scoped to one tool (`penpot-to-gestalt`)
although the pipeline behind it — measured values, structure, verification — is
source-agnostic. The maintainer asked for both to change on 2026-12-11:
*"gestalt ist inzwischen eine Produktreihe geworden, daher will ich es
cms.gestalt nennen … nicht nur den Fokus auf Penpot, sondern universeller …
design-to-cms.gestalt."*

One constraint shapes every ID: the Agent Skills specification (and OpenCode's
validation) requires `^[a-z0-9]+(-[a-z0-9]+)*$` — no dots — and the directory name
must equal the frontmatter `name`. `cms.gestalt` therefore maps to `cms-gestalt-*`
in every ID and path; the product name stays `cms.gestalt` in all prose.
`cms-gestalt-portability` already uses exactly this shape.

## Decision

**Skill IDs carry the product name of the series.** The mapping, decided by the
maintainer in the planning conversation:

| Old ID | New ID | Why |
| --- | --- | --- |
| `gestalt-template` | `cms-gestalt-template` | "gestalt" alone names the series, not the product |
| `gestalt-extension` | `cms-gestalt-extension` | same |
| `gestalt-workflow` | `cms-gestalt-workflow` | same |
| `penpot-to-gestalt` | `design-to-cms-gestalt` | the workflow is not tool-specific; any design source is the SOT |
| `cms-docs` | `cms-gestalt-docs` | consistency with the series prefix |
| `quiet-confidence` | (stays) | a voice, not a product surface |
| `cms-gestalt-portability` | (stays) | deliberately series-wide — a `cms-gestalt-` prefix would misname it |

**The design skill is tool-agnostic.** `design-to-cms-gestalt` generalises the
pipeline (any design source is the single source of truth → measured values →
structure → verification); Penpot stays the most verified reference path, with
short sections for FigCraft, Figma/exports and designer handoff. A value no source
can deliver is a **named gap** in the audit — never an estimate.

## Consequences

- **A rename moves every live reference in the same commit** — a rename that leaves
  one is a broken tree: the skill directories + frontmatter `name` + H1 + the
  cross-references between skills, `AGENTS.md` (skill table, ARCH-06 table),
  `.agents/README.md`, the rules files, `docs/designer-guide.md`,
  `docs/developer-guide.md` and the extensions' READMEs.
- **Historical records keep the names they were written with** (house rule — records
  are immutable): decisions 0011/0012/0031, the rules README history table, the
  changelog entries, the extensions' changelogs. The old-name sweep's acceptance is
  "hits only in the historical records", not "zero hits".
- **A skill ID is an address.** The spec regex (`^[a-z0-9]+(-[a-z0-9]+)*$`, directory
  = frontmatter `name`) is the gate a new skill ID must pass; a dotted product name
  can never be an ID, only prose.
- **The design skill's description carries the trigger vocabulary** (Penpot, FigCraft,
  Figma, handoff, board) so auto-selection finds it from any source's words — the
  skill is read before work (Decision 0011), and an undiscoverable skill is an
  unused one.
- **The freshness marker follows the content.** The restructured design skill's
  "Verified against" line names what the restructure was verified against and keeps
  the Penpot API facts' own (older) marker — a restructure does not re-measure an
  API.

## Alternatives (briefly)

- **Keep the bare `gestalt-` prefix:** rejected — the series word now names four
  products; an ID that cannot tell the product from the series misfiles every skill.
- **Keep the design skill Penpot-only (`penpot-to-gestalt`):** rejected — the
  pipeline (measured values → structure → verification) is source-agnostic, and the
  studio's own design work spans Penpot and FigCraft. The verified Penpot path is
  kept as the reference route, not as the only route.
- **Use the product name in IDs (`cms.gestalt-template`):** impossible — the spec
  regex forbids dots; the mapping `cms.gestalt` → `cms-gestalt-*` is the shape the
  specification forces.
