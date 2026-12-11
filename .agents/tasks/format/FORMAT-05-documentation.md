# FORMAT-05: Documentation — the docs describe the format that ships

> **Priority:** 🟡 P2 | **Status:** 🔵 Open
> **Created:** 2026-12-11 | **Depends on:** FORMAT-04 (parallel-possible) | **Blocks:** —
> **Evidence base:** measured 2026-12-11 on `main` @ `c635948b`
> **Decision:** [0050](../../decisions/0050-content-format-is-yaml-frontmatter.md) · **Plan:** § 3

## Goal

Every place that states the content format describes frontmatter, with a real example —
and the README's example is pinned against the parser, so the docs cannot rot back into
the drift this migration exists to end.

## Measured

The drift, all measured 2026-12-11:

| Place | Today | Target |
| --- | --- | --- |
| `README.md:163-180` § Content structure | shows the `===` format as the product | frontmatter example, real fields |
| `AGENTS.md` § Content Files + § Content Model | "Markdown with YAML frontmatter" (wrong for `===` reality) | the claim becomes true — verify the wording matches the emitter byte-shape |
| `.agents/rules/content-and-i18n.md` | describes the locale/entry conventions | updated to the fence+body shape |
| `docs/developer-guide.md` | content-format section | updated; migration window + `content:migrate` documented |
| `changelog.md` `[Unreleased]` | — | entry with the proof in the line (house pattern) |
| `.agents/plans/`, decision 0050 | this migration's own records | consistent (no second description of the format outside these) |

The house doc-pin pattern: `ExtensionTrustStatementTest` pins a statement in three places;
`PhpFloorTest` refuses a floor the README and the matrix disagree about. The README example
gets the same treatment.

## Acceptance criteria

1. README § Content structure carries a frontmatter example whose bytes the parser accepts
   — pinned by a test that extracts the example from the README and parses it (mutation:
   corrupting the example turns the pin red).
2. AGENTS.md § Content Files and § Content Model state the fence+body shape; the "YAML
   frontmatter" sentence is now true and the entry-locale naming (`<slug>.<locale>.md`)
   is unchanged.
3. `.agents/rules/content-and-i18n.md` and `docs/developer-guide.md` describe the shipped
   shape; the developer guide carries the migration window (pull → backup → dry-run →
   migrate → verify) and the `content:migrate` door.
4. `changelog.md` `[Unreleased]` carries the entry: what shipped, the suite numbers, the
   tripwire names — English, proof in the line.
5. No doc states the `===` format as the current product again (the migration records —
   plan, decision, this board — may describe it as history).

## Verification

- `php vendor/bin/phpunit` green (the doc pins run in the suite).
- Guide read-through: a newcomer can write a valid content file from the README alone
  (the docs-README authority rule: "the code wins and the guide is a bug" — here the guide
  finally agrees with the code).

## Notes

- The `===` format may be described in the migration records as history — the tripwire
  (criterion 5) distinguishes "current product" from "recorded history" by place, the same
  way `MarketplaceStaysGoneTest` allows the decision docs to name what is gone.
