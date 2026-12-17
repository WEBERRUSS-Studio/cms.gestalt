# 0011 — cms.gestalt as an agentic CMS: `.agents/` is the learning-loop point

- **Status:** Accepted
- **Date:** 2026-09-29
- **Deciders:** user (mandate) + agent
- **Language:** normalized to English on 2026-12-07, when the development foundation of `.agents/` was opened up. Decision, wording and measurements unchanged; the German original is in the git history. The second rule's "written in German" has itself since been superseded by the project's English documentation rule.

## Context

The user's mandate: cms.gestalt is to become an **agentic CMS** — it learns from the work done on itself, records findings, and is therefore extendable by others (via LLMs). Today knowledge lives in three places with very different durability: the chat session (evaporates), `.agents/` (persists, partially unstructured), the code (not self-evidently readable). Without rules about *when* learning is written *into which* layer, every session evaporates in the chat — and every other LLM that enters the repository starts from zero.

## Decision

1. **The learning loop is part of the product, not a by-product.** Work → insight → `.agents/`, in four layers, by durability:
   | Insight | Layer |
   | --- | --- |
   | fact/observation (measurement, incident, environment) | the ops zone’s memory records |
   | working note, plan, open thread | the ops zone’s notes |
   | binding decision / standing rule | this tree’s `.agents/decisions/` + `.agents/rules/` |
   | recurring workflow (driven more than twice) | **skill** in `.agents/skills/` |
2. **Everything is written for LLMs.** The `.agents/` layers are the input for every LLM implementation (Pi, Claude Code, KiloCode, …): umlaut-capable, without chat prerequisites, with links instead of copies. An LLM that reads only `AGENTS.md` + `.agents/` + `.agents/skills/` must be able to derive the next sensible step — that is the acceptance test for every knowledge entry.
3. **Skills are the unit of distribution for workflows.** A workflow that repeats is fixed as a skill (the template for this: `penpot-to-gestalt`): SKILL.md with a routing description, roles per phase, architecture mapping, DoD. That is how a foreign LLM takes over the workflow *without* having to reconstruct the repository history.
4. **No insight ends in the chat.** Every non-trivial insight (measured values, root causes, trade-offs, mandates) is written into the right layer within the same task — the commit belongs to it, like a screenshot or a test. "Discussed in the session" is not a state.
5. **Tests are tripwires for knowledge.** Rules that must not be violated get a test that makes the violation audible (the template for this: Decision 0008, the Penpot-sync tripwire). Knowledge without a tripwire is a memory, not knowledge.

## Consequences

- The repository becomes the memory: whoever arrives new (human or LLM) reads `AGENTS.md` → `.agents/rules/` → the relevant `.agents/decisions/` → the matching skill — and works at the current state without ever having talked to a predecessor.
- Extension "by others via LLMs" is no longer a special case but the normal one: every session leaves more structure than it consumes.
- Maintenance cost arises: `.agents/` grows, notes age, skills go stale with the code. The `memory/` and `notes/` layers get re-shelved when relevance changes (note → decision, decision → superseded).
- Plugin development is the first field of application: Decision 0010 (zero template code) is operationalized through the plugin skill (`gestalt-plugin` at the time of this record — the layer was renamed to extensions by Decision 0031, and the skill is now `gestalt-extension`).

## Alternatives (briefly)

- **Knowledge only in the code** — rejected: design motives, mandates and trade-offs cannot be represented in code; every LLM would have to ask them again.
- **A central chat export / log** — rejected: unstructured dumps are not navigable and do not scale; the layering (fact/note/rule/workflow) is what makes knowledge addressable.
- **A product feature "learning module" inside the CMS itself** — deferred: the mandate targets the development of cms.gestalt (the repository as a learning system). Whether the pattern later also makes sense as a runtime feature of the CMS is its own concept evaluation.
