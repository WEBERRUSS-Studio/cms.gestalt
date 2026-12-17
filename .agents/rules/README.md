# Rules — project standards and operating rules

Curated rule set for cms.gestalt. One file = one topic: imperative rules, a short
"why", verification or example, links.

## Two zones — what of this directory is public

`.agents/` is split (2026-12-07). The rules an outsider needs to build **modules,
extensions and templates** for this CMS are published; the rules that run **this
project's own development** are not.

The split's old machinery — a `bin/publish-paths.txt` allowlist plus
`tests/core/PublishPathsTest.php` — survived the 2026-12-11
cutover repurposed, not retired (one public history, no filtered branch):
there is one public history now, and the separation lives in the **content**.
Internal operational knowledge (task boards, orchestration notes) is authored in
the ops repository and never pushed here; tracked files are scrubbed at writing
time, not filtered at publish time. This table's internal column names the
topics that stay out; it is a reading guide, not an enforcement mechanism.

| Published | Internal (exists, not published — do not link to it from published files) |
| --- | --- |
| `00-prime-directive.md` | `agent-orchestration.md` — task panel, subtasks, model routing |
| `naming-and-structure.md` | `version-control.md` — branch and commit mechanics of this repository |
| `php.md` | `release-process.md` — version bump, tag, CI of this project (internal procedure documents are authored in the operations repository since the 2026-12-11 working-records move; this one **exists there** — a published file citing the path is pre-cutover residue; the public substance of the procedure is Decision [0023](../decisions/0023-first-public-release-is-0-1-0.md) and the CI contract in `.github/workflows/ci.yml`) |
| `javascript.md` | `changelog.md` — how this project writes its changelog (written 2026-12-13, QUALITY-56) |
| `css.md` | `README.md` — this file's own maintenance history |
| `security.md` | |
| `robustness.md` | |
| `content-and-i18n.md` | |
| `debugging.md` | |
| `core-separation.md` | |
| `extensions.md` | |

The split is by **audience**, not by sensitivity: nothing here is secret, but the
internal half describes how this team works (its forge, its task board, its release
mechanics) and a published file that points into it is a broken link for the person
the public half exists for.

## Use

- **Session start:** `00-prime-directive.md` + the rules of the area being worked in
  (PHP / JS / CSS / content).
- Rules override general habits. Where code and rule diverge: the code is the fact,
  the rule is the goal — fix the deviation as a task, do not quietly adopt it.

## Structure

- `00-*` = invariants (apply to everything; no exception without a decision record).
- Every other file is thematic — **no priority ordering** (the earlier `NN-` prefix
  encoding was undefined and was removed).

## Maintenance

- Changes via feature branch + PR → `main` (see the internal `version-control.md`,
  or Decision 0002 in the published decision set).
- Rule changes with broad reach → additionally a decision record in `../decisions/`.
- Rule files stay lean (target ≤ 80 lines). When a file grows: split it.

## Revision 2026-12-13 (QUALITY-56: the changelog rule gets its file)

| Change | Where |
| --- | --- |
| `changelog.md` — the format rule the index always named, written at last: one bullet per user-visible change, ≤ 320 characters, four sections, `[Unreleased]` until the publish act, released sections immutable | `changelog.md`; `CONTRIBUTING.md` carries the short form |
| The retired publication machinery (`bin/publish-paths.txt`, `tests/core/PublishPathsTest.php`) no longer cited as the authority — the 2026-12-11 cutover moved the separation from branch to content | this file's zone section |

## Revision 2026-12-07 (two-zone split, language of the published half)

The published foundation had to be English first: it was written partly in German,
and a contribution guide that assumes the reader's language is not a contribution
guide. 123 of 299 content lines of the template skill, 58 of 374 of the Penpot skill
and several rules were German; both skills also named APIs that no longer exist
(`FieldRegistry::registerType()`, `FieldRegistry::getType()`), which is worse than no
skill at all. Details and measurements: the `docs(.skills)` / `docs(.agents)` commits
of 2026-12-07 and Decision-record language note in `../decisions/README.md`.

