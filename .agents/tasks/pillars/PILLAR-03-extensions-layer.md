# PILLAR-03: Extensions layer and the `plugins/` reconciliation

> **Priority:** 🔴 P0 (blocks PILLAR-06) | **Status:** ✅ Done — layer renamed, boundary tested in both directions, reference extension `img-alt`; lands with this PR
> **Created:** 2026-12-03 | **Evidence base:** `2e77516` | **Depends on:** PILLAR-01 | **Branch:** `pillars/PILLAR-03`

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

- [x] 1. **Write the layer contract down where an agent reads it.** A section stating the
      two directions explicitly — Core may reference *no* specific extension; an extension
      may *not* add a domain, a data model, or a route (that is a Module). Today this
      distinction exists only in prose, and the first direction has exactly one measured
      exception: `core/plugins/plugin-manager.php:21`
      `private const BUNDLED_VERIFIED = ['hello-world'];` — a shipped plugin slug named in
      the Core, used as the default of `config('plugins.verified')` at line 179. The task is
      to decide whether that stays (a bundled default is defensible) or moves to
      `site/config.php`; either way it must be named, not inherited silently.
      → **Done:** the exception moved to config — `extensions.verified` is the one tracked
      list (`site/config.example.php`, commit `6d876ec`, `ExtensionTrustTest` green);
      the contract is the section „Die zwei Richtungen der Grenze" in
      `.agents/rules/extensions.md`, each direction with its test door
      (`ExtensionBoundaryTest`).
- [x] 2. **Manifest gains the kind.** One field, decided in PILLAR-01 (`kind`, or two
      manifests), so the runtime can refuse a module where an extension is expected and the
      reverse. Extend the existing validator, do not add a second one.
      → **Done (decision 0031 §4): two manifests, the filename is the kind.**
      `ManifestValidator` gained `kindFromManifestFilename()`, the `validateManifest()`
      dispatcher and `validateModuleManifest()` (base fields shared; the IoC surface
      refused); `ExtensionInstaller` refuses a `module.json` package with a kind-specific
      error and validates through the dispatcher. Mirrors: `ManifestValidatorKindTest`,
      `ExtensionInstallerKindTest`; the real-ZIP refusal and install run on CI
      (`ExtensionInstallerZipTest` — the CI image carries php-zip, the local CLI does
      not). The reverse direction (an extension package where a module is expected) lands
      with PILLAR-02's module pipeline.
- [x] 3. **Prove the boundary on the shipped `password` gate.** It is the only extension
      with real reach (it answers `401` at `index.php`, see `AGENTS.md` § Task worktrees) and
      the Core does **not** name it — `git grep -n "'gate'" core` finds nothing. Enumerate
      every hook it subscribes to and confirm no core path special-cases it.
      → **Done:** enumeration — `password` declares **zero manifest hooks** (its
      `extension.json` carries only the three lifecycle hooks); the gate is no event
      subscriber at all, it acts at bootstrap. `ExtensionBoundaryTest` proves the other
      half: no core file names the slug or any of its functions (`password_verify()` and
      `$user['password']` are array keys, shape-asserted in the test).
- [x] 4. **One new extension written the clean way**, as the reference implementation, using
      only the documented hooks and the plugin config list (Decision
      [0021](../../decisions/0021-gate-coverage-is-one-tracked-config-list.md)). Hook
      functions follow the existing convention `{slug}_{hook}` (stated in
      `plugins/hello-world/index.php:11-12` — it is what prevents collisions between
      extensions). A concrete candidate from the concept's own examples: automatic
      alt-tagging on image upload, or an SEO check on save — both are `entry.*`/`file.*`
      hooks with no new domain. Note the shipped extensions are procedural files, not classes
      (`grep -n 'class ' plugins/password/*.php` finds none) — follow the shipped shape
      unless PILLAR-01 decides otherwise.
      → **Done: `extensions/img-alt`.** The task's candidates were measured first and two
      dispatch gaps found — `file.beforeUpload`/`entry.beforeSave` are never dispatched and
      `entry.*` events bypass manifest-hook loading (`.agents/notes/hook-dispatch-gaps.md`,
      a PILLAR-05/07 candidate). The reference therefore builds on `content.markdown`,
      Decision 0010's flagship filter: automatic alt-tagging, adapted to where it verifiably
      works. Procedural, closure-only hook file, config-driven (`config.json` <
      `runtime/config.json`, the password shape), inert when deactivated — proven in both
      directions by `ImgAltExtensionTest`. It joins the `extensions.verified` example list
      (Decision 0021's one tracked list).
- [x] 5. **Panel naming** follows PILLAR-01's answer; the management screen already exists
      (`panel/js/components/plugins.js`) — do not build a second one.
      → **Done with the rename (`a6a18bf`):** the screen says „Extensions"
      (`panel/index.php`, route `#/extensions`); no second screen was built.

## Explicit non-goals

- **No marketplace.** Decision [0006](../../decisions/0006-no-plugin-marketplace.md)
  stands: ZIP upload only, the marketplace endpoints stay disabled. `project.md` says the
  same in its own words ("no off-the-shelf marketplace packages").
- No remote update feed, no dependency resolution between extensions (Decision
  [0025](../../decisions/0025-release-ships-what-git-tracks.md): an update never writes
  an installation's state).

## Definition of Done

- [x] The two directions are stated in a rule file and each is backed by a passing test:
      one that a shipped extension subscribes through hooks only, one that Core carries no
      extension name.
      → `.agents/rules/extensions.md` § „Die zwei Richtungen der Grenze"; doors:
      `ExtensionBoundaryTest::testCoreNamesNoExtension` +
      `ImgAltExtensionTest::testTheShippedManifestPassesTheExtensionSchema` (the reference
      extension wires exactly one manifest hook).
- [x] `password` and `hello-world` still install and run after the change; their existing
      tests green.
      → Full suite green on the branch (`php vendor/bin/phpunit`: 1640 tests at commit
      time), `HelloWorldLifecycleTest` and the `PasswordGate*` tests among them.
- [x] The reference extension exists, is installed by ZIP upload in the panel, and its
      deactivated state is inert (a deactivated extension must change nothing).
      → `extensions/img-alt` exists with README/changelog/license; inert-when-deactivated
      is proven by `ImgAltExtensionTest::testDeactivatedExtensionChangesNothing`; the ZIP
      pipeline is proven end-to-end by `ExtensionInstallerZipTest` (runs on CI, whose image
      carries php-zip; the local CLI PHP has no ZipArchive and skips). The panel browser
      upload itself is the one manual step — it needs a host with the zip extension.
- [x] `php vendor/bin/phpunit` green; the mirrored test file exists for every new class.
      → New surfaces mirrored: `ManifestValidatorKindTest` (validator kind surface),
      `ExtensionInstallerKindTest` + `ExtensionInstallerZipTest` (installer refusal and
      install), `ImgAltExtensionTest` (the reference extension).

## How to check

```bash
git grep -n "'hello-world'\|'password'\|'img-alt'" -- core/     # expect: nothing — the verified list moved to config; remaining hits are password_verify()/array keys, shape-asserted by ExtensionBoundaryTest
php vendor/bin/phpunit --filter='Extension|Manifest'
curl -s -o /dev/null -w '%{http_code}\n' "$WT_URL/panel/"
```
