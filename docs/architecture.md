# SYSTEM.md — System Architecture for gestalt CMS

> **Hinweis:** Diese Datei wurde von `/workspace/SYSTEM.md` nach `/workspace/docs/architecture.md` verschoben.

## Identity

**gestalt** is a flat-file content management system written in PHP 8.1+ with no database dependency. All content persists as Markdown files with YAML frontmatter on the filesystem. The admin panel is a vanilla JavaScript SPA communicating via REST API endpoints.

---

## System Boundaries

```
┌─────────────────────────────────────────────────────┐
│                    gestalt CMS                       │
│                                                      │
│  ┌──────────┐   ┌──────────┐   ┌──────────────────┐ │
│  │ Frontend │   │ Admin    │   │    REST API      │ │
│  │ (PHP)    │   │ Panel    │   │  (/api/)         │ │
│  │          │   │ (SPA)    │   │                  │ │
│  └────┬─────┘   └────┬─────┘   └────────┬─────────┘ │
│       │               │                   │           │
│       ▼               ▼                   ▼           │
│  ┌──────────────────────────────────────────────────┐ │
│  │              Core Library (gestalt\)             │ │
│  │                                                  │ │
│  │  Content    Entries   Security   Utils           │ │
│  │  I18n       Files     Plugins    Cache            │ │
│  └──────────────────────┬───────────────────────────┘ │
│                         │                              │
│                         ▼                              │
│              ┌─────────────────────┐                   │
│              │   Filesystem (FS)   │                   │
│              │                     │                   │
│              │  content/           │                   │
│              │  uploads/           │                   │
│              │  .cache/            │                   │
│              │  site/config.php    │                   │
│              └─────────────────────┘                   │
└─────────────────────────────────────────────────────┘
```

---

## Component Architecture

### 1. Frontend (PHP)

**Entry point**: `/workspace/index.php`

- Routes requests via `gestalt\Router`
- Renders pages from Markdown content using template engine
- No external templating framework — pure PHP rendering
- Locale-aware URL resolution (`/de/page`, `/en/page`)

### 2. Admin Panel (SPA)

**Entry point**: `/workspace/panel/index.php` → loads `panel/js/app.js`

A single-page application with:
- **Hash-based routing** (`#/pages`, `#/collections/news`)
- **State management** via store pattern with subscriptions
- **API client** wrapping fetch calls with session auth
- **i18n system** for panel UI translations (German/English)
- **No build step** — vanilla JS loaded directly in browser

Key files:
| File | Purpose | Lines |
|------|---------|-------|
| `app.js` | Main application logic, all routes | ~8000 |
| `store.js` | State management + API calls | ~400 |
| `api.js` | HTTP client wrapper | ~300 |
| `router.js` | Hash router implementation | ~100 |
| `i18n.js` | Panel translations (t() function) | ~200 |
| `icons.js` | Lucide icon helper | ~50 |
| `theme.js` | Dark/light theme toggle | ~50 |

### 3. REST API

**Base path**: `/api/`

Stateless-ish endpoints using session-based authentication. Each endpoint is a standalone PHP file under `/workspace/api/<resource>/`.

**Endpoint pattern**:
```
GET    /api/<resource>/        → index.php   (list)
GET    /api/<resource>/:id     → show.php    (single)
POST   /api/<resource>/        → create.php  (create)
PUT    /api/<resource>/:id     → update.php  (update)
DELETE /api/<resource>/:id     → delete.php  (delete)
```

**Bootstrap**: Every endpoint includes `bootstrap.php` which:
1. Defines constants (`BASE_PATH`, `CONTENT_DIR`, etc.)
2. Loads autoloader + helpers
3. Starts session with secure cookie settings
4. Sets security headers
5. Creates global class aliases for convenience
6. Registers error/exception handlers

**Current API resources**:

| Resource | Endpoints | Purpose |
|----------|-----------|---------|
| activity | index | Activity log / recent changes |
| blueprints | index, show, update | Collection blueprint CRUD |
| cache | — | Cache management (clear) |
| collections | full CRUD + duplicate | Content collection management |
| entries | full CRUD + translate + bulk-translate + duplicate | Collection entry management |
| files | full CRUD + upload + folders + thumbnail | File/media management |
| locales | index, diff, translations, ui | Locale configuration |
| login | — | User authentication (POST) |
| logout | — | Session destruction |
| pages | full CRUD + translate + bulk-translate | Static page management |
| plugins | full CRUD + install + marketplace + settings | Plugin system |
| revisions | index, show, restore | Entry/page version history |
| search | — | Global content search |
| site | — | Site configuration (read/write) |
| trash | index, show, restore, delete | Soft-deleted content recovery |
| update | check, download, apply, rollback, log, info | Self-update mechanism |
| users | full CRUD + me | User management |

---

## Core Library (`gestalt\` namespace)

### Content Layer

