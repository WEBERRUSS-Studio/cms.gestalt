# Changelog — hello-world

The entries below are reconstructed from the commits that changed this directory
(`git log -- extensions/hello-world`), not from memory. The file itself starts on
2026-10-31: the extension existed since 2026-06-02 without a changelog, and its
manifest `version` had not moved once in all that time — which is what
`tests/core/extensions/BundledExtensionManifestTest.php` now refuses.

## 1.3.0 — 2026-12-11
### Added
- `log_level` setting (select: debug / info / warning, default debug), declared
  under the new manifest `settings` key (v1.3 TASK-13). The page-observer now
  logs at the configured severity — the example uses the settings feature the
  way it uses the hooks it demonstrates, and the panel generates a settings
  form for it with no `panel.php` of its own.

## 1.2.0 — 2026-12-05

- **The demo listener now listens to a hook that exists.** It registered for
  `page.rendered` — a string no dispatch point in the CMS ever carried, so the
  “logs each rendered page” promise never fired outside the lifecycle test
  (which dispatched the string itself). The listener is now a `page.html`
  filter (`HookNames::PAGE_HTML`, applied by `Response::html()`): it observes
  the rendered HTML, logs its size at debug level, and returns null (no
  change). Found by `tests/core/CoreBoundaryTest.php` (PILLAR-05), whose hook
  discipline rule rejects hook strings that are neither a `HookNames` constant
  nor registered in the owning extension's manifest.

## 1.1.0 — 2026-12-04

- **Renamed to the extension layer (decision 0031).** The manifest is now
  `extension.json` (was `plugin.json`), the install directory is `extensions/`
  (was `plugins/`), the manager class is `ExtensionManager`, and the lifecycle
  hooks fire as `extension.activated` / `extension.deactivated` /
  `extension.uninstalled` (were `plugin.*`). The demo behaviour is unchanged:
  same listeners, same log lines.

## 1.0.2 — 2026-10-31

- **Documentation only, no behavior change.** `README.md` and `changelog.md`
  added. Measured before: `extensions/hello-world/` held `index.php` and
  `extension.json` and nothing else — in the core master **and** in the
  `weberruss.studio` snapshot — while `.agents/rules/extensions.md` requires a
  README and a changelog for every extension ("Doku ist Teil des Extensions", added in
  `301f64b`, 2026-10-25).
- Now covered by `tests/core/extensions/BundledExtensionManifestTest.php`: a bundled
  extension without README/changelog, or whose `extension.json` `version` is not its
  changelog head, fails core CI.
- Consuming side: the `weberruss.studio` gates `www/tests/extensions/ExtensionVersionTest.php`
  and `ExtensionDescriptionTest.php` stop skipping this extension (their board row
  **C38**).

## 1.0.1 — 2026-09-22

- Listeners registered at activation are unregistered at deactivation
  (`hello_world_listeners()` keeps the handles, `Events::removeListener()`
  became the public counterpart to `on()`), so a deactivated demo stopped
  firing (`0eca298`, extension audit P3).
- The log helper is `logger()`, not `log()`: PHP's builtin `log(float)` makes
  `function_exists('log')` always true, so every extension that copied the demo hit
  a `TypeError`.
- The manifest description was rewritten to say what the code does.
  `license: MIT` was declared on 2026-09-23 (`0e2e3a4`).
- Tests: `tests/core/extensions/HelloWorldLifecycleTest.php` (3 tests).

## 1.0.0 — 2026-06-02

- Initial example extension, shipped with the extension/update work (`e278919`):
  activation / deactivation / uninstall hooks plus one `page.rendered` listener
  writing a debug line. The `version` field was set here and never moved again
  until 1.0.2.
