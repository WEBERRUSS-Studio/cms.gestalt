# Hello World

Example extension demonstrating the gestalt extension system: lifecycle hooks and event
listeners. It observes each rendered page through the `page.html` filter at debug level
while active, and removes that listener again when the extension is deactivated.

This is the reference implementation that ships with the CMS: a new install can
activate it, watch the log, and compare its own extension against these files. The
workflow it demonstrates is documented in
`.agents/skills/cms-gestalt-extension/SKILL.md`.

## What it does

- `hello_world_activate()` logs `Extension activated` and registers a filter on
  the `page.html` hook (`HookNames::PAGE_HTML`, priority 1) that writes
  `[Hello World] Page rendered: <bytes> bytes of HTML` at debug level and
  returns null — it observes, it never rewrites.
- `hello_world_deactivate()` removes exactly the listeners activation
  registered. That is the half demos usually forget, and the reason it exists
  here: in a long-lived process a deactivated extension must stop firing.
- `hello_world_uninstall()` logs the removal.

The listener handles live in `hello_world_listeners()` (static, returned by
reference), so deactivation removes precisely what was added and nothing another
extension registered.

## Installation

Shipped in `extensions/hello-world/`. Panel → Extensions → **Activate**. Nothing to
configure, nothing to install, no files to edit. To see it work, activate it and
read `content/.logs/` after a page render.

## Configuration

None. `extension.json` declares the three lifecycle hooks
(`activation_hook`, `deactivation_hook`, `uninstall_hook`) and the canonical
compatibility field `gestalt_min_version`. There is no `config.json` and no
panel settings page — that is deliberate: the demo shows the lifecycle, not the
settings surface (the `password` extension is the reference for settings).

## Hooks and events

| Kind | Name | What the demo does |
| --- | --- | --- |
| Lifecycle (declared in `extension.json`) | `activate` / `deactivate` / `uninstall` | log, register, unregister |
| Event | `page.html` (`HookNames::PAGE_HTML`), priority 1 | one debug line per rendered page |

Hook functions are named `{slug}_{hook}` — `hello_world_activate`, never
`activate`. That is the collision rule for every extension.

## Endpoints

None. There is no `api.php`, `settings.php` or `panel.php`, so the Password Gate
covers nothing here and the Apache/nginx extension-entry refusals have nothing to
refuse.

## The log helper

The demo calls `logger('debug', …)`, **not** `log(…)`. PHP already defines
`log(float)`, so `function_exists('log')` is always true and a extension declaring
its own `log()` hits a `TypeError` the first time it is called. Every extension
copying this demo must use `logger()`.

## Known limits

- One debug line per page render — deactivate it before enabling debug logging
  on a production install.
- It only demonstrates the frontend lifecycle. The API/panel surfaces (CSRF,
  rate limiting, settings writes) are not part of this demo.

## Tests

`tests/core/extensions/HelloWorldLifecycleTest.php` pins the lifecycle: activating
registers, deactivating unregisters, and a deactivated extension produces no
`page.html` output. `tests/core/extensions/ExtensionManifestVersionTest.php` pins
the canonical `gestalt_min_version` field in this manifest.
`tests/core/extensions/BundledExtensionManifestTest.php` pins the documentation and
version discipline of every extension this repository ships.
`tests/core/CoreBoundaryTest.php` (PILLAR-05) pins the hook discipline: this
extension's hook strings must be `HookNames` constants or manifest-registered.
