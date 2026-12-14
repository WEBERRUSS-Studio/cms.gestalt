# 0072 — The 0.1.0 update story: git-deploy is the day-one path; the signed channel is promised with named prerequisites

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** agent (REL-02, measurement, record) against the approved board
row; the release board's operations lens opened the question, this record
decides it

**Related:** Decision 0032 (the update channel *is* the release platform),
Decision 0064 (the trust anchor is operator-owned and ships empty), the
release board (REL-01…04), and the updates board's outcome rows UPDATE-01
and UPDATE-02.

## Context

The update machinery is merged, fail-closed and honest: `update:apply`
refuses while `update.enabled` is off, refuses on a git checkout and names
the checkout, and refuses without a signature from a pinned key (Decision
0064: the anchor ships empty by design). What the 0.1.0 adopter cannot
learn on day one is **which path actually delivers security fixes**,
because the platform the channel talks to has no public endpoint
(UPDATE-01's remaining work is human acts; public source publication is
the platforms board's future work), and no artifact has ever been signed
(REL-03).

Measured doc drift while writing this record: `roadmap.md` described the
channel's verification as a **minisign** signature; the implementation is
sodium **Ed25519 over the artifact's hex SHA-256** (`artifact-verifier.php`,
`bin/sign-artifact.php`). A reader auditing the trust model against the
roadmap was looking for the wrong format.

The three options as the board states them: (a) signed channel live at
release; (b) git-deploy primary for 0.1.0, the channel promised later with
named prerequisites; (c) both, one named default.

## Decision

1. **For `0.1.0`, git-deploy is the primary day-one update path.** The
   adopter clones the public repository, updates with `git pull` after a
   `cli/gestalt backup`, and the shipped `Migrator` brings content
   migrations up. This path needs no platform, no studio key and no
   signed artifact — it exists the moment the tag exists.
2. **The signed channel is not withdrawn — it is promised with named
   prerequisites**, in this order: a provisioned trust anchor and the
   first signed artifact (REL-03), the end-to-end operator drill against
   a real artifact (REL-04), and the platform's public endpoint
   (UPDATE-01's platform acts). Until all three are done,
   `update:check`'s honest refusal is the product's answer, and the
   README/runbook say which path is live.
3. **The install-time sentence.** README's installation section and the
   operator runbook each name the day-one path in one sentence, pointing
   at the two paths' section; an adopter learns how this install gets
   security fixes before they need them.
4. **Doc truth is part of the release act**: `roadmap.md` names the real
   scheme — sodium Ed25519 over the hex SHA-256, keys pinned via
   `CMS_UPDATE_TRUSTED_KEYS` plus `site/update-trust.php` (0064) — not a
   format the code never implemented.

## Consequences

- REL-03/REL-04 stop being "the release" and become "the channel's debut"
  — the release itself is not blocked on the platform (REL-01's tag +
  artifact verification stand on the git path).
- The updates board re-points: UPDATE-01's remaining human acts are
  named as the channel's prerequisites, UPDATE-02 stays the publication
  outcome row; nothing on it is silently re-scoped.
- One sentence, two places, identical wording of the fact: **day one is
  git-deploy; the channel arrives with its anchor, its first artifact
  and its drill.**

## Alternatives (briefly)

- **(a) channel live at release**: the endpoint does not exist and no key
  is provisioned — the release would ship a promise the software refuses
  to keep; rejected.
- **(c) both, one named default**: with no live channel there is no
  second path to be default; rejected as unimplementable today — this
  decision is (b) with the path to (c) named.