| Change | Where |
| --- | --- |
| Skills and the 11 published rules normalized to English; stale API claims corrected | `../skills/gestalt-template`, `../skills/penpot-to-gestalt`, `../skills/gestalt-extension`, the published rules |
| Decision records the published rules cite, normalized to English with a provenance line (decision, wording, measurements unchanged — the rule protects the decision, not the language) | `../decisions/` |
| Publication boundary for `.agents/` — allowlist entries plus a test that the internal subareas stay out | `bin/publish-paths.txt`, `tests/core/PublishPathsTest.php` |
| A published file may not link into the internal half | this table; the internal names are named, not linked |

## Revision 2026-09-15 (language of comments)

`SYSTEM.md` § Workflow had always required documentation and code comments to be
English — visible nowhere in the places agents actually read (`AGENTS.md`, `php.md`,
`javascript.md`). Consequence: newly written code (among others `tests/e2e/`) was
commented in German.

| Change | Where |
| --- | --- |
| Rule added sentence by sentence | `AGENTS.md` § Coding Conventions, `php.md`, `javascript.md` |
| Scope recorded | code comments, docblocks, developer documentation (READMEs, test names, `.agents/**`) in English; `AGENTS.md` and `.agents/rules/` deliberately German |
| Existing backlog recorded | the e2e innerHTML follow-up note (ops zone) documents why an existing `innerHTML` backlog was not changed in the same pass |

The last row of that table is superseded on 2026-12-07 for the published half of
`.agents/rules/` — see above. The internal half stayed German until it moved zones.

## Revision 2026-09-09 (standards editor)

The set referenced from `AGENTS.md` as `.pi/rules/*` (19 files) never existed — every
reference was a dangling link. Assessment and iteration:

| Assessment | Result |
| --- | --- |
| 19 files only referenced, never material | 15 files material in `.agents/rules/` |
| Redundancy: "Iron Loop" in 2 files, "Vanilla-first" in 4, "Caching" in 2 | 1 canonical location each, the others refer |
| `NN-` prefix with no defined order (5× `10-`) | prefix removed, only `00-` for invariants |
| 60-extensions referenced a marketplace | aligned with Decision 0006 (ZIP upload only) |
| 10-version-control carried no workflow decision | aligned with Decision 0004 (PR → `main`) |
| Naming & file structure, robustness & efficiency, content & i18n overlapping | consolidated to 1 file each |

**Old → new mapping:** `10-naming-and-style` + `10-file-structure` →
`naming-and-structure.md`; `10-php` → `php.md`; `20-javascript` → `javascript.md`;
`40-css-and-ui` → `css.md`; `10-security` → `security.md`; `10-robustness` +
`50-efficiency` → `robustness.md`; `10-version-control` → `version-control.md`;
`20-changelog` → `changelog.md`; `30-release-process` → `release-process.md`;
`40-content-format` + `20-i18n` → `content-and-i18n.md`; `40-debugging` →
`debugging.md`; `50-core-separation` → `core-separation.md`; `60-extensions` →
`extensions.md`; `30-orchestration` → `agent-orchestration.md`; `00-prime-directive`
→ unchanged (invariant).

## Revision 2026-12-04 (three-pillar vocabulary, Decision 0031)

`project.md` described Core/Modules/Extensions; the code called the extensions layer
"plugins" throughout. Decision
[0031](../decisions/0031-name-the-layers-core-modules-extensions.md) fixes the
vocabulary (hard break, no migration — 0.1.0 is unreleased, Decision 0023) and
**deletes** the marketplace machinery instead of leaving it disabled (0006, as
changed by 0031).

| Change | Where |
| --- | --- |
| `50-core-separation` rewritten: three layers, the infrastructure criterion, the agent boundary | `core-separation.md` |
| `plugins.md` → `extensions.md` (with a transition marker: physically the layer stayed `plugins/` until PILLAR-03) | `extensions.md` |
| References in `AGENTS.md` and `tests/core/extensions/BundledExtensionManifestTest.php` pulled along | there |
