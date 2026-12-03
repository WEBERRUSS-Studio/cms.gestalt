# PILLAR-03: Extensions layer and the `plugins/` reconciliation

> **Priority:** 🔴 P0 (blocks PILLAR-06) | **Status:** 🔵 Open — blocked by PILLAR-01
> **Created:** 2026-12-03 | **Evidence base:** `2e77516` | **Depends on:** PILLAR-01

`project.md` § 3 describes Extensions by one property: **inversion of control** — they react
to events and hooks instead of owning a flow. That mechanism already exists and works:
measured at `2e77516` the layer is `core/plugins/{plugin,plugin-manager,plugin-platform,
manifest-validator,rating}.php` plus two shipped plugins (`hello-world`, `password`), and
Decision [0010](../../decisions/0010-plugins-template-code-free.md) already enforces the
IoC rule — a plugin delivers behaviour through `page.html` / `content.markdown` hooks and
the template stays plain markup. What is missing is the *name* and the *boundary*, not the
mechanism.

So this task is mostly **not** new code. It is: settle the name (PILLAR-01), make the
existing layer enforce the boundary the concept describes, and prove it on one real case.

---

## Subtasks

- [ ] 1. **Write the layer contract down where an agent reads it.** A section stating the
      two directions explicitly — Core may reference *no* specific extension; an extension
      may *not* add a domain, a data model, or a route (that is a Module). Today this
      distinction exists only in prose, and the first direction has exactly one measured
      exception: `core/plugins/plugin-manager.php:21`
      `private const BUNDLED_VERIFIED = ['hello-world'];` — a shipped plugin slug named in
      the Core, used as the default of `config('plugins.verified')` at line 179. The task is
      to decide whether that stays (a bundled default is defensible) or moves to
      `site/config.php`; either way it must be named, not inherited silently.
- [ ] 2. **Manifest gains the kind.** One field, decided in PILLAR-01 (`kind`, or two
      manifests), so the runtime can refuse a module where an extension is expected and the
      reverse. Extend the existing validator, do not add a second one.
- [ ] 3. **Prove the boundary on the shipped `password` gate.** It is the only extension
      with real reach (it answers `401` at `index.php`, see `AGENTS.md` § Task worktrees) and
      the Core does **not** name it — `git grep -n "'gate'" core` finds nothing. Enumerate
      every hook it subscribes to and confirm no core path special-cases it.
- [ ] 4. **One new extension written the clean way**, as the reference implementation, using
      only the documented hooks and the plugin config list (Decision
      [0021](../../decisions/0021-gate-coverage-is-one-tracked-config-list.md)). Hook
      functions follow the existing convention `{slug}_{hook}` (stated in
      `plugins/hello-world/index.php:11-12` — it is what prevents collisions between
      extensions). A concrete candidate from the concept's own examples: automatic
      alt-tagging on image upload, or an SEO check on save — both are `entry.*`/`file.*`
      hooks with no new domain. Note the shipped extensions are procedural files, not classes
      (`grep -n 'class ' plugins/password/*.php` finds none) — follow the shipped shape
      unless PILLAR-01 decides otherwise.
- [ ] 5. **Panel naming** follows PILLAR-01's answer; the management screen already exists
      (`panel/js/components/plugins.js`) — do not build a second one.

## Explicit non-goals

- **No marketplace.** Decision [0006](../../decisions/0006-no-plugin-marketplace.md)
  stands: ZIP upload only, the marketplace endpoints stay disabled. `project.md` says the
  same in its own words ("no off-the-shelf marketplace packages").
- No remote update feed, no dependency resolution between extensions (Decision
  [0025](../../decisions/0025-release-ships-what-git-tracks.md): an update never writes
  an installation's state).

## Definition of Done

- [ ] The two directions are stated in a rule file and each is backed by a passing test:
      one that a shipped extension subscribes through hooks only, one that Core carries no
      extension name.
- [ ] `password` and `hello-world` still install and run after the change; their existing
      tests green.
- [ ] The reference extension exists, is installed by ZIP upload in the panel, and its
      deactivated state is inert (a deactivated extension must change nothing).
- [ ] `php vendor/bin/phpunit` green; the mirrored test file exists for every new class.

## How to check

```bash
git grep -n "'hello-world'\|'password'" -- core/            # expect: only plugin-manager.php:21, or nothing if it moved to config
php vendor/bin/phpunit --filter='Plugin|Manifest'
curl -s -o /dev/null -w '%{http_code}\n' "$WT_URL/panel/"
```