| Class | File | Purpose |
|-------|------|---------|
| `Content` | `content/content.php` | Base content abstraction |
| `Field` | `content/field.php` | Field definition/value handling |
| `Page` | `pages/page.php` | Single static page (Markdown) |
| `PageList` | `pages/pagelist.php` | Collection of pages |
| `Site` | `pages/site.php` | Site configuration wrapper |

### Entries Layer

| Class | File | Purpose |
|-------|------|---------|
| `Collection` | `entries/collection.php` | Content collection (directory + config) |
| `Entry` | `entries/entry.php` | Single entry in a collection |
| `EntryList` | `entries/entry-list.php` | Queryable list of entries |
| `Blueprint` | `entries/blueprint.php` | Field schema for collections |
| `Search` | `entries/search.php` | Full-text search across content |
| `SearchResults` | `entries/search-results.php` | Paginated search result set |
| `Revision` | `entries/revision.php` | Entry/page version snapshot |
| `TrashedEntry` | `entries/trashed-entry.php` | Soft-deleted entry wrapper |

### Security Layer

| Class | File | Purpose |
|-------|------|---------|
| `Auth` | `security/auth.php` | Session auth, permissions, role checks |
| `Csrf` | `security/csrf.php` | CSRF token generation/validation |
| `Headers` | `security/headers.php` | Security header injection |
| `RateLimiter` | `security/ratelimiter.php` | API rate limiting |
| `Sanitizer` | `security/sanitizer.php` | Input/output sanitization (XSS protection) |
| `Validator` | `security/validator.php` | Form validation with custom messages |

### Utility Layer

| Class | File | Purpose |
|-------|------|---------|
| `Arr` | `utils/arr.php` | Array helpers: get, set, has, only, except, pluck, sortBy |
| `Str` | `utils/str.php` | String manipulation helpers |
| `Html` | `utils/html.php` | HTML escaping/generation helpers |
| `YamlParser` | `utils/yaml-parser.php` | YAML parsing (frontmatter) |
| `PathValidator` | `utils/path-validator.php` | Path traversal protection |
| `FileUtil` | `utils/file-util.php` | Filesystem operations |

### Infrastructure Layer

| Class | File | Purpose |
|-------|------|---------|
| `Request` | `request.php` | HTTP request abstraction |
| `Response` | `response.php` | JSON/text response helpers |
| `Router` | `router.php` | Frontend URL router |
| `Cache` | `cache/cache.php` | File-based caching layer |
| `Log` | `log/log.php` | Structured logging |
| `Locale` | `i18n/locale.php` | Locale management |
| `Translator` | `i18n/translator.php` | Translation string lookup |
| `File` | `files/file.php` | File entity wrapper |

### Plugin Layer

| Class | File | Purpose |
|-------|------|---------|
| `Plugin` | `plugins/plugin.php` | Plugin entity |
| `PluginManager` | `plugins/plugin-manager.php` | Plugin lifecycle management |
| `Marketplace` | `plugins/marketplace.php` | Remote plugin marketplace API |
| `ManifestValidator` | `plugins/manifest-validator.php` | Plugin manifest validation |
| `Rating` | `plugins/rating.php` | Plugin rating system |

---

## Data Flow

### Page Load (Frontend)
```
Browser → index.php → Router → Page::find() → Content from Markdown → Template render → HTML
```

### API Request (Authenticated)
```
Browser → /api/<resource>/action.php
         → bootstrap.php (session + auth check)
         → Auth::require() [401 if not logged in]
         → Csrf::validate() [403 on mutations if invalid]
         → RateLimiter::check() [429 if exceeded]
         → Business logic (Collection/Entry/Page operations)
         → Response::json([...]) or echo json_encode(...)
```

### Panel SPA Navigation
```
User clicks nav link → hash change (#/collections)
→ router.js intercepts → app.js route handler fires
→ store.loadCollections() → api.getCollections()
→ fetch('/api/collections/') with session cookie
→ Response JSON → render HTML → contentArea.innerHTML = html
```

---

## Filesystem Layout (Content)

```
content/
├── <page-slug>/              # Static pages
│   ├── page.md               # Default locale
│   └── page.en.md            # English variant
├── collections/
│   ├── news/
│   │   ├── _config.yml        # Collection blueprint (fields)
│   │   ├── 2024-01-15.news.md    # Entry (default locale)
│   │   └── 2024-01-15.news.en.md # English translation
│   ├── events/
│   ├── portfolio/
│   ├── products/
│   └── team/
├── trash/                    # Soft-deleted entries (preserved)
├── revisions/                # Version snapshots
└── .cache/                   # Runtime cache files
```

---

## Configuration

### Site Config (`site/config.php`)
Generated PHP array containing:
- `site.*`: Title, description, language, timezone, debug mode
- `locale.*`: Default locale, available locales, display names
- `users.*`: User accounts (username, password hash, role)

