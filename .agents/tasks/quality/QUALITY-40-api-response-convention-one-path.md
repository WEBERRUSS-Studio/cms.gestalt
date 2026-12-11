# QUALITY-40: One API response path — the emission idiom is one, the wire shape stays

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 on `main` @ `c635948b`
> **Source:** `.agents/audits/2026-12-08-architecture-codebase-assessment.md` F3 / recommendation 2
> (open at that date and still open); `.agents/notes/revision-plan-2026-12-11.md` § 3

Three generations of response idiom sit side by side under `api/`. Measured today across the 83
PHP endpoint files: **71** contain `echo json_encode(`, **34** use `JsonResponse`/`jsonApi*`
(sometimes the same file uses both), **66** call `http_response_code()` directly — while
`api/bootstrap.php` already sets the JSON content type and `jsonApiSuccess`/`jsonApiError`/
`jsonApiResponse` (`core/helpers.php`) are declared `: never`, which is why ARCH-12 could delete
57 redundant `exit;` statements. The consequence the audit named: inconsistent status/error shapes,
a duplicated preamble, and a second style for every new endpoint to choose from. `AGENTS.md` § API
Endpoints actively teaches the split ("Return JSON: `Response::json([...])` **or** manual
`echo json_encode(...)`").

Boundary this row does not cross: endpoints keep their URL, their auth/CSRF gates and their wire
shape verbatim (PILLAR-07, AGENTS.md § surfaces). This row changes **how** an answer is emitted
inside `api/`, never **what** goes over the wire.

## Subtasks

- [ ] 1. **Decide the one path and record it.** Candidates are measurable: the `jsonApi*` helpers
      (`: never`, phpstan-known, already used by the newest endpoints) vs `JsonResponse`. The
      decision record is required because `AGENTS.md` and `docs/developer-guide.md` currently name
      both paths — the fix travels with the decision.
- [ ] 2. **Ratchet gate red-first** (the `FileCohesionRuleTest` shape): a scanner over `api/` counts
      the three manual idioms; a baseline file lists the current per-file occurrences and may only
      shrink; a new occurrence in any file fails. Mutation-prove both directions (plant a violation
      → red; a stale line → red).
- [ ] 3. **Convert in per-folder waves** (`entries/`, `pages/`, `collections/`, `files/`, `users/`,
      `tokens/`, `extensions/`, `trash/`, …), one PR per folder: mechanical substitution, the
      response body and status byte-identical. Pin first: extend `apiWireContract.test.js` with
      sampled request/response fixtures per folder before its conversion; a `curl` diff against the
      named endpoints is the wave's exit proof.
- [ ] 4. **The preamble question — decide, do not drift.** Measure the duplicated auth + CSRF +
      rate-limit preamble exactly (`ApiGateCoverageTest` already parses every file — reuse the
      shape). Decide: keep the per-file block (the file stays the gate-parsed unit — the honest
      reading under the no-rewrite rule) or extract one bootstrap helper. If a helper is chosen,
      `ApiGateCoverageTest` must be widened to see through it in the same PR — a gate blinded by a
      helper is a regression this row is not allowed to create. Record the choice as a decision.
- [ ] 5. **AGENTS.md § API Endpoints and the developer-guide follow the decision** — the teaching
      sentence names one path once the baseline is small enough to make the rule true.

## Definition of Done

- [ ] The idiom baseline is empty, or carries only allow-listed exceptions with a named reason each.
- [ ] One response path in prose and in code; `AGENTS.md` no longer offers two.
- [ ] Wire shape unchanged: sampled `curl` bodies/statuses byte-identical before/after each wave;
      the E2E suite untouched and green.
- [ ] `ApiGateCoverageTest` green on every wave head; suite, PHPStan (baseline stays at zero) and
      Jest green.

## Notes

- `phpstan-baseline.neon` is **empty** since ARCH-13 (2026-12-10) — conversion waves keep it at
  zero; a wave that needs a new baseline entry mis-converted and fixes the conversion instead.
- Feature PRs that touch an endpoint convert that endpoint on the way (the ratchet makes an
  unconverted new endpoint impossible anyway).
