# AGENTS.md — Coding Agent Instructions for cms.gestalt

## Project Overview

**cms.gestalt** is a flat-file CMS written in PHP 8.3+ with no database. All content lives as Markdown files. It has:

- **Frontend**: Pure PHP rendering (no Twig/framework) at `index.php`
- **Admin Panel**: Single-page app at `/panel/` (vanilla JS, no build step)
- **REST API**: Stateless-ish endpoints under `/api/` with session-based auth

**Stack**: PHP 8.3+ (minimum), Apache (dev host), flat-file storage (Markdown + YAML), vanilla JS frontend.

**Deployment target — two rules, and they are not the same rule.** (Split 2026-11-28; the paragraph used to say "must work with a **default nginx configuration**", which contradicted `nginx.conf`'s own header — `REQUIRED on nginx!` — and invited a deploy that serves the content directory as plain text. Security audit finding 11.)

1. **Routing needs no rewrites.** No application path may depend on a rewrite rule. Every URL must map to an actual `.php` file on disk; if a route cannot be served that way, create the direct `.php` file (`/api/search` → `/api/search.php`). The only routing directive the shipped config carries is the front-controller fallback for human-readable frontend URLs (`location / { try_files $uri $uri/ /index.php?$query_string; }`), plus the panel SPA fallback. Hard constraint for production.
2. **Confidentiality needs the shipped server rules.** A default nginx — or default Apache — install serves `content/` (every page, draft, blueprint and revision, as readable Markdown/YAML), `.env`, `.logs/`, `.backups/`, `.git/` and the dependency inventory. The deny sets live in `nginx.conf` and `.htaccess` and belong to the **product**, not the host: this directory carries its own `.htaccess` because a parent guard is not final (finding C23, closed 2026-10-16 — measured there: `GET /.git/objects/pack/pack-….pack` answered 200 with 75 719 101 B, the project's whole history).

   Verify against the running server instead of trusting the file:

   ```bash
   bin/check-public-paths.sh "$DEV_URL"   # exit 1 if any protected path answers,
                                          # or if the site does not serve at all
                                          # (a refusal result on a dead host is vacuous)
   bin/check-worktree-routes.sh           # every worktree route answers, none leaks its .git
   ```

   The second one exists because a single-url probe cannot see the worktree shape: each
   task worktree is a full checkout with its **own** tracked `.htaccess`, and its `.git`
   is a pointer **file** — a rule written `^\.git/` never fires on it, so a route answers
   **200 with an absolute installation path** while `/.git/HEAD` answers 403. Measured
   2026-12-07: 21 of 22 worktree routes leaked the pointer; only the branch carrying the
   widened rule `(^|/)\.git(/|$)` was clean. A docroot-level guard cannot fix that — see
   finding C23 above.

   The probed set is pinned by `tests/core/HtaccessSyntaxTest.php` against both shipped configs, so the two cannot drift apart. Probing directories alone is not enough — measured 2026-11-28 on the dev stack, `/vendor/` answered 403 while `/vendor/composer/installed.json` answered **200, 69 751 B** and `/package-lock.json` **200, 193 664 B**: the whole dependency tree, on a running host, under a check that would have said "blocked".

> **Dev environment uses Apache** (running on the host outside the container). The nginx constraint applies to production only — but write code that is compatible with both.

---

## Operational Rules (`.agents/rules/`)

> **Read these at the start of every session. They override any conflicting general instructions.**

Curated rule set — one file per topic. This repository carries the rules a
contributor needs to build the product; maintenance and revision history live in
`.agents/rules/README.md`.

| Category | File | Purpose |
| ---------- | ------ | --------- |
| **Prime Directive** | `.agents/rules/00-prime-directive.md` | Vanilla-first, Zero-Debt, Iron Loop, never trust input |
| **Naming & Structure** | `.agents/rules/naming-and-structure.md` | kebab-case files, StudlyCaps classes, one class per file, test mirroring |
| **PHP Standards** | `.agents/rules/php.md` | PSR-12, strict types, max 50 lines/method, TDD/PHPUnit |
| **JavaScript** | `.agents/rules/javascript.md` | Vanilla JS, const/let, async/await, max 30 lines/function |
| **CSS & UI** | `.agents/rules/css.md` | Scoped styles, no frameworks, 4/8-px ladder |
| **Security** | `.agents/rules/security.md` | Sanitize input, output encoding, CSRF, auth, rate limiting |
| **Robustness** | `.agents/rules/robustness.md` | Iron Loop at runtime, atomic IO, error handling, caching, efficiency |
| **Changelog** | Git history (agent) & `changelog.md` (human) | Agents use git history for the technical record; humans get a summarized list in `changelog.md` |
| **Content & i18n** | `.agents/rules/content-and-i18n.md` | Markdown + YAML frontmatter, locale files, translation keys |
| **Debugging** | `.agents/rules/debugging.md` | Logs first, reproduce, root-cause, verify |
| **Core, Modules, Extensions** | `.agents/rules/core-separation.md` | The three pillars: what belongs in Core vs. a module vs. an extension (decision 0031) |
| **Extensions** | `.agents/rules/extensions.md` | Extension API, local install only (operator channel or manual copy) — no marketplace, no marketplace machinery (decisions 0006 as changed by 0031) |

Version control, the release process and agent orchestration follow the
conventions stated in this document and in `CONTRIBUTING.md`; the internal rule
files that carry them are not part of the public tree.

### Session settings (recorded — a later session reads these instead of asking again)

The operator decided these on 2026-12-06 (agent-setup onboarding pass). Each line is
standing for the repository; it widens no authorization beyond what it names, and the
gates it points at (design authority, decision 0004, the question tool for destructive
and externally consequential acts) stay in force.

```
Decision autonomy: scoped      <!-- scoped | ask-every-time | autonomous — low-risk reversible in-repo choices are made with reasons; unresolved requirements, design authority, destructive and external acts keep their gates -->
Push authority: standing       <!-- commit of this task's own named paths, task-branch push, PR open — taken without re-asking once the project's canonical check (phpunit) ran; never merge, release, tag, version, publish, force-push, or main -->
Merge authority: gated         <!-- the maintainer merges (decision 0004); recorded so no session re-derives it from the PR workflow above -->
Working language: English      <!-- the project's working language; dialogue follows the language of the user's prompt -->
Output shaping: none           <!-- no ruleset shapes replies; the switch is the host's, not a file in this repository -->
Question channel: ask tool     <!-- every question to the user goes through the host's question tool, not as the last line of a reply -->
Session heartbeat: on          <!-- idle keepalive + idle goal while an increment is unfinished; every fire is a real model turn, so clear it at the done/blocked boundary -->
```

## Workflow-Skills (`.agents/skills/`)

Recurring workflows are fixed as skills (Decision
[0011](.agents/decisions/0011-agentic-cms-learning-loop.md): skills are the
distribution unit of workflows). A skill is read **before** work and
**iterated during** work; every skill carries a line "Verified against
<sha>/date" — without that line it is considered potentially stale.

| Skill | Workflow |
| --- | --- |
| `.agents/skills/cms-gestalt-template/SKILL.md` | Template work as CMS structure: page vs. collection vs. globals, blueprint + verified field types, link fields, components, i18n, URL policy, extension branch |
| `.agents/skills/design-to-cms-gestalt/SKILL.md` | Design → cms.gestalt: any design source is the SOT (Penpot the reference path) — measured values, calibration, spacing ladder, verification (diff ≥ 97 or geometry proof) |
| `.agents/skills/cms-gestalt-extension/SKILL.md` | Extension development: zero template code (Decision 0010), hooks, config, tests, semver, packaging |


---

## Quick Reference

| Item | Detail |
| ------ | -------- |
| PHP version | 8.3+ minimum (`composer.json`: `">=8.3"`), raised from 8.2 on 2026-12-11 — the QUALITY-45 decision: 8.2's security support ends 2026-12-31, 8.3 is what the live site runs and the site-parity image is built for, and 8.3's security support runs to 2027-12-31 (php.net supported-versions, read 2026-12-11), so the same question is due again before that date. Measured 2026-12-11: the agent container runs **8.5.13** (with `mbstring`), the CI matrix executes **8.3 + 8.4** on every PR head, the site-parity image **8.3**, the live site **8.3.33** (measured 2026-12-10). `tests/core/PhpFloorTest.php` keeps the floor one number in every place that states it |
| Namespace | `gestalt\` for all core classes |
| Autoloading | `core/autoloader.php` is the real contract — namespace path + lowercase/kebab-case filenames, a load counts only if the file declares the class, duplicate module basenames refused at build. Composer's PSR-4 block is **nominal** (the tree's kebab-case filenames are not PSR-4 names); see the file header (QUALITY-42) |
| Test framework | PHPUnit `^10.5 \|\| ^11.0` (`vendor/bin/phpunit`) — CI runs 11 on PHP 8.3/8.4; 8.5 is untested, its `setAccessible()` deprecation notices in the suite are sighted and known |
| Run tests | `php vendor/bin/phpunit` (from project root) |
| PHP binary | `php` — measure it (`php -v`) before quoting a version in a record; measured 2026-12-10 it is 8.5.13 in the agent container, not 8.2 |
| Version | `0.1.0` — defined in `core/version.php`; `0.1.0` **is the first public release** and is not published yet, so `changelog.md` carries its section as `[Unreleased]` until the publish act |
| **Dev URL** | See `.env.example` → `DEV_URL` (set it for your environment; no fixed host) |
| **Chrome API** | Optional dev-machine service — set `CHROME_API_URL` in your local `.env` if you use the browser snippets below. It is not in `.env.example` |
| **Credentials** | See `.env.example` file |

### Environment variables (`.env.example`)

```
CMS_ADMIN_PASSWORD   # Panel admin password
GIT_REMOTE_TOKEN     # Token for automated git push
DEV_URL              # Where the checkout is served (machine-local, e.g. localhost)
```

No database variables — this is a flat-file CMS.

Create the machine-local file first (`cp .env.example .env`); only `.env.example` is tracked. Load it before running shell snippets: `source .env`

---

## Environment Paths

Two environments access this project — use the correct path:

| Environment | Base path |
|-------------|-----------|
| **Host** (VSCodium / KiloCode / Claude Code) | `<HOST_ROOT>` |
| **Container** (agent container) | `<CONTAINER_ROOT>` |

In this document, `<root>` refers to whichever base path applies to your environment.

---

## Directory Structure

### Root map — why the root is flat, and who is what

Two rules decide what sits at the root and what may move — neither is folder depth:

1. **URL → file** (Deployment target, rule 1): the docroot is the repo root and every URL
   maps to a real file. `index.php`, `api/`, `panel/`, `core/`, `site/`, `content/` sit
   where the server expects them; moving a path moves a URL. The runtime half is flat by
   constraint, not by drift.
2. **The release boundary** (Decision 0025): a release ships what git tracks, cut to the
   delivery areas the build names — never from a development machine's filesystem, which
   holds that machine's credentials, caches and content. This repository is the single
   public history; the install ZIP is cut from it.

The top-level entries, by group:

| Group | Entries | Why they sit here |
| --- | --- | --- |
| Runtime — the served app | `index.php`, `router.php`, `router-entry.php`, `.htaccess`, `nginx.conf`, `style.css`, `core/`, `api/`, `panel/`, `assets/`, `extensions/`, `modules/`, `content/`, `site/`, `uploads/` | URL → file mapping; the docroot is the repo root |
| Public product docs | `README.md`, `project.md`, `changelog.md`, `CONTRIBUTING.md`, `SECURITY.md`, `LICENSE`, `THIRD-PARTY-NOTICES.md`, `docs/` | the public product and contributor documentation |
| Agent + project guidance | `AGENTS.md`, `roadmap.md`, `.agents/` (rules, skills, decisions) | the agent instructions and the public knowledge foundation |
| Public check surface | `tests/`, `ci/` | the means to check the software ship with it |
| Operator tooling | `bin/` | backup, release signing, deployment checks, security audit |
| Tooling (root-pinned by convention) | `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `jest.config.js`, `phpunit.xml.dist`, `.env.example`, `.gitignore` | the tools read these exact paths from the root |
| CI | `.github/workflows/` | the CI that runs on the public remote |
| Gitignored dev state | `.cache/`, `.logs/`, `.backups/`, `.e2e/`, `dist/`, `tmp/`, `test-results/`, `node_modules/`, `vendor/`, `.env` | never public goods; nothing under them is tracked — `.backups/` is guarded by the root `.htaccess` deny, pinned by `tests/core/HtaccessSyntaxTest.php` |

The tree below maps the inside of the main directories. What an agent may change where is
the six-surface table under "The surfaces an agent works in (ARCH-06)".

```
<root>/
├── api/                    # REST API endpoints
│   ├── bootstrap.php       # Common bootstrap (session, auth, class aliases)
│   ├── login.php           # Authentication endpoint
│   ├── logout.php          # Session destroy
│   ├── cache.php           # Cache flush (POST/DELETE)
│   ├── search.php          # Global search
│   ├── site.php            # Site config read/write
│   └── <resource>/         # Resource CRUD folders
│       ├── index.php       # List (GET)
│       ├── show.php        # Single item (GET)
│       ├── create.php      # Create (POST)
│       ├── update.php      # Update (PUT/POST)
│       ├── delete.php      # Delete (DELETE/POST)
│       └── ...             # Resource-specific actions
├── core/                   # PHP source code (gestalt\ namespace)
│   ├── autoloader.php      # Custom PSR-4 with lowercase file support
│   ├── helpers.php         # Global helper functions: config(), url() etc.
│   ├── application.php     # App lifecycle
│   ├── request.php         # Request abstraction
│   ├── response.php        # Response helpers
│   ├── router.php          # Frontend routing
│   ├── version.php         # GESTALT_VERSION, GESTALT_VERSION_CODE, CMS_RELEASE_DATE
│   ├── cache/              # Caching layer
│   ├── events/             # Event system
│   ├── files/              # File management
│   ├── i18n/               # Locale & translation
│   ├── log/                # Logging
│   ├── extensions/            # Extension-layer runtime (decision 0031, PILLAR-03; local install only, no marketplace)
│   ├── modules/               # Module-layer runtime: ModuleRegistry — knows the shape, never a name (decision 0031, PILLAR-02)
│   ├── security/           # Auth, CSRF, Sanitizer, Validator, Headers, RateLimiter
│   ├── helpers/            # JSON response helper
│   ├── template/           # Template rendering
│   ├── update/             # Self-update mechanism
│   └── utils/              # Arr, Str, Html, YamlParser, PathValidator, FileUtil
├── content/                # Flat-file content (Markdown)
│   ├── <pages>/            # Page directories (01.home, 02.about, etc.)
│   ├── pages/              # Alternative flat page storage (home.md)
│   ├── collections/        # Collection entries (events/, news/, etc.)
│   │   └── <name>/         # Each collection: entries + _config.yml blueprint
│   ├── revisions/          # Entry/page revision history
│   └── media/              # Media assets (currently empty)
├── modules/                # Installed modules — one directory per slug (modules/content is the content domain — entries, pages, blueprints, revisions, search — moved there from core/ in PILLAR-04 slice 1)
├── panel/                  # Admin panel SPA
│   ├── index.php           # Panel entry point (injects auth state)
│   ├── js/
│   │   ├── app.js          # Main application logic — the panel SPA entry
│   │   ├── api.js          # API client wrapper
│   │   ├── store.js        # State management — the façade (QUALITY-43)
│   │   ├── store/          # Domain slices the façade assembles (QUALITY-43)
│   │   ├── router.js       # Hash-based router (#/route pattern)
│   │   ├── i18n.js         # Panel translations (t() function)
│   │   ├── icons.js        # Icon helper (lucide)
│   │   ├── theme.js        # Theme toggle
│   │   └── components/     # Reusable UI components
│   │       ├── entryEditor.js  # Entry editor component
│   │       ├── extensions.js      # Extension management UI
│   │       └── update_dashboard.js  # Update notifier
│   ├── css/admin.css       # Admin panel styles
│   └── assets/             # Static assets (fonts, images)
├── site/                   # Site configuration + templates
│   ├── config.php          # Site config (title, locales, users)
│   ├── templates/          # Frontend templates
│   ├── snippets/           # Reusable template snippets
│   └── translations/       # UI translation files
├── tests/                  # PHPUnit tests
│   ├── bootstrap.php       # Test bootstrap (defines constants)
│   └── core/               # Tests mirror core/ structure
├── uploads/                # User-uploaded files
├── .cache/                 # Runtime cache (invalidate via POST /api/cache.php)
├── .logs/                  # Log files
├── .agents/                   # Public knowledge foundation: decisions, rules, skills (committed to git)
├── changelog.md            # Project changelog (project root)
├── composer.json           # Dependencies + autoload config
└── phpunit.xml.dist        # PHPUnit configuration
```

---

## How to Run Tests

```bash
# From project root
php vendor/bin/phpunit                                    # All tests
php vendor/bin/phpunit --filter=testGetSimple             # Specific test
php vendor/bin/phpunit tests/core/utils/ArrTest.php       # Single file
php vendor/bin/phpunit -v                                 # Verbose output
```

**Test conventions**:

- File naming: `<ClassName>Test.php` (StudlyCaps, PHPUnit 10 compatible)
- Namespace: `gestalt\tests\core\<subdir>\<name>`
- Methods: `testMethodNameDescribesScenario()`
- Prefer `assertSame`, `assertTrue`, `assertFalse`

> **Container note**: The `mbstring` PHP extension may be missing in some container images. If so, add polyfills before testing:
>
> ```php
> if (!function_exists('mb_strlen')) { function mb_strlen($s, $e='UTF-8') { return strlen($s); } }
> if (!function_exists('mb_substr')) { function mb_substr($s, $st, $l=null, $e='UTF-8') { return substr($s, $st, $l); } }
> ```
>
> On the agent container (PHP 8.5.13, measured 2026-12-11), `mbstring` is available — no polyfills needed.

---

## Development Environment

Apache runs on the **host machine** (outside any container). All frontend, panel, and API testing happens against the live Apache-served URL defined in `.env` as `DEV_URL`.

| Item | URL |
| ------ | ----- |
| Frontend | `$DEV_URL` |
| Admin Panel | `$DEV_URL/panel/` |
| API | `$DEV_URL/api/` |

**Credentials**: See `.env` → `CMS_ADMIN_PASSWORD`

---

## Browser / Chrome Automation

A headless Chrome (Puppeteer 21.9, HeadlessChrome 121) is available at `$CHROME_API_URL` when your host runs one; set that variable in your local `.env` (it is a dev-machine service, not a project setting, so `.env.example` does not carry it). Load env vars first: `source .env`

### Screenshot

```bash
source .env
curl -s -X POST $CHROME_API_URL/screenshot \
  -H 'Content-Type: application/json' \
  -d "{\"url\":\"$DEV_URL\"}" -o <TEMP_DIR>/shot.png
```

### Rendered HTML (after JS execution)

```bash
source .env
curl -s -X POST $CHROME_API_URL/content \
  -H 'Content-Type: application/json' \
  -d "{\"url\":\"$DEV_URL\"}"
```

### Execute NodeJS code (Puppeteer)

Code must be exported as CommonJS `module.exports` — not as a raw async function.

```bash
# ✅ CORRECT — module.exports with ({ page }) destructuring
source .env
curl -s -X POST $CHROME_API_URL/function \
  -H 'Content-Type: application/json' \
  -d "{\"code\":\"module.exports = async ({ page }) => { await page.goto('$DEV_URL/panel/'); return { type: 'json', data: await page.title() }; };\"}"

# ❌ WRONG — raw async / await (executed in non-async context)
curl -d '{"script":"const page = await browser.newPage(); ..."}'
```

**Return formats**:

- `{ type: "json", data: "..." }` → JSON response
- `{ type: "png", data: <buffer> }` → PNG image
- `{ type: "jpeg", data: <buffer>, options: { quality: 80 } }` → JPEG image
- `{ type: "pdf" }` → PDF document

---

## Verification Workflow

Always verify after changes. A page returning 500 or JS console errors means the task is **not done**.

> **Human-viewable stack:** A stack a human should review must be reachable on the machine's LAN address, not loopback only — the person is on the network, not at the agent's keyboard. In the E2E harness this is a variable: `E2E_HOST=<LAN_ADDRESS>` (the default stays `127.0.0.1`; CI and plain `npx playwright test` keep the loopback listener). **The Playwright suite still runs on loopback** — on a non-localhost HTTP origin the panel specs fail on Chrome's COOP console error (`http` + non-localhost origin), not on the app; do not weaken the console-error assertion.

### HTTP smoke test

```bash
source .env
curl -sf $DEV_URL/index.php && echo "OK"
curl -sf $DEV_URL/panel/ && echo "OK"
```

### JS console errors

```bash
source .env
curl -s -X POST $CHROME_API_URL/function \
  -H 'Content-Type: application/json' \
  -d "{\"code\":\"module.exports = async ({ page }) => { const errors = []; page.on('console', msg => { if (msg.type() === 'error') errors.push(msg.text()); }); await page.goto('$DEV_URL/panel/'); return { type: 'json', data: JSON.stringify(errors) }; };\"}"
```

### Visual check

```bash
source .env
curl -s -X POST $CHROME_API_URL/screenshot \
  -H 'Content-Type: application/json' \
  -d "{\"url\":\"$DEV_URL/panel/\"}" -o <TEMP_DIR>/panel.png
```

---

## Testing via CLI (Inside Container)

For PHP unit tests and class-level logic inside the container:

```bash
cd <ROOT_PATH> && php -r '
define("BASE_PATH", "<ROOT_PATH>");
require_once "tests/bootstrap.php";
// All gestalt\ classes available, constants defined
echo json_encode(Collection::all(), JSON_PRETTY_PRINT);
'
```

For auth-dependent tests, simulate the session:

```bash
cd <ROOT_PATH> && php -r '
define("BASE_PATH", "<ROOT_PATH>");
session_start();
$_SESSION["auth_user"] = ["username" => "admin", "role" => "admin",
  "logged_in_at" => time(), "last_activity" => time()];
require_once "tests/bootstrap.php";
// Auth::check() returns true
'
```

---

## Coding Conventions

> **Code comments, docblocks, and developer documentation (READMEs, test names, `.agents/**`) are English.** GitHub artifacts are English too: issue titles and bodies, pull-request titles and descriptions, whatever the conversation language. Dialogue with the user follows the language of the user's prompt — never default to German (or any other language) regardless of the conversation's history; answer in the language the current prompt is written in.

### PHP Core Classes

- **Namespace**: `gestalt\` for all core classes
- **File naming**: Lowercase with hyphens: `core/utils/arr.php`, `core/security/auth.php`
- **Class naming**: StudlyCaps matching namespace: `gestalt\Arr`, `gestalt\Auth`
- **Strict typing**: Always `declare(strict_types=1);`
- **Static helpers**: Utility classes (Arr, Str, Html) use static methods
- **No external frameworks**: Pure PHP, no Laravel/Symfony dependencies
- **Max 50 lines per method** — split longer methods; the gate counts named bodies only: anonymous callbacks are not measured — the hole is kept deliberately and recorded, with its measurements, in `.agents/rules/php.md` (QUALITY-65)
- **Max 600 lines per file** — new first-party PHP/JS/CSS files stay under it; existing oversized files are debt in `tests/baselines/file-length.txt` and that list may only shrink (`tests/core/FileCohesionRuleTest.php`, QUALITY-07). The method limit protects a single body; this one protects the file as the unit someone reads — a 300-line subsystem added inside an 11 000-line `app.js` satisfies the first rule and violates the house rule.
- **Code must be understandable by humans** — no tricky one-liners, deep nesting, or magic numbers

### Test-Driven Development (TDD)

Follow a strict Test-Driven Development workflow:

1. **Test-First**: For every function or feature, write the failing unit tests BEFORE writing any implementation code.
2. **Run & Fix**: Execute the test suite after generating the implementation. If any test fails, read the error log and fix the code immediately. Repeat until all tests pass ("green").
3. **Tool Formatting**: Strictly adhere to the tool calling format. Ensure all code blocks, file paths, and system commands are syntactically perfect and fully closed. Do not truncate tool outputs.

### API Endpoints

- Each endpoint includes `bootstrap.php` first: `require_once __DIR__ . '/../bootstrap.php';`
- `bootstrap.php` boots the layer; endpoints bind classes by explicit `use gestalt\…` imports (the alias seam is empty and retired — Decision 0047)
- Return JSON through the one path: `jsonApiResponse($data, $status)` / `jsonApiSuccess($data)` / `jsonApiError($message, $status)` (Decision 0052) — `: never`, status + headers + encoding in one place. The legacy idioms (manual `echo json_encode`, `JsonResponse`, `Response::json`) are measured debt: `ApiEmissionIdiomRatchetTest`'s baseline may only shrink, and a new occurrence in any file fails. Wire shapes of existing endpoints stay verbatim (PILLAR-07) — conversions are byte-identical, proven by curl diff per wave
- Auth check: `Auth::require()` or `Auth::requirePermission('admin')`
- CSRF validation on mutations: `Csrf::require()` (the per-file gate — `ApiGateCoverageTest` parses every file; the preamble stays per file, Decision 0052)

### Admin Panel (JavaScript)

- **No frameworks**: Vanilla JS, no React/Vue/Angular
- **Hash routing**: `router.register("#/route", async () => { ... })` — routes are registered in `initRoutes()` in `panel/js/app.js`
- **State management**: Store at `panel/js/store.js` with subscribe pattern
- **API client**: `panel/js/api.js` — wraps fetch with auth headers; all paths must end in `.php`
- **i18n**: `t('key')` from `panel/js/i18n.js`
- **Icons**: `icon('name', size)` from `panel/js/icons.js` (lucide)
- **Max 30 lines per function** — split otherwise; the gate counts named bodies only: anonymous callbacks are not measured — the hole is kept deliberately and recorded, with its measurements, in `.agents/rules/javascript.md` (QUALITY-65)
- **async/await instead of .then()/.catch()** — linear code flow is more readable

### Content Files

- **Pages**: frontmatter files in `content/<page-slug>/` directories (`index.md`, locale variants `index.<locale>.md`)
- **Entries**: frontmatter files in `content/collections/<collection>/<slug>.md` — fields in the `---` fence at byte 0, the Markdown body after the closing fence is the `content` field
- **Locales**: `<slug>.<locale>.md` for translations (e.g., `2024-01-15.news.en.md`)
- **Blueprints**: `_config.yml` in each collection directory

### Blueprint format (`content/collections/<name>/_config.yml`)

```yaml
name: News
template: news
entryTemplate: news-item.php
softDeletes: true
revisions: true
blueprint:
  fields:
    title:
      type: text
      label: Title
      required: true
    status:
      type: select
      label: Status
      default: published
      options:
        published: Published
        draft: Draft
```

---

## Key Architectural Patterns

### Authentication Flow

1. User visits `/panel/` → PHP injects `window.cms_is_logged_in`, `cms_username`, `cms_role`
2. If not logged in, SPA shows login form
3. Login POST to `/api/login.php` with CSRF token
4. Session cookie (PHPSESSID) persists auth state
5. All API calls send session cookie automatically

### Content Model

- **Page**: Static content pages (`content/01.home/index.md`)
- **Collection**: Grouped entries with shared blueprint (`content/collections/news/`)
- **Entry**: Single item in a collection (frontmatter + body)
- **Blueprint**: Field definitions stored in `_config.yml` per collection
- **Locale**: Content can have `.de.md`, `.en.md` variants

### Security Layers

1. **CSRF**: Token-based validation on all mutations (`Csrf::validate()`)
2. **Auth**: Session-based with timeout checks (`Auth::require()`)
3. **Rate Limiting**: API rate limiting via `RateLimiter` class
4. **Path Validation**: `PathValidator` prevents directory traversal
5. **Sanitizer**: Input/output sanitization via `Sanitizer` class
6. **Headers**: Security headers set by `Headers::security()`

**Managed mode** (Decision [0060](.agents/decisions/0060-managed-mode-is-installation-level-the-operator-is-a-channel.md)) is the installation-level structure lock: the existence of `site/managed.php` — written only by `cli/gestalt`, never by the panel, never a site-config key — makes the API refuse structure acts (403, admins included: **the `admin` role is not a boundary in the mode**, it is not a role) and the panel show the locked surfaces read-only. Structure changes go through the CLI channel (`managed:*`, `blueprint:show|validate|set`, `collection:delete`); do not move the flag into the site config — one door, one flag. The mode is an accident guard, not a sandbox: filesystem access remains full authority by definition.

### Cache

- Runtime cache lives in `.cache/` (MD5-named `.cache` files)
- Flush via API: `POST /api/cache.php` with `_action=flush` + CSRF token, or `DELETE /api/cache.php`
- Required permission: `cache.clear`

### Extensions System

Three pillars — `core/` (mechanics), `modules/` (domains), `extensions/` (hook behaviour) — are settled by Decision [0031](.agents/decisions/0031-name-the-layers-core-modules-extensions.md), and **all three layers now exist**: Core carries the runtime of both package layers (`core/modules/`, `core/extensions/`), `modules/` holds the domains, `extensions/` holds the hook behaviour. The vocabulary below is the shipped vocabulary.

- **No marketplace — and no marketplace machinery**: no marketplace is operated (Decision 0006); its remote classes, endpoints, config keys and panel views are **deleted**, not left disabled (Decision 0031 § 5 — landed). A `marketplace_*` switch must not return.
- **Discovery**: Local only — the `extensions/` directory scan (no remote catalog, ever).
- **Installation**: the operator channel — `cli/gestalt ext:install` (a ZIP or an in-place directory) — or a manual copy into `extensions/`. The extension pipeline installs `extension.json` packages only; a `module.json` package is refused by name (measured: the installer's error message) — the modules layer is discovered from `modules/`, it is not installed through this pipeline.
- **Trust boundary (QUALITY-10)**: installing an extension **is** arbitrary PHP execution by design — an extension's capabilities are the installing admin's, there is no sandbox. The sentence is carried in `docs/developer-guide.md` § Extensions, in the CLI prompts (`ext:install` states the boundary, `ext:activate` the execution), and in the panel's operator notice (both locales); `tests/core/ExtensionTrustStatementTest.php` pins them.
- **Storage**: Installed extensions reside in `extensions/`; the layer *runtime* code lives in `core/extensions/` and is Core — it knows a package's shape, never a package's name.
- **UI**: Referred to as "Extensions" in the admin panel.
- **Agent rule**: new features are built only by adding files under `modules/` or `extensions/`; a core change a feature forces is a separate core PR — the boundary is enforced by a test (PILLAR-05), not by prose alone.

### The surfaces an agent works in (ARCH-06)

The agent rule above decides where a **new feature** lives. It is not a statement
that the rest of the tree is closed — much of the work lands in `panel/`, `api/`
and `site/`. To answer "may an agent change this file?" without reading the code,
the six surfaces and their routes, stated once:

| Surface | What it is | Route for agent work |
| --- | --- | --- |
| `modules/` | the domains (data model, blueprints, content) | **Open.** New features live here, own feature PR. |
| `extensions/` | cross-cutting hook behaviour | **Open.** New behaviour lives here; remember the trust boundary above — an installed package is code. |
| `core/` | mechanics, incl. both package runtimes | **Task work only, never feature placement.** A change is its own `fix/`/`refactor/`/`chore/` PR (Decision 0031: a core change a feature forces is a separate core PR). `CoreBoundaryTest` is the gate. |
| `api/` | the only executable URL surface (PILLAR-07: transport accepted as-is, domain lives behind the endpoint) | **Task work.** Endpoints keep their URL, auth/CSRF gates and wire shape verbatim unless the task names a change; `ApiGateCoverageTest` refuses a missing gate. |
| `panel/` | the admin SPA (vanilla JS, no build step) | **Task work.** Functions split behind the injected-`ctx` seam; state belongs in `store.js` (QUALITY-18). **New or changed design decisions need the designer**; Jest + the Playwright suite are the net. |
| `site/` | templates, components, snippets (frontend) | **Task work** under the `cms-gestalt-template` skill: content through fields/blueprints, design values from the design source (`design-to-cms-gestalt`), never invented values. |

The reading is proved by the history: route waves in `panel/js/routes/`, endpoint
waves in `api/`, the content bundle's move through `core/` — all were normal,
gated task work, each as its own PR with its own CI gate. What stays closed is the
silent version: any of these touched **inside** an unrelated feature commit.

---

## Common Tasks

### Adding a new API endpoint

1. Create file in appropriate `api/<resource>/` folder
2. Include bootstrap: `require_once __DIR__ . '/../bootstrap.php';`
3. Add auth check: `Auth::require();` or `Auth::requirePermission('...');`
4. Validate CSRF for mutations: `Csrf::require()`
5. Process request from `$_POST`, `$_GET`, or JSON body via `Request::create()`
6. Return through the one path: `jsonApiResponse([...], $status)` (Decision 0052 — `ApiEmissionIdiomRatchetTest` refuses a new manual idiom)

### Adding a new core utility class

1. Create file at `core/utils/<name>.php` (lowercase filename)
2. Namespace: `gestalt`, class name: StudlyCaps
3. Always `declare(strict_types=1);`
4. Add `use gestalt\ClassName;` alias to `api/bootstrap.php` if needed in API endpoints
5. Write tests at `tests/core/utils/<ClassName>Test.php`

### Adding a new panel route

1. Register in `panel/js/app.js`: `router.register("#/route", async () => { ... })`
2. Add nav link in `panel/index.php` sidebar (if permanent)
3. Render with `contentArea.innerHTML = html;`

### Adding a new collection blueprint

1. Create directory `content/collections/<name>/`
2. Create `content/collections/<name>/_config.yml` (see Blueprint format above)
3. The collection is auto-discovered — no registration needed

### Bumping the version

1. Edit `core/version.php`:
   - `GESTALT_VERSION` → new semver string (e.g. `'0.1.1'`; the first public release is `0.1.0`)
   - `GESTALT_VERSION_CODE` → `MAJOR * 10000 + MINOR * 100 + PATCH`
   - `CMS_RELEASE_DATE` → today's date (`YYYY-MM-DD`)
2. Add release entry to `changelog.md`

---

## Debugging Tips

- **Server PHP errors**: Check `<LOG_PATH>`
- **cms.gestalt app log**: Check `.logs/YYYY-MM.log`
- **API 401**: Session expired or cookie not sent — re-authenticate
- **CSRF failures**: Get fresh token from panel page before each POST
- **JS errors**: Open browser console on `/panel/` or use Chrome API console error check above
- **Class not found**: Check `core/autoloader.php` mapping and `api/bootstrap.php` aliases
- **Cache stale**: Flush via `POST /api/cache.php`

## Troubleshooting

- **nginx 404**: Use direct `.php` paths — no rewriting needed; every URL must map to a real file
- **403/404 on `content/`, `site/`, `.env`, `.git`**: the shipped deny rules working, not a bug. Missing rules = content, credentials and the dependency inventory served as plain text; check with `bin/check-public-paths.sh <base-url>` (§ Deployment target)
- **`window.BASE_URL` empty**: JS fallback derives from `location.pathname`
- **API 404**: Check all `panel/js/api.js` paths end with `.php` extension
- **`tempnam()` PHP 8.1+ Warning**: Use `@tempnam()` in `core/helpers.php`

---

## Git & Commit Rules

- **Every commit is public.** The tracked history of this repository *is* the
  published history. Incident prose with real topology, credentials or customer
  data belongs outside this tree, never in a commit here — working records about
  internal operations are not part of this tree. Public-facing audits and notes
  are scrubbed at writing time, not afterwards.
  Two guards keep it true: `bin/secret-scan.sh` (CI job "Secret scan") refuses
  credential shapes in the tree, the reachable history and the commit messages;
  `tests/core/PortabilityTest.php` trips on new internal values in tracked files.
- **Conventional commits**: `feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`
- **Branches**:
  - `main` — the only long-lived branch, receives PRs from feature branches
  - Feature branches — one per task: `feat/<topic>`, `fix/<topic>`, `refactor/<topic>`, `chore/<topic>`, `docs/<topic>`, always branched from an up-to-date `main`
  - `main-development` — **deprecated** (retired 2026-09-09, see `.agents/decisions/0004`) — do not use
- **Remote**: use the remote configured in `git remote` and the credentials in `.env` (`GIT_REMOTE_TOKEN`); do not hard-code a host in docs. Push with the git credential helper or that token. If the remote answers a redirect (e.g. after an owner rename), use the final owner or `curl -L` on every call.
- **Feature-PR workflow (mandatory)**: every task is developed on its own feature branch and merged into `main` via pull request:

  ```bash
  # 1. Start from an up-to-date main
  git checkout main && git pull origin main

  # 2. Create a feature branch for the task
  git checkout -b chore/repo-cleanup

  # 3. Open an issue for the task (English title + body: problem, scope,
  #    acceptance) — every PR traces back to one (Decision 0049):
  #    gh issue create --title "<task>" --body "<problem, scope, acceptance>"

  # 4. Commit (conventional message, stage specific files)
  git add <specific-files>
  git commit -m "chore: repo cleanup"

  # 5. Push the branch, open a PR: <feature-branch> → main; the PR body
  #    references the issue ("Closes #<n>" — the merge closes it)
  git push origin chore/repo-cleanup
  ```

  - **Every PR traces back to an issue** (Decision [0049](.agents/decisions/0049-every-pull-request-traces-back-to-a-forge-issue.md)): the issue is opened before the PR, in English, and carries the problem, scope and acceptance criteria; local commits may come first, but the issue is not a prerequisite for every local commit. The board row stays the internal record, the issue is the public record.
  - Stage specific files by name — avoid `git add -A` to prevent accidentally staging `.env` or unrelated files.
  - After the PR is merged: `git checkout main && git pull`, then delete the merged feature branch locally and on the remote.

---

## Design Decisions

Durable decisions (architecture, workflow, formats, tooling) are recorded as numbered Markdown files in **`.agents/decisions/`** (ADR style). Conventions and template: `.agents/decisions/README.md`.

- Naming: `NNNN-short-kebab-slug.md`, numbers strictly increasing and never reused
- Status: `accepted` or `superseded by NNNN` — records are **never edited in place**; a change is a new record
- Record a decision when a choice should not be re-litigated later — including user decisions and mandates
- **Not** for: temporary task state, facts derivable from code, one-off findings (those belong in working notes, not in a decision record)

<!-- taskflow -->
## taskflow

- `concurrency: 1` — only one parallel phase at a time (no parallelization)
- `chain` shorthand instead of `tasks` for strictly sequential flows
- Example:

  ```jsonc
  {
    "name": "my-flow",
    "concurrency": 1,
    "phases": [ ... ]
  }
  ```
<!-- /taskflow -->
