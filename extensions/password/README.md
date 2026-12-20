# Password Gate

One shared password in front of **every public page**. Until a visitor
unlocks the site, all frontend pages answer `401` with a standalone
challenge form — no content, no previews, no collection entries.

The extension runs on a property the CMS already has: the extension loader
(`ExtensionManager::loadActivated`, called from `index.php`) requires each
activated extension's `index.php` **before the router dispatches**. This
extension's bootstrap uses exactly that moment: if the gate is armed and the
visitor has not passed it, `Gate::enforce()` sends the 401 challenge and
stops the request. No core change, no hook needed — and when the gate is
off, the bootstrap is a cheap no-op.

## Privileged — and what that costs

This package is **privileged in effect**: it answers before routing for
every frontend request, so its failure modes are "the site is open" or "the
owner is locked out" — more asymmetric than any other extension. Four
properties are its contract and each is pinned by a test that fails loudly
(`tests/extensions/password/PasswordGatePrivilegeContractTest`): armed means
401 on every page until passed; deactivated means fully inert (no
half-armed state); `/panel` and `/api` **never load the gate at all** —
that is the lockout recovery path: if the password is ever lost, open
`/panel/`, deactivate the extension (or clear `extensions/password/runtime/`
on the machine), and the site is public again; and during an
activate/deactivate request the gate stays inert, so the very request that
arms it can never be challenged by it. Treat any change to this package as
privileged: review it against those four properties, not just its own unit
tests.

## Scope — what is and is not gated

| Surface | Gated? | Why |
| --- | --- | --- |
| Public pages (pages + collections, previews) | **yes** | that is the point |
| `/panel/*` (admin panel) | no | own login; **lockout safety net** — the gate can always be switched off again |
| `/api/*` (REST) | no | own login (session or API token); no public endpoints exist |
| Static files (`/site/css/*`, `/uploads/*`, …) | no | served by the web server itself, not by PHP — kept reachable so the challenge page and the unlocked pages can render |
| Extension endpoints (`extensions/<extension>/*.php` that boot the lifecycle) | **yes**, unless named in `public_paths` | coverage is one config list, not a property of the endpoint file — see below |

The password is **one shared secret for all visitors** (a site key, not a
per-user login). Session-based: a correct password stamps the session with
the hash + expiry; changing the password in the panel invalidates every
visitor immediately (hash mismatch), expiry works per visitor.

## Endpoints outside the gate — `public_paths`

A standalone PHP endpoint under `extensions/` is gated **when it boots the
activated-extension lifecycle** (`ExtensionManager::loadActivated()`, the same call a
page request makes). Which of them may stand **outside** the gate is one list in
the committed `config.json`:

```json
{
    "enabled": true,
    "session_minutes": 720,
    "public_paths": ["server-stats/api.php", "live-stream/api.php"]
}
```

- **Vocabulary:** paths relative to the `extensions/` directory, one extension
  directory plus at least one segment, ending in `.php`
  (`"rss/feed.php"`, `"stats/lib/x.php"`).
- **Matching** runs on the file the server actually executed
  (`SCRIPT_FILENAME`, resolved), not on the URL: a `../` cannot name its way in,
  and a **page** (`index.php`, a page entry point) never produces an endpoint —
  this list can never open a page, only a extension endpoint.
- **A malformed entry is refused, never repaired.** It exempts nothing and the
  panel names it ("Refused list entries"), so a broken exemption is visible
  instead of silently wide open.
- **Default `[]`:** with no list, every endpoint that boots the lifecycle
  follows the gate. Standing outside it is opt-in, per path.
- **It is deploy-time config, not a panel field.** Adding an endpoint is a
  content-exposure decision, so the change lives in a tracked file the review
  path sees (weberruss.studio decision 0038 point 3). The settings form does not
  write it, and a save deliberately does not copy it into
  `runtime/config.json` — that file merges *after* `config.json`, so a copy
  would freeze the list and silence every later change to it.

## Activation and arming

Three independent switches, all honest:

1. **Extension activated?** (panel → Extensions → toggle). Deactivated ⇒ the
   bootstrap is never loaded ⇒ the site is open.
2. **`enabled` setting.** Off ⇒ `enforce()` is a no-op.
3. **A password is set.** Without a hash the gate **stays off** — a fresh
   install (and a broken uninstall) can never lock anyone out.

The gate is armed only when all three agree. `GET api.php?action=status`
reports the honest state (`enabled`, `passwordSet`, `armed`) to the panel.

**A lifecycle load is not a page request.** The manager also loads `index.php`
when the panel activates or deactivates the extension — the lifecycle hooks live
there. Enforcing in that moment answers 401 and exits *inside the request that
arms the gate*: the new activation state is never written, and once a password
exists the gate can never be switched on again. `Gate::enforce()` returns
immediately while `ExtensionManager::inLifecycleBootstrap()` is true (0.1.3,
2026-10-03; `tests/extensions/password/PasswordGateActivationTest.php`).

## Files

