# Changelog — password

## 0.3.0 — 2026-12-12

- **Internal split of the gate engine (GODFILE-20, no behaviour change).**
  `lib/gate.php` (948 lines) moved its methods verbatim into three domain
  classes — `GateState` (boot wiring + config + persisted state), `GateGuard` (the
  decision, the exemption list, `enforce()`) and `GateView` (URLs + the
  challenge page) — and `Gate` stays as the public facade: every method
  delegates, every constant stays, so every call site and the whole mirrored
  test suite are unchanged. The house rule for `lib/` is one class per file.
- The challenge page's docblock named `panel/css/admin.css` as the type-ladder
  source; admin.css is gone (the panel stylesheet was split into thematic
  files) — the comment now names the panel stylesheet set.

## 0.2.1 — 2026-12-04

- Docblock only: the "slug must stay a single word" note is obsolete — the
  core now normalizes dashes in lifecycle hook names, so kebab-case slugs fire
  their hooks like any other. The gate itself is unchanged.

## 0.2.0 — 2026-12-04

- **Renamed to the extension layer (decision 0031).** The manifest is now
  `extension.json`, the install directory is `extensions/` (the gate credential
  moves to `extensions/password/runtime/config.json`), and the lifecycle hooks
  fire as `extension.activated` / `extension.deactivated` /
  `extension.uninstalled`. The gate itself is unchanged: same 401 behaviour,
  same public-paths list, same session handling.

## 0.1.6 — 2026-10-31

