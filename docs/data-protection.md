# The data-protection posture

This note draws one boundary: what the product does with data on an
install, and what the operator of that install owes under the law that
reaches them. It is not legal advice and it does not pretend to be — a
self-hosted MIT CMS does not ship GDPR compliance. It names its surface:
the cookie and session it sets, the personal-data surfaces it carries,
what each one retains — so an operator (or their DPO) can answer the
first adoption question with a measurement instead of a guess.

## What the product does

**One session cookie, shared.** A signed-in install sets one session
cookie — `PHPSESSID`, `Path=/`, `HttpOnly`, `SameSite=Lax` (the default;
an install may change the policy), `Secure` when the site is served over
HTTPS — shared across the panel, the API and the frontend. One session,
one cookie; no tracking cookie, no third-party cookie. Sessions expire
after a period of inactivity, and signing out destroys the session
([user guide](user-guide.md#signing-in)).

**The activity feed is derived.** The panel's activity view is not a log
the product keeps: it is derived from the content lifecycle — revisions,
trash and page modification times. There is no independent store behind
it; pruning the underlying revisions and trash removes the feed's
history with them.

**The MCP audit file is the one stored surface.** With the MCP extension
active, every `tools/call` is audit-recorded — actor (the token's user),
tool, target (names and ids only), result, timestamp — in
`content/mcp_audit.jsonl`. Never content bodies, never field values,
never token material. The file is append-only, confidential (mode 0600,
denied by the shipped server rules), and it is the review record a human
holds before publishing an agent's draft.

## Retention

- **The MCP audit file** carries a configured retention posture:
  `audit_retention_days` (default 90; `0` keeps everything) and
  `audit_retention_max` (newest-N cap; `0` = no cap), in the extension's
  config home — `extensions/mcp/config.json` with
  `extensions/mcp/runtime/config.json` as the machine-local override.
  The named act applies it: `cli/gestalt mcp:audit-prune`. The recorder
  stays append-only; the act is an explicit operator act that filters the
  file — the one writer that rewrites it. Records appended while the act
  runs fall in its named window: run it outside the request peak, or
  accept the window.
- **The activity feed** has no retention door of its own: it is derived,
  and its door is the content lifecycle (the operator prunes revisions
  and trash). No second retention surface is invented for it.

## What the operator owes

The legal layer belongs to the operator of the install they run:

- the lawful basis for the processing described above;
- cookie and session notices, an imprint and a privacy statement, as the
  law that reaches them requires;
- a data-processing agreement where a third party hosts or processes on
  the operator's behalf.

The product discharges none of these. It names what it does so that the
operator's own statements can be true — that is the whole of this note.