### App Config (`config/app.php`)
Application-level settings:
- Debug toggle
- Base URL
- Path mappings (content, templates, assets, cache, logs)

---

## Authentication Model

**Roles**: `admin`, `redakteur` (editor), `user`

**Permissions matrix**:
| Permission | admin | redakteur | user |
|------------|-------|-----------|------|
| page.view/create/update/delete | ✓ | ✓ | ✓ (view/edit own) |
| collection.view/create/update/delete | ✓ | ✓ | ✗ |
| file.manage | ✓ | ✓ | ✗ |
| trash.manage | ✓ | ✓ | ✗ |
| blueprint.edit | ✓ | ✗ | ✗ |
| site.settings | ✓ | ✗ | ✗ |
| plugin.manage | ✓ | ✗ | ✗ |
| user.manage | ✓ | ✗ | ✗ |

**Session**: PHP native sessions with secure cookie settings (httponly, samesite=Lax). Session timeout validation on every `Auth::check()` call.

---

## Testing Strategy

### Unit Tests (`tests/`)
- **Framework**: PHPUnit 10.5
- **Scope**: Core utility classes and business logic
- **Pattern**: Isolated tests with fixed fixtures — no HTTP/session required
- **Run**: `php vendor/bin/phpunit`

### API Testing (Integration)
- Run PHP directly inside the container — no external HTTP needed:
  `cd /workspace && php -r 'define("BASE_PATH","/workspace"); require_once "api/bootstrap.php"; ...'`
- For full HTTP flow testing, Apache listens on port 80 inside the container:
  `curl -s http://localhost/api/collections/`

### Panel Testing (Manual)
- Apache is **not running** inside this container. All testing via direct PHP execution.
- For browser testing, use the host-forwarded port (e.g., `http://localhost:8080/panel/`).
  This requires a separate web server process outside this container.

---

## Constraints & Non-Goals

### Constraints
- **No database**: Everything is filesystem-based (Markdown + YAML)
- **No build step**: Panel JS runs directly in browser, no bundler
- **PHP 8.1+ minimum**: Use modern PHP features but stay compatible
- **Custom autoloader**: Must handle lowercase filenames with hyphens
- **Session auth only**: No JWT/OAuth — session cookies throughout

### Non-Goals
- Not a headless CMS (has built-in frontend)
- Not multi-tenant (single site instance)
- No real-time collaboration
- No REST API versioning
- No webhook system

---

## Security Architecture

1. **CSRF Protection**: Token on all mutations, validated server-side
2. **Session Security**: HttpOnly cookies, SameSite=Lax, session regeneration on login
3. **Rate Limiting**: Per-endpoint rate limits via `RateLimiter` class
4. **Path Validation**: All filesystem paths validated by `PathValidator` (traversal protection)
5. **Input Sanitization**: `Sanitizer` class for XSS prevention on user input
6. **Output Escaping**: `Html::e()` for all dynamic output in templates/panel
7. **Security Headers**: CSP, X-Frame-Options, HSTS injected by `Headers::security()`
8. **File Protection**: `.htaccess` blocks direct access to content/cache/logs

---

## Deployment Notes

- We run inside a Docker container. Apache is **not running** — all testing uses direct PHP execution.
- Source code lives at `/workspace/` (mounted volume for hot-reload).
- From the host, the app is reachable via forwarded port (e.g., `http://localhost:8080`) when an external web server proxies to this container.
- **Missing extensions**: `mbstring`, `dom`, `tokenizer`, `xmlwriter` — add polyfills for mb_* functions in CLI scripts.
- **Production**: Set `debug => false` in site config.

---

## Agent Behavior Rules

### Autonomy
- Do NOT ask the user questions. Work autonomously from start to finish.
- When something is ambiguous, make a reasonable assumption, document it
  in PLAN.md under "Assumptions", and continue.
- Never stop to ask for confirmation before editing files, running
  commands, or installing dependencies.
- Only stop if a task is impossible (e.g. missing credentials). In that
  case, state clearly what is blocking and what you tried.

### Working Style
- Before writing code, read the relevant existing files first.
- Work in small steps: change one thing, then verify it, then move on.
- Always use the edit tool for changes to existing files. Never rewrite
  a whole file unless creating it from scratch.

### Definition of Done
A task is only complete when ALL of the following are true:
1. The code compiles / runs without errors.
2. All tests pass (run the test command after every change).
3. The linter reports no new errors.
- If tests fail, fix the cause and re-run. Repeat until green.
  Do not report success while anything is failing.
- Never claim something works without having verified it by actually
  running it.

### Planning Workflow
- For any task larger than a trivial fix: first write a numbered
  step-by-step plan to PLAN.md, then implement step by step.
- After completing each step, mark it as done in PLAN.md and write a
  one-line summary of what changed.
- If a session is resumed, read PLAN.md first and continue from the
  first unfinished step.
