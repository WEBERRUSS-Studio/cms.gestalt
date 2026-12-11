# Task boards

One directory per board, one Markdown file per task, indexed by the `README.md` in each
directory. `wt-pilot` resolves a task id from these indexes (`/wt PILLAR-02`); an id that
appears on more than one index has to be qualified (`/wt v1.3/TASK-05` — measured 2026-11-26:
53 rows, 30 distinct ids, 23 of them on more than one index, see
the note `.agents/notes/wt-pilot-flow-config-gaps.md` (that zone is not in the
public tree)). Ids of new boards are lettered on
purpose, so a date or a version in prose can never look like a task id.

| Board | What it holds | Status |
| --- | --- | --- |
| [pillars](pillars/README.md) | Modules and Extensions as described in `project.md`: naming, module runtime, extensions layer, core hardening, boundary test, delivery, route ownership | 3 open (PILLAR-04 closes with PILLAR-08; PILLAR-06 and PILLAR-08 await owner acts), 2026-12-06 |
| [updates](updates/README.md) | Update channel and release-platform work, resumed from the pushed branch `update-kanal`; UPDATE-02 adds the MIT publication of the platform's own source (`releases.gestalt`) | 1 in progress (code merged 2026-12-05; platform end-to-end open), 1 open (UPDATE-02), 2026-12-11 |
| [panel-ui](panel-ui/README.md) | Panel visual and interaction fixes, each one measured against the live route | mostly closed |
| [v1.2](v1.2/README.md) | Security and robustness hardening round | closed |
| [v1.3](v1.3/README.md) | Field types, events/hooks, tokens, webhooks round | closed |
| [v1.features](v1.features/README.md) | The 18 feature-documentation long tasks | all built; remaining quality gaps run in v1.2/v1.3 |
| [format](format/README.md) | Content format migration: the `===` block format → classic YAML frontmatter (Decision 0050) — unified reader, writer, migration CLI (`content:migrate`), hard cut + tripwires, docs, operator migration | 6 rows: **6 🔵 Open**, counted from the table 2026-12-11 |
| [quality](quality/README.md) | Follow-ups from the architecture assessments: credential rotation + history decision, panel `app.js` decomposition, flat-file scale tripwire (2026-12-05 pass) plus API gate coverage, panel megazones, CI single source, file-cohesion ratchet, large-class splits, SCA gate, extension trust model, lean-core budget, same-field concurrency (2026-12-07 pass), plus module class-name ownership, panel state ownership, server-config dot-path parity and the layer vocabulary (2026-12-08 pillars/panel review), plus the served published-mirror second copy and the CI runner-egress dependency (2026-12-08 post-merge verification), plus the six architecture-iteration rows and the four architecture-revision rows (2026-12-08) (2026-12-09: the `blueprint` large-class split, the date-field hole it surfaced, and the publish-gate rebuild after `docs/` went public) (2026-12-09: the QUALITY-18 stack, ARCH-01 and the QUALITY-27 fix merged) (2026-12-10: QUALITY-29, the API-token name reaching a quoted attribute unescaped, and the QUALITY-05 status cell corrected against the measured file) (2026-12-11: the third multi-role pass — API response convention, autoloader exactness, the `store.js` split, the `admin.css` token ratchet; same day, product pass — PHP floor runtime leg, panel accessibility, Markdown-subset decision, deployment preflight, published performance numbers; same day, operator instruction — QUALITY-50, the single-public-history migration of Decision 0048) | 63 rows: **49 ✅ Merged**, **3 🟡 Partial**, **11 🔴 Open**, counted from the table 2026-12-11 |

Working a task: the five-phase workflow in `.agents/skills/gestalt-workflow/SKILL.md` — one
task = one worktree, test-first, PR to `main`, the merge is the maintainer's act (Decision
[0004](../decisions/0004-merge-into-main.md)).
