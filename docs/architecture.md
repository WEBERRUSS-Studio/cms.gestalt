# SYSTEM.md — System Architecture for gestalt CMS

> **Hinweis:** Diese Datei wurde von `/workspace/SYSTEM.md` nach `/workspace/docs/architecture.md` verschoben.

## Identity

**gestalt** is a flat-file content management system written in PHP 8.1+ with no database dependency. All content persists as Markdown files with YAML frontmatter on the filesystem. The admin panel is a vanilla JavaScript SPA communicating via REST API endpoints.

**Design Philosophy: Plug & Play**
- **Zero-Dependency:** No external databases (SQL) or memory stores (Redis) required for core functionality.
- **Zero-Config:** Designed to work immediately upon deployment to any standard PHP environment.

---

## System Boundaries

```
│                    gestalt CMS                       │
│                                                      │
│  │ Frontend │   │ Admin    │   │    REST API      │ │
│  │ (PHP)    │   │ Panel    │   │  (/api/)         │ │
│  │          │   │ (SPA)     │   │                  │ │
│  └────┬─────┘   └────┬─────┘   └────────┬─────────┘ │
│       │               │                   │           │
│       ▼               ▼                   ▼           │
│  │              Core Library (gestalt\)             │ │
│  │                                                      │ │
│  │  Content    Entries   Security   Utils           │ │
│  │  I18n       Files     Plugins    Cache            │ │
│                         │                              │
│                         ▼                              │
│              │   Filesystem (FS)   │                   │
│              │                     │                   │
│              │  content/           │                   │
│              │  uploads/           │                   │
│              │  .cache/            │                   │
│              │  site/config.php   │                   │
│                                                        │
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
| entries | full CRUD + translate + bulk-translate + duplicate | Content collection entry management |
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
|-------|-------|---------|
| `Content` | `content/content.php` | Base content abstraction |
| `Field` | `content/field.php` | Field definition/value handling |
| `Page` | `pages/page.php` | Single static page (Markdown) |
| `PageList` | `pages/pagelist.php` | Collection of pages |
| `Site` | `site/site.php` | Site configuration wrapper |

### Entries Layer

| Class | File | Purpose |
|-------|-------|---------|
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
|-------|-------|---------|
| `Auth` | `security/auth.php` | Session auth, permissions, role checks |
| `Csrf` | `security/csrf.php` | CSRF token generation/validation |
| `Headers` | `security/headers.php` | Security header injection |
| `RateLimiter` | `security/ratelimiter.php` | API rate limiting |
| `Sanitizer` | `security/sanitizer.php` | Input/output sanitization (XSS protection) |
| `Validator` | `security/validator.php` | Form validation with custom messages |

### Utility Layer

| Class | File | Purpose |
|-------|-------|---------|
| `Arr` | `utils/arr.php` | Array helpers: get, set, has, only, except, pluck, sortBy |
| `Str` | `utils/str.php` | String manipulation helpers |
| `Html` | `utils/html.php` | HTML escaping/generation helpers |
| `YamlParser` | `utils/yaml-parser.php` | YAML parsing (frontmatter) |
| `PathValidator` | `utils/path-validator.php` | Path traversal protection |
| `FileUtil` | `utils/file-util.php` | Filesystem operations |

### Infrastructure Layer

| Class | File | Purpose |
|-------|-------|---------|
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
|-------|-------|---------|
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
└── .cache/                  # Runtime cache files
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
| Permission | admin | editor | author | user |
|------------|-------|--------|--------|------|
| page.view/create/update/delete | ✓ | ✓ | ✓ (view/edit own) | ✓ (view/edit own) |
| collection.view/create/update/delete | ✓ | ✓ | ✗ | ✗ |
| entries.view/create/update/delete | ✓ | ✓ | ✓ (view/edit own) | ✗ |
| file.manage | ✓ | ✓ | ✗ | ✗ |
| trash.manage | ✓ | ✓ | ✗ | ✗ |
| blueprint.edit | ✓ | ✗ | ✗ | ✗ |
| site.settings | ✓ | ✗ | ✗ | ✗ |
| plugin.manage | ✓ | ✗ | ✗ | ✗ |
| user.manage | ✓ | ✗ | ✗ | ✗ |

**Session**: PHP native sessions with secure cookie settings (httponly, samesite=Lax). Session timeout validation on every `Auth::check()` call.
- **Protection**: The `admin` user cannot be deleted by any user (including themselves) to prevent system lockout.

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
- For full HTTP flow testing: Apache listens on port 80 inside the container:
  `curl -s http://localhost/api/collections/`

---

## Data Integrity & Scalability

### Data Integrity
**Critical: Concurrency Control**
To prevent race conditions and data corruption during simultaneous write operations (e.g., two admins saving the same entry), the system must implement **advisory file locking (`flock()`)** within the `FileUtil` and core writing processes.

### Scalability Roadmap (Future Extensions)
As the system grows, the following components can be extended or replaced to support higher loads:
- **Relational Data:** Migration to a database (SQL) if complex relational queries become a bottleneck.
- **High-Performance Caching:** Moving from filesystem-based cache to memory-based solutions (e.g., APCu or Redis) for multi-server/distributed environments.
- **Advanced Search:** Integration of a dedicated search engine (e.g., Meilisearch or Elasticsearch) for extremely large content volumes and complex filtering.

---

## Constraints & Non-Goals

### Constraints
- **No database:** Everything is filesystem-based (Markdown + YAML).
- **No build step:** Panel JS runs directly in browser.
- **PHP 8.1+ minimum:** Use modern PHP features.
- **Custom autoloader:** Handles lowercase filenames with hyphens.
- **Session auth only:** Session cookies throughout.

### Non-Goals
- Not a headless CMS.
- Not multi-tenant.
- No real-time collaboration.
- No REST API versioning.
- No webhook system.

---

## Security Architecture

1. **CSRF Protection**: Token on all mutations, validated server-side.
2. **Session Security**: HttpOnly cookies, SameSite=Lax, session regeneration on login.
3. **Rate Limiting**: Per-endpoint rate limits via `RateLimiter` class.
4. **Path Validation**: All filesystem paths validated via `PathValidator`.
5. **Input Sanitization**: `Sanitizer` class for XSS prevention.
6. **Output Escaping**: `Html::e()` for all dynamic output.
7. **Security Headers**: CSP, X-Frame-Options, HSTS injected by `Headers::security()`.
8. **File Protection**: `.htaccess` blocks direct access to sensitive directories.

---

## Agent Behavior Rules

### Autonomy
- Do NOT ask the user questions. Work autonomously.
- If ambiguous, assume, document in PLAN.md, and continue.
- Never stop for confirmation before editing or running commands.
- Stop only if a task is impossible (e.g., missing credentials).

### Working Style
- Read relevant files before writing code.
- Work in small, verifiable steps.
- Use the `edit` tool for existing files. Do not rewrite entire files unless creating them.

### Definition of Done
1. Code compiles and runs without errors.
2. All tests pass.
3. Linter reports no errors.
4. Verified by running the code.
