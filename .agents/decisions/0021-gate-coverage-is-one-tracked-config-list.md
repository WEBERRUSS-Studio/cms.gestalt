# 0021. What the gate covers is one tracked config list — and a deploy-time key never lands in machine-local state

**Date:** 2026-10-31
**Status:** accepted
**Task:** C33 (evidence: the site repository's audit of the gate's public endpoints, 2026-10-31 — that repository is not public; the site-side rule is that repository's Decision 0038)

## Finding (measured)

Gate coverage of a plugin endpoint was a property of that file's source, and no
artifact in the product could state the rule:

| Endpoint | Why the gate answered there | Answer on production, anonymous |
| --- | --- | --- |
| `plugins/rss/feed.php` | `feed.php:33` calls `PluginManager::loadActivated()` | **401**, 7 889 B challenge |
| `plugins/tts/stream.php` | `stream.php:41` same call | **401**, 7 901 B challenge |
| `plugins/server-stats/api.php` | never boots the lifecycle | **200**, public telemetry |
| `plugins/live-stream/api.php` | never boots the lifecycle | **503**, reached its own refusal |

Measured 2026-10-25 (B16 finding F2) and re-measured 2026-10-27 (T11) and
2026-10-30 (B18, `ops/gate-coverage-check.mjs --live`). The consuming project had
already written the intended split into `www/plugins/password/config.json` — but
under the key **`public_endpoints`** (B18), while the rule family that asked for
the mechanism names it **`public_paths`** (this repo's decision 0019 rule 2,
the plugins rule and skill (both since renamed under the extension naming — `.agents/rules/extensions.md`, `.agents/skills/cms-gestalt-extension/`), and the
consuming plan `docs/features/plugin-audit-remediation.md`). Two names for one
rule, and **neither read by any code**: measured 2026-10-31, `grep -rn
public_endpoints` hits that config file and the site's offline CI script,
nothing in `core/` or `plugins/password/`. So the config line claimed a property
the design did not have, under a name the design did not use.

Second finding, from the same pass. `password_gate_apply_form()` builds
`$clean` from the **merged** config and `Gate::updateConfig()` persists `$clean`
into `runtime/config.json`. Reproduced: a save of `session_minutes` on a config
carrying `public_paths` writes both telemetry entries into the runtime file.
Since the merge order is defaults < `config.json` < `runtime/config.json` <
site config, that copy **wins over the tracked file**: the first settings save
freezes the exemption list on that host and every later change to the tracked
list has no effect there. Nothing in the panel shows the runtime file, so the
freeze is invisible.

## Decision

1. **The gate owns the coverage rule.** `Gate::enforce()` consults one config
   list, `public_paths`, and returns for a named endpoint. Coverage is the
   list; booting the lifecycle stays the *way* an endpoint becomes reachable
   through the gate, not the thing that decides whether it is exempt.
2. **Matching is on the executed file, resolved** (`SCRIPT_FILENAME` relative to
   `plugins/`), never on the URL. Consequences: a `../` cannot name its way in,
   and a page request produces no endpoint — **the list can never open a page**,
   only a plugin endpoint. Default `[]`: with no list, everything that boots the
   lifecycle follows the gate.
3. **A malformed entry is refused, never repaired, and never silent.** It
   exempts nothing; `status()` reports refused entries and the settings page
   names them. Fail-closed is the default shape for this plugin.
4. **`public_paths` is deploy-time state, not installation state.** It gets
   no panel field, and `password_gate_apply_form()` strips it from what a save
   persists. The rule that decides this: **a key whose change is a reviewable
   content-exposure decision must not be writable into a gitignored file that
   merges above its tracked source.** Installation state (`enabled`,
   `password_hash`, `session_minutes`) may live in `runtime/config.json`;
   exposure decisions may not.
5. **One name: `public_paths`.** The rule family said it before the code existed
   (0019 rule 2, the plugins rule, the plugin skill); the consuming project's
   B18 config had written `public_endpoints`. The mechanism ships under the name
   the records use, and the consuming snapshot renames its key in the same
   round-trip (its CI gate reads the key by name, so the rename is one config
   line and one script, and its audits keep the old name as history).

## Consequences, stated

- **Cost:** a project that wants an endpoint public during a lockdown edits a
  tracked file and deploys. That is the point — the exemption becomes a reviewed
  change (site decision 0038 point 3), and it is why there is no field for it.
- **What this does not do:** it does not put the gate in front of endpoints that
  never boot the lifecycle. Under the nginx constraint (every URL maps to a real
  `.php` file) there is no central request path to hang it on; whether such a
  file boots the lifecycle stays visible in that file, and the consuming
  project's `ops/gate-coverage-check.mjs` is the artifact that forces each
  reachable file to name its door.
- **Existing installs:** a runtime file that already carries the key keeps its
  value until the next save, which now drops it. After that save the tracked
  list decides again.
- **For any plugin that adds a config key:** the split in point 4 is the test —
  write it from the settings form only if a host may legitimately hold a
  different value than the repository does.
