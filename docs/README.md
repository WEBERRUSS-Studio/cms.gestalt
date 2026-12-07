# cms.gestalt — Documentation

Three guides, one per role. Each is written for someone who has never seen this
codebase and must do a real job in it: content work, design work, or code work.

| Guide | For | Answers |
| --- | --- | --- |
| [`user-guide.md`](user-guide.md) | Editors, site administrators | What the panel screens do, how content becomes a page, how to undo something |
| [`designer-guide.md`](designer-guide.md) | Designers | How a Penpot board becomes a template, which values may be used, what a blueprint can hold |
| [`developer-guide.md`](developer-guide.md) | Core/module/extension developers | The three pillars, how discovery and the provider contract work, how to test and ship |

## What is authoritative

These guides explain; they are not the source of truth. When they disagree with
any of the following, the following wins — and the guide is a bug:

| Record | Holds |
| --- | --- |
| the code and the tests | what the software actually does |
| `AGENTS.md`, `.agents/rules/` | coding and process rules |
| `.agents/decisions/` | decisions that are not re-litigated (e.g. [0031](../.agents/decisions/0031-name-the-layers-core-modules-extensions.md) for the three pillars, [0012](../.agents/decisions/0012-spacing-ladder-variables-and-optical-corrections.md) for the spacing ladder) |
| `.agents/tasks/pillars/` | the current architecture program, row by row |
| `changelog.md` | what changed for a human reader, per version |
| `SYSTEM.md` | workflow, security posture, credentials |

## Status and scope

Version `0.1.0` is the first public release and is not published yet, so the
`0.1.0` section of `changelog.md` still carries the `[Unreleased]` heading.

These guides are current as of **main `dae05978`, 2026-12-07**. Claims that
depend on the review fixes of PILLAR-08 in the open pull request
**#52** (`fix/pillar-08-review-findings`) are marked *(#52)*. Anything that does
not exist yet is labelled as such rather than described in the present tense —
in particular there is **no MCP interface** and **no marketplace**; both have
been decided against or not started, and the developer guide says which is which.

## Contributing to the docs

A documentation change goes through the same branch → PR → `main` flow as code
decisions [0002](../.agents/decisions/0002-feature-pr-workflow.md) and
[0004](../.agents/decisions/0004-merge-into-main.md) — the maintainer merges.
Keep the "current as of" line honest: when you change behavior a guide describes,
update the guide in the same PR or say in the PR body which sentence went stale.
