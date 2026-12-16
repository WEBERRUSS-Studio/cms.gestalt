# cms.gestalt — Documentation

Four guides, one per role. Each is written for someone who has never seen this
codebase and must do a real job in it: content work, design work, code work, or operations work.

| Guide | For | Answers |
| --- | --- | --- |
| [`user-guide.md`](user-guide.md) | Editors, site administrators | What the panel screens do, how content becomes a page, how to undo something |
| [`designer-guide.md`](designer-guide.md) | Designers | How a Penpot board becomes a template, which values may be used, what a blueprint can hold |
| [`developer-guide.md`](developer-guide.md) | Core/module/extension developers | The three pillars, how discovery and the provider contract work, how to test and ship |
| [`operator-runbook.md`](operator-runbook.md) | Operators, whoever runs the install | Running, updating, backing up, recovering and handing over an installation — the procedural layer beside the developer guide |

One catalog sits alongside: [`features.md`](features.md) — the feature list by
role (editor, designer, developer, operator, integrator, agent, visitor). It
is an index, not a second source of truth: every line links to the guide,
decision, contract or code that owns the detail.

One record sits alongside the guides: [`performance.md`](performance.md) — the
measured performance numbers with their method, the reproduction command, and
the tripwire bounds they are reported against.

One contract sits alongside too: [`mcp-tool-catalog.md`](mcp-tool-catalog.md) —
the normed MCP surface (Decision [0056](../.agents/decisions/0056-mcp-is-an-editorial-interface.md)):
the two permissions, the transport subset, the tool catalog and the
absent-tools list. The interface implements it — read, analysis and
draft-write toolgroups behind two permission names, publish stays a human act;
the user guide carries the editor's half, the developer guide the tool table,
and a docs-drift gate keeps that table honest against the live registry.

A second contract sits alongside: [`protected-media.md`](protected-media.md) —
the normed protected-media spec (Decision
[0057](../.agents/decisions/0057-protected-media-is-an-extension-with-signed-urls.md)):
the storage rule, the signed-URL endpoint, the token contract and TTL bounds,
the no-index header set for success and denial, the Range/streaming contract,
the directory-scope model and the bypass battery. It is the contract the MEDIA
rows implement against; protection is no unauthenticated fetch and no search
indexing, explicitly not DRM.

A third contract sits alongside: [`exit-specification.md`](exit-specification.md)
— the exit surface's public specification (Decision
[0061](../.agents/decisions/0061-static-export-is-a-product-surface.md)): the
manifest schema (normative, v1.0.0, closed key set), the export profiles and the
protected-freeze honesty clause, the exhaustive public-profile loss list, the
redaction rule and the versioning contract. A drift pin
(`ExitSpecificationDocsTest`) holds the documented schema against the builder's
live output. The worked example — a real export rebuilt with a different static
site generator — sits in [`examples/exit/`](examples/exit/README.md).

Two generated references and one fixture sit alongside too:
[`api/openapi.json`](api/openapi.json) — the machine-readable contract for the
named public read surface (the developer guide § The API wire), generated from
the endpoint files and pinned against drift;
[`api/permissions.md`](api/permissions.md) — the permission catalogue,
generated from the auth gate's own source and byte-compared against it, so the
catalogue and the gate cannot drift; and
[`migrations/wordpress-example.yml`](migrations/wordpress-example.yml) — the
example import configuration for `cli/gestalt import wordpress`.

A position sits alongside the contracts too: [`data-protection.md`](data-protection.md) —
the data-protection posture: what the product does with data on an install (one shared
session cookie, the derived activity feed, the MCP audit file and its retention act)
and what the operator of that install owes under the law that reaches them. Not legal
advice — it names the surface so the operator's own statements can be true.

## What is authoritative

The guides explain; they are not the source of truth. When a guide disagrees with
any of the following, the following wins — and the guide is a bug:

| Record | Holds |
| --- | --- |
| the code and the tests | what the software actually does |
| `AGENTS.md`, `.agents/rules/` | coding and process rules |
| `.agents/decisions/` | decisions that are not re-litigated (e.g. [0031](../.agents/decisions/0031-name-the-layers-core-modules-extensions.md) for the three pillars, [0012](../.agents/decisions/0012-spacing-ladder-variables-and-optical-corrections.md) for the spacing ladder) |
| `changelog.md` | what changed for a human reader, per version |
| `SECURITY.md`, `CONTRIBUTING.md` | security posture — model, credentials, disclosure — and how a change moves through the project |

## Status and scope

Version `0.1.0` is the first public release and is not published yet, so the
`0.1.0` section of `changelog.md` carries the `[Unreleased]` heading until the
publish act (Decision [0023](../.agents/decisions/0023-first-public-release-is-0-1-0.md)).

The guides are current as of **main `6c6d45b`, 2026-12-16** — the
documentation-truth passes of 2026-12-16 (issues #480, #482, #484, #486)
re-measured their claims, counts and stamps against the shipped tree — after the
MCP surface pass of 2026-12-12 (MCP-07) corrected every MCP claim. That pass reworked all three claim by claim against the shipped
tree: screen names re-taken from `panel/index.php`, contracts re-read from the
real manifests and the module registry, test counts re-measured, stale
statements replaced with what the code does now. Anything that does not exist
is labelled as such rather than described in the present tense: there is **no
marketplace** — and the MCP editorial interface is described only where it
ships, never ahead of it.

## Contributing to the docs

A documentation change goes through the same branch → PR → `main` flow as code —
Decisions [0002](../.agents/decisions/0002-feature-pr-workflow.md) and
[0004](../.agents/decisions/0004-merge-into-main.md); the maintainer merges.

Keep the "current as of" line honest: when you change behavior a guide describes,
update the guide in the same PR or say in the PR body which sentence went stale.
At every release act, every stamp and every dated count in these files is
re-taken at the tag commit — the publish act's verification leg visits them.
A stale guide is worse than no guide — it answers with a confidence the code no
longer shares.