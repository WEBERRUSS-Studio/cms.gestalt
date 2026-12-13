# 0064 — The update trust anchor is operator-owned (additive)

- **Status:** Accepted
- **Date:** 2026-12-13
- **Deciders:** agent (analysis + record) + maintainer (ratification by merge)
- **Related:** [0032](0032-update-channel-is-the-release-platform.md) (the trust anchor is pinned
  in code, §4 — this record keeps that and adds the operator door), [0060](0060-managed-mode-is-installation-level-the-operator-is-a-channel.md)
  (the operator-owned-file pattern — `site/managed.php` — applied to the anchor here),
  [0007](0007-update-manifest-signing-required.md) (no permissive fallback — the anchor fails closed),
  [0059](0059-extensions-are-managed-from-the-terminal.md) (the operator channel is `cli/gestalt`)

## Context

The self-updater's trust chain is decided but incomplete at its root. Measured at the time of
writing:

- `CMS_UPDATE_TRUSTED_KEYS` (`core/version.php`) is the anchor: a `key_id => base64 ed25519
  public key` map. It **ships empty** — and empty means *no update is ever applied* (fail closed,
  0007's invariant). The product's first release has not pinned its key yet.
- `ArtifactVerifier::trustedKeys()` (`core/update/artifact-verifier.php`) resolves the anchor as
  `config('update.trusted_keys', constant('CMS_UPDATE_TRUSTED_KEYS'))` — a config override in the
  **shared** `site/config.php`, falling back to the code constant. `ArtifactVerifier::verify()`
  refuses on an empty set, an unknown `key_id`, a missing signature, or a mismatch; `GET /api/v1/keys`
  is never consulted (0032 §4).
- The panel does **not** write the anchor today: the site-settings endpoint read-modify-writes only
  `title`/`description`/`language` under `withSiteConfigLock()`; the only API surface that names the
  keys lists key *ids* read-only. The config override is a staging/tests seam, not a panel write path.
- A third-party operator who runs **their own** release platform has no way to pin their own key
  except **forking the core** to edit the constant. The fork then diverges, and every core update
  re-applies the pin.

The question: where does the anchor live, who may write it, and how does an own-platform operator
pin their key without forking — while every 0032 non-negotiable holds?

## Decision

**The anchor is the union of a code pin and an operator-owned file.**

1. **The code pin stays the product's official anchor.** `CMS_UPDATE_TRUSTED_KEYS` keeps its shape
   and its fail-closed emptiness. It ships with the release, so an official installation verifies an
   official release out of the box (0032 §5's own-key story). It is written only by a core change.

2. **The operator anchor is `site/update-trust.php`, written only by `cli/gestalt`.** A new
   `update-trust:list | add <key_id> <base64-pubkey> | remove <key_id>` command set owns it. The file
   returns a `key_id => base64 ed25519 public key` map. It is **outside every panel write path by
   construction** — the same property (not invariant) 0060 relied on for `site/managed.php` — and it
   is already covered by the shipped server rules (Apache denies `site/.*\.php$`, nginx denies
   `^~ /site/`), so it is never served. The CLI validates before writing, backs the file up before
   every write, and logs one line per write (0060 E5). **No panel endpoint ever writes the anchor.**

3. **Resolution is a union, keyed by `key_id`, and fails closed on collision.** An installation
   trusts the code pin ∪ the operator file:
   - a `key_id` in exactly one source is trusted with that material;
   - a `key_id` in both with **identical** material is trusted (no collision);
   - a `key_id` in both with **different** material is **not trusted** — that id is refused, never
     silently overridden. A key-confusion attempt (an operator file shadowing the official id with
     different bytes) fails closed like every other unverifiable package (0007).

   The existing `update.trusted_keys` config override stops being the operator-facing mechanism; it
   stays as the verifier's test/staging injection seam and is documented as such.

4. **No suppression.** The operator file is additive; it cannot remove or disable the code pin. A
   fully self-owned installation still trusts the studio's official key. This is decided, not
   overlooked — see Alternatives for the cost and the revisit clause.

5. **Key rotation honours 0032's overlap requirement.** During a rotation both the outgoing and the
   incoming key are listed (code pin for the official key; the operator file via `update-trust:add`
   for an operator key). An installation must pin the incoming key **before** a release signed with
   it arrives — it cannot learn a new key from the host it is verifying. `update-trust:remove`
   retires a key only after the overlap closes.

6. **The operator file joins backups.** Public keys are not secret, but their *presence* is
   installation state: a restore must reproduce the anchor or updates stop verifying.
   `site/update-trust.php` is backed up by the same mechanism as `site/managed.php` and
   `site/config.php`.

### The gate-matrix consequence, as testable promises

- **The panel never writes the anchor:** no panel endpoint writes `site/update-trust.php` (outside
  every panel write path by construction); the update-info surface stays read-only (key ids only).
  A test pins that no panel write path reaches the file.
- **`GET /keys` is never the authority** (0032 §4, unchanged) — the host that serves the bytes never
  decides which key is trustworthy.
- **No permissive fallback:** empty union → refusal; unknown `key_id` → refusal; missing signature →
  refusal; digest or signature mismatch → refusal; a `key_id` collision with different material →
  refusal. Each is a test on `ArtifactVerifier`.
- **The CLI is the only writer,** and it validates, backs up, and logs (0060 E5's shape).

## Consequences

- **Arrives:** `site/update-trust.php` + the `update-trust:*` CLI commands + the union resolution in
  `ArtifactVerifier::trustedKeys()` + the collision-refusal tests + the backup row + docs (the
  trust-anchor section names the operator door).
- **Official installations are unchanged:** they verify the official key from the code pin; the
  operator file is absent and the union is the code pin.
- **Own-platform operators stop forking:** they pin their key with `cli/gestalt update-trust:add`,
  outside the core, rotatable with `remove` after overlap.
- **What gets harder:** the anchor now resolves from two sources, so the union + collision rule is a
  documented, tested contract (not a config default to rely on). The operator file is one more
  operator-only file to keep out of panel write paths — the cost 0060 already pays for `managed.php`,
  paid once more, in the same proven shape.

## Alternatives (briefly)

- **Code pin only (status quo).** Rejected. Cost: every third-party operator runs their own platform
  **forks the core** to pin their key — the divergence and re-apply-on-every-update pain — and the
  only non-fork path left is the config override in the shared document, exactly the "invariant to
  test forever" shape 0060 moved `managed.php` out of.
- **Operator file only (code pin removed).** Rejected. Cost: every installation, official included,
  must write the operator file via CLI before any update verifies — a setup footgun (install → check
  → refusal because no key is pinned → the operator must discover the CLI step) — and the official key
  no longer ships with the product, weakening the out-of-the-box trust story 0032 §5 decided.
- **Suppression (the operator file may disable the code pin).** Rejected *for this record*. Cost of
  adding it: a second resolution mode (file present → ignore the code pin) that must be tested
  forever, plus a footgun — an accidentally empty operator file silently disables the official anchor
  and turns into a surprising refusal. The additive union keeps **one** resolution rule. **Revisit
  clause:** if a fully self-owned vertical ever needs to sever trust from the studio key, the operator
  file's return shape is versioned and can carry a `code_pin => false` declaration then — the cost is
  named here so the extension is a decision, not a drift.
