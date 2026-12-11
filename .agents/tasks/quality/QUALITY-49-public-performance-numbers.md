# QUALITY-49: The latency claim gets numbers, or gets softer words

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 — `project.md` promises
> "near-zero latency" and "lightning-fast page loads"; `README.md` argues the same shape.
> No public record states a measured time for anything. The measurement machinery exists:
> `ScaleTripwireTest` pins render/search/list bounds at N=300 entries (cold and warm, with
> CI headroom factors) — its bounds are internal test constants, never published as results
> **Source:** third multi-role pass, product lens (`.agents/notes/revision-plan-2026-12-11.md`
> § 6); feeds the `0.1.0` pass (UPDATE-01) — a first public release should not ship its
> central performance claim unquantified

"Latency, not speed" is a stated principle of this project's voice, and the architecture
earns it structurally (no database round-trips, no framework dispatch, filesystem reads
behind a cache). But a claim repeated in every public document with no number attached is
marketing by accident. This row publishes the measured shape once, reproducibly, and ties
the wording to it — the same discipline the suite already applies to itself.

Scope is deliberately small: render, search and entry list at the tripwire's N=300 fixture
(cold and warm), one anonymous page render on a fresh install, panel first load. Hardware,
PHP version, opcache on/off and cache state are part of every number. No new optimization
work hides in this row; if a number embarrasses, that is a finding to record, not a licence
to tune silently inside a docs task.

Non-goals: no benchmark framework dependency (the tripwire fixture already generates its
300 entries), no comparison shootout against other CMSs, no number without its method.

## Subtasks

- [ ] 1. **Measure:** a repeatable harness (extend the tripwire's fixture generation, not a
      second one) printing median-of-N timings per path, cold and warm, with environment
      named. Run on the dev host and in the container; where they disagree, both numbers
      travel with their environments.
- [ ] 2. **Publish:** a short performance section (developer guide or `docs/`; README gains
      the three headline numbers and a link) stating: fixture shape, machine, PHP, opcache,
      cache state, and the tripwire bounds as the *regression* threshold — the published
      numbers are a claim the suite re-checks (a bound crossing fails CI, per QUALITY-03's
      design), not a one-off screenshot.
- [ ] 3. **Align the words:** `README.md` / `project.md` latency sentences are re-read against
      the table. Any sentence the numbers don't carry gets rewritten to what was measured —
      including, if that is the honest outcome, "fast because it does less", with the counts
      (no DB queries, N files read cold) as the evidence.
- [ ] 4. **Re-measure on the release candidate:** the numbers in the `0.1.0` pass (UPDATE-01)
      are re-run on the published tree; a drift beyond the tripwire's stated headroom is a
      release blocker named as such.

## Definition of Done

- [ ] One named command reproduces every published number; environment travels with each.
- [ ] Public claims and the table agree word for word (checked by reading both, recorded).
- [ ] The tripwire remains the regression gate; no benchmark-only code ships without a test
      or harness destination.