- **One config list decides which endpoints stand outside the gate**
  (`lib/gate.php` `PUBLIC_PATHS_KEY` + `entryPath()` +
  `publicPaths()`/`refusedPaths()` + the early return in `enforce()`,
  `settings.php` `password_gate_apply_form()`, `panel.php` status rows,
  `README.md`; `weberruss.studio` board row **C33**). Measured in the consuming
  snapshot (B16 finding F2, `docs/audits/2026-10-25-extensions.md`; re-measured by
  T11 and by B18's `ops/gate-coverage-check.mjs --live` on production
  2026-10-30): whether an endpoint was gated **fell out of that file's code** —
  `rss/feed.php:33` and `tts/stream.php:41` call `loadActivated()`, so the gate
  answers there (**401, 7 889 B**), while `server-stats/api.php` and
  `live-stream/api.php` never boot the lifecycle, so they answer **200** and
  **503** to anyone. Nothing in the product stated the rule, and the consuming
  project had already written the list into its `extensions/password/config.json`
  — but as **`public_endpoints`** (B18), while its own plan, this extension's rule
  family (core decision 0019 rule 2, `.agents/rules/extensions.md`, the
  `gestalt-extension` skill) and this board row name it **`public_paths`**: two
  names for one rule, and **neither read by any code** (measured: only the
  site's offline CI gate read the key). The mechanism ships under
  `public_paths` and the snapshot renames its key. Now the gate reads it: a named endpoint answers without a session, an unnamed one and every page
  still answer the challenge. Matching is on `SCRIPT_FILENAME` resolved
  relative to `extensions/`, so no URL shape can name its way in and **a page can
  never be exempted**; a malformed entry is refused and named in the panel
  instead of opening anything. Second half, measured in the same run:
  `password_gate_apply_form()` starts from the merged config, so a settings save
  wrote the list into machine-local `runtime/config.json` — which
  merges *after* `config.json`, so that first save would have frozen the list
  and silenced every later change to it. The save no longer carries the key and
  there is no panel field for it: the list stays deploy-time config, because an
  exemption is a content-exposure decision the review path has to see
  (weberruss.studio decision 0038 point 3). The settings page shows the
  validated list and the refused entries. Verification: **57 tests / 164
  assertions** in `tests/extensions/password` (was 47/128) — 5 new end-to-end cases
  in the new `PasswordGatePublicPathsTest.php` (subprocess, because
  `enforce()` ends the request) and 4 unit cases; mutation check — the
  `enforce()` early return removed → **1 failure**, the named endpoint answering
  with the 7 889 B challenge page instead of its own body; core suite
  **1 459 tests / 3 643 assertions / 1 pre-existing skip**, unchanged green.

## 0.1.5 — 2026-10-31

- **The settings door could write once per page render** (`panel.php`, with core
  `Csrf::require()` / `panel/js/csrf.js`; `weberruss.studio` board row **C40**). Its
  settings page held the rendered token in a `const`, posted it on every write, and
  `api.php` gated with the bare `Csrf::require()` - which answers 419 but carries no
  token. Since `Csrf::validate()` deletes the token that validated, the **second**
  save from one render answered `CSRF token validation failed.` The consuming snapshot
  measured this per door on nine extension settings pages (rows T24 + B27,
  `docs/audits/2026-10-30-b27-extension-settings-token-lifecycle.md`) and fixed each one
  by re-implementing the lifecycle; this extension is core-owned, so it is fixed by the
  core contract instead of by a copy of it. Now: `api.php` is unchanged (the gate
  itself answers with the next token in `X-CSRF-Token`), and `panel.php` posts through
  `window.panelCsrf.post()` - the token lives in the page's `meta[name="csrf-token"]`
  tag, every answer's token is taken, and one 419 is replayed once. Two saves from one
  render: **200, 200** (was 200, 419).

## 0.1.4 — 2026-10-26

- **The gate rate-limited the proxy, not the visitor** (`login.php`, core
  `357f2fc` / C37). `RateLimiter::clientIp()` ignored `X-Forwarded-For` unless a
  `TRUSTED_PROXY` flag was set, and with the flag it took the **leftmost** hop —
  the one entry the client itself controls. Shipped state behind one proxy:
  `REMOTE_ADDR` is the proxy, so the 10 attempts per 60 s of
  `password:login:<ip>` were **one shared bucket for every visitor**, and the
  `[Password]` failed-attempt log line named the proxy instead of whoever
  knocked. The gate now reads the address through the single door
  `RateLimiter::clientIp()`: `REMOTE_ADDR`, unless that peer is declared in the
  core config key **`security.trusted_proxies`** — then the chain is walked
  right to left and the first undeclared hop is the client. Behavior of the gate
  itself is unchanged; declaring the proxies in front of a site is what makes
  "per IP" mean per visitor (README, Security notes).
- The version/changelog half of that change is this entry, one release late:
  `357f2fc` landed on 2026-10-26 without moving `version`, which is exactly what
  `.agents/rules/extensions.md` has required since `301f64b` (2026-10-25) and what
  `tests/core/extensions/BundledExtensionManifestTest.php` now refuses.

## 0.1.3 — 2026-10-03

- **The gate could not be switched on a second time.** `ExtensionManager::activate()`
  requires the extension bootstrap so `password_activate()` exists. This bootstrap
  calls `Gate::enforce()` at top level — with a password already stored the gate
  answered 401 and **exited inside the activation request**, so `saveSettings()`
  never ran and the extension stayed inactive. Arming worked exactly once: on the day
  the password did not exist yet. `Gate::enforce()` now returns immediately when the
  core reports a lifecycle load (`ExtensionManager::inLifecycleBootstrap()`).
- **Same mechanism, second defect:** `deactivate()` and `uninstall()` called their
  hook only `if (function_exists(...))` and never loaded the bootstrap. API endpoints
  never run `loadActivated()`, so in a panel request the hook function did not exist
  and the hook was silently skipped — switching the gate off left no log entry at all.
  Both paths now load the bootstrap under the same lifecycle guard (core change).

## 0.1.2 — 2026-10-01

- Persisted state moved out of the committed `config.json` into
  `runtime/config.json` (gitignored via `extensions/*/runtime/`). Saving a
  password no longer dirties the repository: the tracked file keeps the
  defaults (`password_hash: ""`), the machine-local hash lives beside the
  extension and never travels between installs. Merge order is extension defaults
  < `config.json` < `runtime/config.json` < site config `extensions.password`;
  a legacy state still sitting in `config.json` keeps working until the next
  save moves it into the runtime file.
- Tests: `testRuntimeConfigPersistsAndReadsBack` and
  `testRuntimeStateWinsOverTheCommittedFile` cover the new seam; the update
  tests now assert that a save never rewrites the committed file and that a
  rejected input writes nothing at all.

## 0.1.1 — 2026-09-29

- Challenge page: the visible "Password" label above the input is gone
  (design feedback) — the form is tighter, and the input keeps its
  accessible name via `aria-label="Password"`. The now-unused
  `.form-group label` CSS rule was removed with it.

## 0.1.0 — 2026-09-29

- The challenge page now speaks the panel's design language —
  `panel/css/admin.css` is its source of truth: E1 type ladder (13 px base,
  11 px floor, 22 px / Geist Medium 500 headings, weight 300, −0.02 em
  tracking), the strict black/white light palette and the panel's dark
  grays, 1 px borders, 8 px radius, the login-box recipe (400 px box, 40 px
  padding), `.form-group`, `.btn.btn-primary.btn-block` (hover = lift +
  offset shadow), `.alert-error`, the panel's ≤768 px iOS touch block
  (16 px / 44 px) and its `prefers-reduced-motion` guard.
- The typefaces are the panel's own self-hosted webfonts
  (`panel/fonts/…`, static scope — kept reachable for this page by design),
  referenced client-relative exactly like the form action (proxy-proof at
  every deployment depth), with a system monospace fallback. The page stays
  standalone: no external requests.
- The form gains a visible label (before: placeholder only) and the button
  a visible keyboard focus outline (a11y). No admin branding on the public
  gate — it is the visitor's context, not the studio's.
- Version bump 0.0.3 → 0.1.0: the public page's visual language changed;
  behavior is unchanged (gate decision, CSRF, session mechanics as before).
- Tests: `testChallengePageUsesPanelDesignLanguage` pins the panel tokens
  (E1 ladder, B&W + dark palette, login-box recipe, same-origin fonts, the
  old 2px/uppercase style asserted gone).

## 0.0.3 — 2026-09-29

- The challenge page's login form now posts to a **client-relative action**
  (`Gate::loginAction()`, e.g. `extensions/password/login.php`), computed from
  `PHP_SELF` + `REQUEST_URI`. 0.0.2's absolute server-derived action
  double-prefixes under the production proxy
  (`https://weberruss.studio/` → backend `…/weberruss.studio/www/`) and the
  login POST 404'd — the gate looked armed but never opened (live finding,
  2026-09-29). Relative URLs are proxy-proof at every deployment depth and
  document depth, same principle as the relative redirects introduced in
  0.0.2.
- Tests: 11 `loginAction()` cases (subpath/root × document depth ×
  query/fragment) + challenge-form assertion.

## 0.0.2 — 2026-09-29

- Gate redirects (unlock, failed attempt, logout) are now relative
  (`../../` → site root) and work at any deployment depth. The previous
  absolute base came from the API bootstrap, which only defines `BASE_URL`
  for `/api/` and frontend paths — on the extension's own entry points it was
  empty, so unlocked visitors were sent to the server root instead of the
  site (live finding, 2026-09-29).
- The `next` target (return to the originally requested page) is removed:
  visitors always land on the site root. No open-redirect surface.
- `Gate::basePath()` (display-only, `loginUrl` in the panel status) is now
  derived from the extension's own script path, with the `BASE_URL` constant
  as fallback.

## 0.0.1 — 2026-09-29

- Initial release.
- Whole-site password gate running from the extension bootstrap (before
  routing), 401 challenge page, session unlock with expiry.
- Panel settings (arm/disarm, password, unlock time) with status view;
  `login.php` / `logout.php` endpoints with CSRF + per-IP rate limit.
- Panel and API deliberately not gated (lockout safety net).
