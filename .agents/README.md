# `.agents/` — the public knowledge foundation

This directory holds the knowledge a contribution is written against. Everything
here is public goods: the standards, the decisions those standards rest on, and the
skills that carry the recurring workflows. Working records about internal
operations are not part of this tree.

## What is here

| Path | What it is |
| --- | --- |
| `rules/` | the standards a contribution is written against — the prime directive, naming & structure, PHP, JavaScript, CSS, security, robustness, content & i18n, debugging, the core/module/extension separation, and the extension API. `rules/README.md` indexes them |
| `skills/` | the recurring workflows, fixed as skills and read before work: `cms-gestalt-extension` (build an extension), `cms-gestalt-template` (build a template as CMS structure), `design-to-cms-gestalt` (a design becomes code) |
| `decisions/` | the numbered decision records the rules and skills cite normatively — a rule you cannot trace to a reason is a rule you cannot argue with. `decisions/README.md` is the self-contained index |

## How a decision record works

Decision records live in `decisions/`, named `NNNN-short-kebab-slug.md`, numbers
strictly increasing and never reused. A record is `accepted` or `superseded by
NNNN`; records are **never edited in place** — a change is a new record. The index
in `decisions/README.md` carries the one-line summaries.

## Adding a file here

1. A file under `.agents/` is public goods. It must be **English**, must not name a
   host path or an internal-only file as a link target, and must not carry
   credentials or instance state. The guards are `tests/core/PortabilityTest.php`
   (internal values), `bin/secret-scan.sh` (credential shapes),
   `tests/core/DecisionNumberingTest.php` (record numbers never collide or skip),
   and `tests/core/LinkHygieneTest.php` (every relative link, every decision-number
   citation, and every `.agents/`-shaped pointer resolves in this tree).
   The citation exceptions are explicit per file and decision number; path exceptions are empty.
2. A skill whose API claims are stale is worse than no skill — carry a
   `Verified against <sha>` line and state what the line certifies and what it does
   not.
3. Decision records are never edited in place (see above); a change is a new record.
   One narrow exception, recorded 2026-12-07: **language normalization** of a record
   that is part of the published foundation — decision, wording and measurements
   unchanged, a provenance line added, the original wording stays in git history. The
   rule protects the decision, not the language it was written in.
