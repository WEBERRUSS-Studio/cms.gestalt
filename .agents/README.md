# `.agents/` — the two zones

This directory holds the project's working documents. Since 2026-12-07 it has **two
zones**, and the boundary is a published fact rather than a convention:

- a **development foundation** — what someone needs to build *for* this CMS: modules,
  extensions, templates, and the decisions those activities rest on;
- **internal core development** — how this team runs the project: its task boards,
  audits, notes, plans, memory, and the process rules that only make sense with our
  forge and our release mechanics.

The authority is `bin/publish-paths.txt` (one allowlist read by both the release ZIP
builder and the public-repository publisher — Decision 0025). `tests/core/
PublishPathsTest.php` fails when the two zones drift apart or when a published file
would carry instance state. Everything not named in the allowlist is private by
default; that default is not negotiable.

## What is published

| Path | Why it is public goods |
| --- | --- |
| `rules/00-prime-directive.md`, `naming-and-structure.md`, `php.md`, `javascript.md`, `css.md`, `security.md`, `robustness.md`, `content-and-i18n.md`, `debugging.md`, `core-separation.md`, `extensions.md` | the standards a contribution is written against |
| `rules/README.md` | the index of those standards, with the zone table above |
| `skills/gestalt-extension/` | how to build an extension: hooks, manifest, config, tests, packaging |
| `skills/gestalt-template/` | how to build a template as CMS structure: pages, collections, blueprints, fields |
| `skills/penpot-to-gestalt/` | how a design becomes code here: measured values, spacing ladder, verification |
| `decisions/0002`, `0004`, `0006`, `0007`, `0008`, `0010`, `0011`, `0012`, `0014`, `0019`, `0021`, `0025`, `0031` | the records those rules and skills cite normatively — a rule you cannot trace to a reason is a rule you cannot argue with |

## What stays internal

`memory/`, `tasks/`, `audits/`, `notes/`, `plans/`, `features/`, `docs/`,
`agent-knowledge.md`, `LEAN-CTX.md`, the rules `agent-orchestration.md`,
`version-control.md`, `release-process.md`, `changelog.md`, the skills
`gestalt-workflow/`, `cms-docs/`, `cms-gestalt-portability/`, and every decision
record not listed above.

Not because any of it is secret — the security audit and the publish scan already
check that these carry no credentials — but because they describe **this team's**
forge, hosts, task board and release mechanics. A public document that points there
hands the reader a broken link, so published files name internal documents instead of
linking them.

## Adding a file here

1. Default is private. A new file under `.agents/` reaches neither the install ZIP nor
   the public repository unless a line names it in `bin/publish-paths.txt`.
2. Making something public is a deliberate act with two edits: the allowlist line, and
   the list in `PublishPathsTest::PUBLISHED_AGENTS`. The test exists because a boundary
   only one person can change is a boundary that drifts.
3. A published file must be **English** (the tripwire is
   `PublishPathsTest::testThePublishedFoundationIsEnglish`), must not name a host path,
   an internal-only file as a link target, or an API that does not exist. A skill whose
   API claims are stale is worse than no skill — carry a `Verified against <sha>` line
   and state what the line certifies and what it does not.
4. Decision records are never edited in place (`.agents/decisions/README.md`); a change
   is a new record. One narrow exception, recorded 2026-12-07: **language
   normalization** of a record that is part of the published foundation — decision,
   wording and measurements unchanged, provenance line added, the original wording stays
   in git history. The rule protects the decision, not the language it was written in.
