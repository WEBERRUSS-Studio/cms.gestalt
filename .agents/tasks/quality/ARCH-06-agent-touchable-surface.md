# ARCH-06: State the agent-touchable surface

> **Priority:** 🟡 P2 | **Status:** 🟡 In progress (branch `docs/arch-06-agent-touchable-surface`, PR → `main`)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `d17aaa00`
> **Source:** `.agents/notes/architecture-iteration-plan.md` § 4, Iteration 5
> **Related:** [QUALITY-11](QUALITY-11-lean-core-budget.md), [QUALITY-10](QUALITY-10-extension-trust-model.md), `AGENTS.md` § Session settings

`AGENTS.md` says: "New features are built **only** by adding files under `modules/` or
`extensions/`" and "**agents never modify `/core`**". That is true for backend domain code and
hook behaviour. It is not true for the surfaces most features actually touch:

| Surface | Size | Status under the sentence |
| --- | --- | --- |
| `panel/js/app.js` + `panel/js/**` | 11 155 lines in `app.js` alone | Core — every UI feature is a Core change |
| `api/` | 81 files, 8 567 lines | Core — transport, but a feature usually edits it |
| `site/templates/`, `site/components/` | shipped templates | Site structure, neither `modules/` nor `extensions/` |
| `content/` | the site's own content | Data, not code, but not a layer either |

An agent reading the rule literally would conclude a panel feature is forbidden; an agent reading
it as "backend only" would be right and the rule would be a half-truth.

## Subtasks

- [x] 1. Write the precise sentence, with the four rows above, in `AGENTS.md` § Workflow or
      § Core/modules/extensions. Keep it short: one paragraph plus the table. — new
      `AGENTS.md` § "The surfaces an agent works in (ARCH-06)", placed directly under the
      Extensions System agent rule it qualifies: one clarifying paragraph + the six-surface table.
- [x] 2. State the **route** for each non-layer surface: a panel feature is a Core PR that
      names the panel; an API endpoint change is a Core PR that names the endpoint; a template
      change is a site-structure PR. "Core PR" already has a meaning in the workflow — reuse it. —
      Route column: modules/extensions open (feature PR); `core/` task PRs only (`fix/`/
      `refactor/`/`chore/`, never feature placement); `api/` task PRs keeping URL/gates/wire
      shape; `panel/` task PRs with designer authority for design decisions; `site/` task PRs
      under the template/penpot skills.
- [x] 3. Check the rules for contradictions: `rules/core-separation.md` § "What an agent may
      touch" and `rules/javascript.md` / `rules/css.md` must agree. — `core-separation.md` gained
      the disambiguating bullet ("this section decides feature placement, not who may work
      elsewhere") and points at the one place the surfaces are stated; `javascript.md`/`css.md`
      already govern panel work and now clearly can.
- [x] 4. If the maintainer instead wants panel routes opened to agents (e.g. a
      `panel/features/<slug>/` convention), that is a structural decision (ARCH-05 shape) and
      belongs in its own row — not a wording fix. — no structural change made; the statement
      records what the boards already do (route waves, endpoint waves) as governed task work.

## Definition of Done

- [x] A reader can answer "may an agent change this file?" from `AGENTS.md` alone, for all six
      surfaces: `core/`, `modules/`, `extensions/`, `panel/`, `api/`, `site/templates/`.
- [x] No rule file contradicts the sentence. — the one contradicting section fixed above.
- [x] The statement matches the **measured** enforcement: `CoreBoundaryTest` covers Core ↔ modules/
      extensions; nothing claims enforcement where there is none. — the table names the gate per
      surface (`CoreBoundaryTest`, `ApiGateCoverageTest`, Jest/Playwright, the skills), and claims
      test enforcement only where a test exists.

## Notes

- This is a documentation row with a decision inside it. It changes no code and no boundary; it
  stops the boundary from being sold as wider than it is.
- QUALITY-11 asks whether "lean core" should be a budget or a changed claim. This row is the
  companion question for "agent safety": what exactly is the sandbox?