```
extensions/password/
├── extension.json          manifest + lifecycle hooks
├── index.php            bootstrap: the gate (runs before routing)
├── lib/
│   ├── bootstrap.php    engine wiring (idempotent, like the other extensions)
│   └── gate.php         PasswordGate\Gate — config, decision, rendering
├── settings.php         defaults / schema / form values / sanitizer
├── api.php              GET status|settings, POST save (file.edit + CSRF + rate limit)
├── panel.php            settings page (standalone + ?fragment=1)
├── login.php            gate login endpoint (POST, CSRF, per-IP rate limit)
├── logout.php           gate logout endpoint (POST, CSRF)
├── config.json          committed defaults only (password_hash "")
└── runtime/
    └── config.json      machine-local persisted state (gitignored)
```

## Security notes

- **Hashing:** `gestalt\Auth::hash()` — the core Argon2id settings, the same
  as panel users. The plaintext password only ever exists inside the
  settings form POST; the hash is what gets stored and compared.
- **Persisted state:** the hash lives in `runtime/config.json` — a gitignored,
  machine-local file. The committed `config.json` keeps the defaults, so saving
  a password never becomes a repository change and a hash never travels between
  installs. Merge order: extension defaults < `config.json` < `runtime/config.json`
  < site config `extensions.password`.
- **Login endpoint:** POST only (GET ⇒ 404, the endpoint stays
  unremarkable), CSRF token from the session pool, `RateLimiter` 10
  attempts per minute **per client address** (`password:login:<ip>`), uniform
  failure response (303 back to the challenge with an error flag) so "wrong
  password" is indistinct from "gate off". HTTP 404/429 refusals use the house
  `{success, message, errors}` envelope; the control `api.php` keeps its own
  `{ok, error}` family.
- **Behind a proxy, declare the proxy.** The bucket key comes from
  `RateLimiter::clientIp()` (core): `REMOTE_ADDR` unless that peer is listed in
  the core config key **`security.trusted_proxies`**, in which case
  `X-Forwarded-For` is walked right to left and the first undeclared hop is the
  client. With nothing declared — the shipped default — every visitor behind one
  proxy shares the 10 attempts per minute, and the `failed attempt` log line
  names the proxy. `trusted_proxies` is a core site-config key
  (`site/config.php`), not a extension setting: this extension only consumes the
  address it is given.
- **Redirects and form action:** every gate redirect (unlock, failed
  attempt, logout) is a relative `Location` — `../../` from the endpoint,
  i.e. the site root, at any deployment depth (domain root, subpath, behind
  a proxy). The challenge page's login form uses the same principle:
  `Gate::loginAction()` emits a client-relative action (e.g.
  `extensions/password/login.php`) computed from `PHP_SELF` + `REQUEST_URI`
  — both backend-view paths share the subpath prefix, and a common prefix
  never changes the relative result, so it is correct for the client.
  There is no `next` target: visitors always land on the site root, so
  there is no open-redirect surface at all. The relative form is also
  proxy-proof: the browser resolves it against the document URL it already
  knows, and no server-derived base path can point at the wrong root.
  (An absolute server-derived action double-prefixes under the production
  proxy `https://weberruss.studio/ → http://host:8080/weberruss.studio/www/`
  and 404s — that exact failure shipped as 0.0.2 and is fixed in 0.0.3.)
- **Session:** `session_regenerate_id()` on unlock (anti-fixation); the
  stored bag is `{hash, exp}` — both must match.
- **Challenge page:** standalone — no external requests; the typefaces are
  the panel's own same-origin webfonts (static scope), referenced
  client-relative like the form action, system monospace fallback. Design
  language = the panel: `panel/css/admin.css` is the source of truth for
  this page (pinned by `testChallengePageUsesPanelDesignLanguage`).
  `Cache-Control: no-store`, `X-Frame-Options: DENY`, `noindex`, theme
  follows the visitor's system preference.

## Operations

- **Unlock time:** `session_minutes`, 15…43200 (default 720 = 12 h).
- **Which endpoints answer outside the gate:** the settings page names the
  validated list and the entries it refused. To change it, edit
  `extensions/password/config.json` — there is no field for it, on purpose.
- **Change the password:** panel → Password Gate → new password → save.
  Every visitor is logged out immediately.
- **Unlock a visitor remotely:** there is deliberately no per-visitor
  session management — visitors unlock with the password, they can close
  the browser (session cookie) or wait for expiry.
- **Debug:** `Log` lines are prefixed `[Password]` (unlock, failed
  attempts with IP, activate/deactivate/uninstall).

## Tests

`tests/extensions/password/PasswordGateTest.php` covers the pure engine
surface: config merge, arming matrix, the `open|authed|challenge`
decision, expiry, `basePath()` derivation, the form sanitizer (hash
round-trip, boundaries) and the challenge page rendering, plus the
`public_paths` list (its vocabulary, the refused shapes, and
`entryPath()` — the executed file relative to `extensions/`, including the
`../` escape attempts).
`tests/extensions/password/PasswordGatePublicPathsTest.php` runs it end-to-end
in a subprocess: an armed gate, a copy of the extension, two probe endpoints and one
page — the named endpoint answers without a session, the unnamed one and every
page answer the challenge, and a malformed list exempts nothing.

## Known limits

- One shared password — no roles, no per-user sessions on the public side.
- Static files are ungated (web server scope). A fully static page that is
  nothing but images/CSS stays reachable; any page with dynamic content
  (the CMS front page, collections, previews) is a PHP document and gated.
- The gate is a shared-secret gate, not authentication: do not treat the
  session as "the user is Daniel".
