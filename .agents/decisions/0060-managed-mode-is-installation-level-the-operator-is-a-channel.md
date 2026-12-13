# 0060 — Managed mode is installation-level; the operator is a channel

**Date:** 2026-12-13
**Status:** accepted
**Deciders:** maintainer (planning conversation 2026-12-12 — the seven answers below are
his) + agent (measurement, record)
**Related:** [0059](0059-extensions-are-managed-from-the-terminal.md) (the sibling
decision — the extension lifecycle already lives on the operator layer; this record owns
the remaining structure surfaces and adds nothing to the extension layer),
[0031](0031-name-the-layers-core-modules-extensions.md) (mechanics vs. doors — the mode
gates doors, it changes no mechanic),
[0039](0039-privilege-is-stated-and-tested-not-a-manifest-marker.md) (privilege is stated
and tested — the mode's promise is testable, stated here as a contract),
[0021](0021-gate-coverage-is-one-tracked-config-list.md) (gate coverage is one tracked
list — the gated endpoints join the pinned operator-surface list),
[0052](0052-one-api-response-path-the-jsonapi-helpers-emit.md) (the refusal uses the one
API response path, no new wire fields),
[0014](0014-test-suite-never-writes-versioned-content.md) (the CLI tests never write
versioned content — injectable paths, fixtures in `tests/tmp/`),
[0016](0016-test-suite-never-writes-the-site-config.md) (the site-config scratch copy —
the flag file follows the same isolation pattern),
[0049](0049-every-pull-request-traces-back-to-a-forge-issue.md) (every PR traces to an
issue), the ops board `.agents/tasks/managed/` (MGD-01…06)

## Context

The product is run as a **managed service**: the operator owns the installation, the
customer gets a panel that cannot change its structure. Decision 0059 moved the extension
lifecycle to the operator layer (CLI/harness); the panel keeps the read-only list plus
per-extension settings. What remains are the **structure surfaces**: page and collection
blueprints, collection configuration and existence, and the update mutations. This record
owns those — and the CLI commands that operate them.

Measured baseline (re-measured 2026-12-13 at `6a9c0599`):

- `api/pages/blueprint.php` carries GET read + POST write in one file; the writes go
  through `validateBlueprintFields` + `serializeSafeBlueprintFields` (validation and a
  round-trip guard already exist).
- `api/blueprints/update.php` (gate `collection.edit`) writes the collection's
  `_fields.yml` via `saveBlueprint()`; `api/collections/{create,delete,duplicate,update}.php`
  own the collection lifecycle; the reads (`index`, `show`) are separate files.
- **Collection delete is a hard delete** — `Collection::delete()` walks the directory and
  unlinks everything; there is no trash path for collections.
- `api/update/` carries seven endpoints; `apply`/`schedule`/`rollback`/`download` mutate,
  `check`/`info`/`log` read. Self-update is already opt-in: `update.enabled` defaults to
  `false` and the updater refuses without it.
- The CLI carries the content/scaffold commands; no mode, blueprint or collection-delete
  command exists. The panel gates routes by permission (`store.can(...)`), not by mode.
- No managed flag or helper exists; `.backups/` exists (denied by both shipped configs)
  but carries no structure snapshots.
- `site/` is never served: Apache denies `site/.*\.php$`, nginx denies `^~ /site/` — both
  pinned by `HtaccessSyntaxTest` and probed by `bin/check-public-paths.sh`.
- **0.1.0 is unpublished** — the mode is additive for self-hosted installs (the flag is
  off by default) and free to shape for managed ones.

## Decision

The seven parts (E1–E7), as decided by the maintainer on 2026-12-12:

1. **E1 — Managed mode is installation-level, not a role.** The switch is the file
   `site/managed.php` (returning `true`); its existence *is* the mode. It is written only
   by the CLI, never by the panel. There is **no panel superadmin**: `admin` can manage
   users, and any role it could assign would be a self-promotion — a superadmin role would
   be a form field, not a boundary. The operator is a **channel** (`cli/gestalt`), not an
   account.
2. **E2 — Scope: structure and code surfaces leave the panel; content stays free.**
   Content (pages, entries, files, translations), user management, globals/site settings
   and cache clearing remain in the customer's panel. Blueprint editing, collection
   structure and update mutations are gated by the mode.
3. **E3 — Extensions are Decision 0059's, not repeated here.** The panel lifecycle doors
   are deleted for every installation and the CLI commands own the lifecycle; managed mode
   adds **no** extension gate. One decision, one board.
4. **E4 — Blueprints: the edit path is gated, the read path stays.** Admins still see the
   blueprint overview, the collection blueprint page and the page-blueprint modal — as
   read-only views that explain why saving is disabled; field help in the entry editor
   stays. The promise is about *changing* structure, not about hiding it. Consequence for
   the gate: `api/pages/blueprint.php` must check the mode **after** its GET branch —
   an unconditional check would kill blueprint reads.
5. **E5 — The operator channel is the existing `cli/gestalt`.**
   `managed:status|on|off`, `blueprint:show|validate|set` (pages and collections),
   `collection:delete`. `make:collection` already exists and stays the create path. The
   CLI works directly on the filesystem (shell access *is* the gate — no password prompt,
   0059's E5), validates before writing, backs up the structure file before every write,
   and logs one line per write to the app log.
6. **E6 — Updates: `update.enabled` stays the operator switch, the mode adds a gate.**
   Self-update is already opt-in (default `false`); in managed mode the **mutating** update
   endpoints (`apply`, `schedule`, `rollback`, `download`) are additionally managed-gated
   and the panel's update view is hidden. `check` / `info` / `log` stay readable — an
   update *notice* is not an act.
7. **E7 — The precise, testable promise:**

   > In managed mode, no panel act can change structure (a page or collection blueprint, a
   > collection's configuration or existence), introduce or execute code, or update the
   > installation.

   Not: "customers cannot break anything." Content can be damaged — revisions and soft
   delete are the answer (as 0059's record already states). The mode is an **accident
   guard with a reduced code-execution surface**, not a sandbox against an attacker who
   already holds `admin`.

**Precision — why a file and not a config key.** `site/config.php` is a shared document
written under `withSiteConfigLock()` by `api/site.php`, `api/users/*` and `api/locales/*`.
A `managed` key *would* survive the current write closures, but that is an invariant to
test forever, not a property to rely on. `site/managed.php` is outside every panel write
path by construction; it is also already covered by the shipped server rules (Apache
denies `site/.*\.php$`, nginx denies `^~ /site/`). No new deny rule is needed.

**The gate matrix** (measured against the endpoint set at mint time):

| Endpoint | Today's gate | Managed behaviour |
| --- | --- | --- |
| `api/pages/blueprint.php` | `page.blueprint` | GET stays; **POST** calls `ManagedMode::requireOff()` after the GET branch |
| `api/blueprints/update.php` | `collection.edit` | `requireOff()` |
| `api/collections/create.php`, `delete.php`, `duplicate.php` | `collection.create`/`collection.delete` | `requireOff()` |
| `api/collections/update.php` | `collection.edit` | `requireOff()` |
| `api/update/apply.php`, `schedule.php`, `rollback.php`, `download.php` | `admin` | `requireOff()`; `update.enabled` stays the operator's second switch |
| `api/update/check.php`, `info.php`, `log.php` | `admin` | unchanged (read) |
| `api/blueprints/index\|show\|docs.php`, `api/collections/index\|show.php` | `collection.view`/`collection.edit` | unchanged (read) |
| `api/extensions/*` | `admin` | not managed-gated — 0059 owns the reduction |

The refusal uses the one response path (`jsonApiError(…, 403)`, Decision 0052) with no
new wire fields; the message names managed mode. Coverage is enforced by the pinned
operator-surface list (Decision 0021 machinery) with a test on the list, so a future
structure endpoint cannot ship without the check.

## Consequences

- **Arrives:** `site/managed.php` + `gestalt\ManagedMode` (`enabled()`, `requireOff()`),
  the gate checks and their coverage row, the CLI commands (`managed:status|on|off`,
  `blueprint:show|validate|set`, `collection:delete`), structure backups under
  `.backups/`, app-log lines, panel read-only states + i18n, E2E and docs.
- **`collection:delete` archives before it deletes** — the domain surface is a hard
  delete (measured), so the CLI archives the whole collection directory to
  `.backups/collections/<name>/<ts>/` first; the name is retyped unless `--yes`.
- **The panel keeps reading structure** — read-only states explain the mode instead of
  hiding the surface (E4); deep links show the managed state, not an error toast.
- **Docs** carry the mode: developer guide (flag, gate list, CLI reference, recovery
  runbook, the honest promise), AGENTS.md, the template skill's blueprint workflow,
  the changelog.
- **What deliberately does not happen:** a panel superadmin; role-model changes (the
  customer's top role stays `admin`, scoped by mode not by role); MCP structural tools
  (0056 keeps MCP editorial); extension settings moved to the CLI (0059's E3 keeps them
  in the panel); URL-fetch install; a revision system for `_fields.yml`/`_config.yml`
  (backup-before-write is the answer); permanent removal of the panel blueprint editor
  for every installation — the flag keeps the current behaviour for self-hosted installs
  that never enable the mode.

## Alternatives (briefly)

- **Panel superadmin / role split:** rejected — a role `admin` could assign is a
  self-promotion, not a boundary; the panel is role-scoped, not boundary-scoped.
- **Config key in `site/config.php`:** rejected — the shared write paths make it an
  invariant to test forever; the own file is a property to rely on.
- **Permanent removal of the panel blueprint editor for every install:** rejected —
  self-hosted users keep it; the mode is the switch.
- **Settings moved to the CLI:** rejected — 0059's E3 keeps extension settings in the
  panel (configuration, not code).
- **A revision system for structure files:** rejected — backup-before-write on the CLI
  path is the answer; `.backups/` already carries the deny story.
