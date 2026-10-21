# cms.gestalt — Flat-File Content Management System

**cms.gestalt** is a PHP-based flat-file CMS with no database. All content lives as Markdown files.

## Stack

| Component | Technology |
| ----------- | ------------ |
| **PHP** | 8.2+ (Apache or nginx + PHP-FPM) |
| **Storage** | Markdown + YAML (no database) |
| **Frontend** | Pure PHP (no Twig/framework) |
| **Admin Panel** | Vanilla JS SPA (no build step) |
| **API** | REST endpoints with session auth or stateless API tokens (`X-API-Token` header, or `Authorization: Bearer` where the server forwards it to PHP) |

## Features

- **File-Based CMS** — No database setup needed, content stored as plain Markdown files
- **Collection & Entry System** — Structured content with blueprint-driven schemas, 16 field types, and dynamic form generation
- **Blueprint Schema** — Define field types, validation rules, and sanitization per collection (text, textarea, markdown, email, url, number, date, time, checkbox, select, multiselect, tags, image, file, structure, blocks)
- **Visual Blueprint Editor** — SPA-based editor with drag-and-drop field reordering, categorized field type selector, configuration panel, form preview, and preset templates (Blog Post, Portfolio Item, Team Member, Product, Event)
- **Entry Management** — Create, edit, duplicate, sort, filter, paginate, and search entries with tag support and status (published/draft)
- **Internationalization (i18n)** — Locale detection (URL prefix → session → browser Accept-Language → config default), JSON-based translation files with `{placeholder}` interpolation, locale-aware date formatting via IntlDateFormatter with strftime fallback, `__()` / `_e()` helper functions, RTL detection
- **Page Management** — Static pages with hierarchy and customizable homepage slug
- **Markdown Editor** — Write content in Markdown with live preview (via Marked.js)
- **Admin Panel** — Vanilla JavaScript SPA with client-side routing, state management, dark mode, and responsive design
- **Plugin System** — Installable plugins via ZIP upload (no marketplace — by decision), activation/deactivation, settings API, and lifecycle hooks
- **Event System** — Pub/sub dispatcher with priority-based listeners and history tracking
- **Revision History** — Configurable version retention (default 50), auto-prune, and restore
- **Trash Management** — Soft-delete with configurable retention period (default 30 days), auto-expiry, and restore
- **Update System** — Manifest-based update checking, download, backup creation, and atomic application
- **Cache System** — File-based caching with configurable TTL and mtime-based invalidation
- **Logging** — 8 severity levels with monthly log rotation
- **Authentication** — Session-based authentication with role-based access control (admin, redakteur, autor, mitarbeiter)
- **Security** — CSRF protection, rate limiting, security headers (CSP, HSTS, X-Frame-Options), input sanitization, path traversal prevention, atomic file writes with file locking
- **File Management** — Upload, rename, delete, bulk operations, drag-and-drop upload, modal file picker, thumbnail generation (GD library), image preview lightbox
- **Zero Dependencies** — Pure PHP backend, no frameworks required

## Requirements

- PHP 8.0+
- Any web server with PHP support (Apache, nginx, Caddy, PHP built-in)
  — no mod_rewrite or server-specific config required
- A web browser

## Installation

1. Clone or copy the project to your web server directory:

```bash
git clone <your-repo> /var/www/your-site
cd /var/www/your-site
```

1. Make sure the `content/`, `uploads/`, and `.backups/` directories are writable:

```bash
chmod -R 755 content uploads .backups
```

1. Create `site/config.php` from the example below and configure your credentials:

```php
<?php
return [
    'site' => [
        'title' => 'My Site',
        'language' => 'en',
        'debug' => false,
        'homepage' => 'home',
    ],
    'users' => [
        [
            'username' => 'admin',
            'password' => '$2y$10$...hashed-password...', // Generate with password_hash()
            'email' => 'admin@example.com',
            'role' => 'admin'
        ]
    ],
    'locale' => [
        'default_locale' => 'en',
        'fallback_locale' => 'en',
        'available_locales' => ['en', 'de'],
        'display_names' => ['en' => 'English', 'de' => 'Deutsch'],
    ],
    'cache' => [
        'enabled' => true,
        'ttl' => 3600,
    ],
    'revisions' => [
        'maxVersions' => 50,
    ],
    'trash' => [
        'retentionDays' => 30,
    ],
];
```

1. Access the admin panel at `/panel/` and login with your credentials.

## Server Configuration

cms.gestalt requires **zero web server configuration**. Upload the folder and it works.

### How it works

All API endpoints are direct `.php` files — the web server serves them natively:

```
/api/login.php           → api/login.php
/api/pages/              → api/pages/index.php
/api/collections/        → api/collections/index.php
/api/entries/bulk-translate → api/entries/bulk-translate.php
/api/tokens/                → api/tokens/index.php
```

No URL rewriting. No router. No server-specific config.

### Apache

The `.htaccess` file handles frontend SPA routing (non-existent pages → `index.php`).
Ensure `AllowOverride All` is set in your Apache config.

### nginx

⚠️ **nginx requires configuration — the "zero config" promise applies to Apache only.**

nginx ignores `.htaccess` completely. That file is what protects `content/`,
`.logs/`, `.backups/`, `.env` and `site/config.php` from direct download on
Apache. On nginx you **must** use the provided [`nginx.conf`](nginx.conf),
which replicates all deny rules and blocks script execution in `uploads/`.
Deploying on nginx without it exposes drafts, logs, backups and credentials.

### cPanel / Plesk / Shared Hosting

Works out of the box. Upload via FTP/cPanel file manager.

### Subdirectory Installation

cms.gestalt works in subdirectories (e.g. `example.com/gestalt/`). The PHP layer
detects the base path automatically — no configuration needed.

## Development Environment

The web server runs **outside** the container:

| URL | Description |
| ----- | ------------- |
| `${DEV_URL}` | Frontend |
| `${DEV_URL}/panel/` | Admin Panel |
| `${DEV_URL}/api/` | REST API |

**Login**: See `.env` (`CMS_ADMIN_PASSWORD`)

## Browser Automation

A headless Chrome (Puppeteer) is available at `${CHROME_API_URL}`:

```bash
# Screenshot
curl -s -X POST ${CHROME_API_URL}/screenshot \
  -H 'Content-Type: application/json' \
  -d '{"url":"${DEV_URL}/"}' -o /tmp/shot.png

# Rendered HTML (after JS execution)
curl -s -X POST ${CHROME_API_URL}/content \
  -H 'Content-Type: application/json' \
  -d '{"url":"${DEV_URL}/"}'

# Execute JS code (Puppeteer)
curl -s -X POST ${CHROME_API_URL}/function \
  -H 'Content-Type: application/json' \
  -d '{"code":"module.exports = async ({ page }) => { await page.goto(\"${DEV_URL}/\"); return { type: \"json\", data: await page.title() }; };"}'
```

## Quick Start

### PHPUnit Tests

```bash
# All tests
php vendor/bin/phpunit

# Specific test
php vendor/bin/phpunit --filter=testGetSimple

# Single file
php vendor/bin/phpunit tests/core/utils/ArrTest.php
```

### Test PHP Classes (inline)

```bash
cd /workspace && php -r '
define("BASE_PATH", "/workspace");
require_once "tests/bootstrap.php";
echo json_encode(Collection::all(), JSON_PRETTY_PRINT);
'
```

## Project Structure

```
gestalt/
├── index.php                     # Main entry point / router
├── .htaccess                     # Apache rewrite rules
├── style.css                     # Frontend styles
│
├── core/                         # Core CMS classes
│   ├── application.php           # Dependency container & config
│   ├── autoloader.php            # Custom class autoloader (lowercase filenames with namespace mapping)
│   ├── request.php               # HTTP request handling
│   ├── response.php               # HTTP response handling
│   ├── router.php                # Request routing (API/panel/frontend)
│   ├── version.php               # Version constants
│   ├── helpers.php               # Global helper functions
│   │
│   ├── cache/
│   │   └── cache.php             # File-based cache in /.cache/ with TTL & mtime validation
│   │
│   ├── entries/                  # Entry/collection system
│   │   ├── entry.php             # Content entry within a collection
│   │   ├── entry-list.php        # Filterable, sortable, paginateable entry collection
│   │   ├── collection.php        # Collection (directory of entries + blueprint)
│   │   ├── blueprint.php         # Schema definitions with validation & sanitization
│   │   ├── revision.php          # Entry version history
│   │   ├── search.php            # Full-text search across entries
│   │   ├── search-results.php    # Ranked search result container
│   │   └── trashed-entry.php     # Soft-deleted entry with auto-expiry
│   │
│   ├── events/
│   │   ├── events.php            # Pub/sub event dispatcher
│   │   └── bootstrap.php         # Event listener registration
│   │
│   ├── files/
│   │   └── file.php             # File object with MIME, size, thumbnail handling
│   │
│   ├── helpers/
│   │   └── json.php             # JsonResponse utility class (success, error, send, methodNotAllowed)
│   │
│   ├── i18n/
│   │   ├── locale.php            # Locale detection chain & RTL detection
│   │   └── translator.php        # JSON-based translation with fallback chain
│   │
│   ├── log/
│   │   └── log.php               # Logging with 8 severity levels & rotation
│   │
│   ├── pages/
│   │   ├── page.php              # Static page object
│   │   ├── pagelist.php          # Page collection
│   │   └── site.php              # Site root with options & navigation
│   │
│   ├── plugins/
│   │   ├── plugin.php            # Plugin instance with metadata & hooks
│   │   └── plugin-manager.php    # Plugin discovery, activation, lifecycle
│   │
│   ├── security/
│   │   ├── auth.php              # Session-based authentication
│   │   ├── csrf.php              # CSRF token generation & validation
│   │   ├── headers.php           # Security response headers (CSP, HSTS, etc.)
│   │   ├── ratelimiter.php       # File-based rate limiting with atomic writes
│   │   ├── sanitizer.php         # Input sanitization (string, html, email, url, slug, int, float, json, etc.)
│   │   └── validator.php         # Generic validation system (make, rule, validate, passes, fails, errors)
│   │
│   ├── template/
│   │   └── renderer.php          # Template & snippet rendering
│   │
│   ├── update/
│   │   └── updater.php           # Manifest check, download, backup, apply
│   │
│   └── utils/
│       ├── arr.php               # Array helpers (dot-notation get/set)
│       ├── file-util.php         # File utility methods (recursive copy, etc.)
│       ├── html.php              # HTML escaping & tag generation (e(), tag(), attributes(), purify(), sanitizeUrl())
│       ├── path-validator.php    # Path traversal prevention
│       └── str.php               # String helpers (slug, markdown, file size)
│
├── api/                          # JSON API endpoints
│   ├── bootstrap.php             # Shared API initialization
│   ├── cache.php                 # Cache flush (DELETE/POST)
│   ├── login.php                 # User authentication (POST)
│   ├── logout.php                # Logout (POST)
│   ├── search.php                # Global search (GET)
│   ├── site.php                  # Site configuration (GET/POST)
│   ├── activity/                 # Activity log endpoints
│   ├── blueprints/               # Blueprint CRUD (index, show, update)
│   ├── collections/              # Collection CRUD + duplicate
│   ├── entries/                  # Entry CRUD + duplicate
│   ├── files/                    # File management + folders + thumbnails
│   ├── pages/                    # Page CRUD
│   ├── plugins/                  # Plugin management (index, show, activate, etc.)
│   ├── revisions/                # Revision listing & restore
│   ├── trash/                    # Trash listing, restore, delete
│   ├── update/                   # Update check, download, apply
│   └── users/                    # User management (admin only)
│
├── panel/                        # Admin Panel SPA
│   ├── index.php                 # Panel entry point
│   ├── assets/
│   │   ├── gestalt.svg           # Logo
│   │   └── lucide.min.js         # Lucide icon library
│   ├── css/
│   │   └── admin.css             # Admin styles with design tokens & dark mode
│   ├── fonts/
│   │   └── MartianMono-*.woff2   # Monospace font
│   └── js/
│       ├── api.js                # API client
│       ├── app.js                # Main application (routes, UI generation)
│       ├── icons.js              # Icon component (Lucide wrapper)
│       ├── router.js             # Client-side hash-based routing
│       ├── store.js              # State management
│       └── theme.js              # Theme toggle (auto/light/dark)
│
├── site/                         # Site configuration & frontend
│   ├── config.php                # Site settings, users, locale, cache config
│   ├── templates/                # PHP page templates
│   │   ├── default.php
│   │   ├── home.php
│   │   ├── event.php
│   │   ├── events.php
│   │   ├── news-item.php
│   │   ├── news.php
│   │   ├── portfolio.php
│   │   ├── portfolio-item.php
│   │   ├── product.php
│   │   ├── team.php
│   │   └── team-member.php
│   ├── snippets/                 # Reusable partials
│   │   ├── blocks.php
│   │   ├── footer.php
│   │   ├── head.php
│   │   └── header.php
│   └── translations/             # i18n translation files
│       ├── en.json               # English translations (base)
│       └── de.json               # German translations
│
├── content/                      # User-generated content
│   ├── collections/              # Content collections (each = directory with entries)
│   ├── revisions/                # Entry version history
│   └── trash/                    # Soft-deleted entries
│
├── uploads/                      # Uploaded files
├── plugins/                      # User-installed plugins
│   └── hello-world/              # Example plugin
├── .backups/                     # Update backup archives
├── plans/                        # Development plans & documentation
├── .agents/                       # Agent & project knowledge (memory, decisions, docs, features, tasks)
├── tests/                        # PHPUnit test suite
└── phpunit.xml.dist              # PHPUnit configuration
```

## Collections & Entries

Content is organized into **collections** — directories inside `content/collections/` that contain a blueprint configuration file (`_config.yml`) and individual entry files (`.md`). Field definitions can be placed inline or in a separate `_fields.yml`.

### Collection Blueprint (`_config.yml`)

```yaml
name: blog
title: Blog Posts
fields:
  title:
    type: text
    required: true
    label: Title
  content:
    type: markdown
    required: true
    label: Content
    buttons: [bold, italic, links, code]
  excerpt:
    type: textarea
    label: Excerpt
  date:
    type: date
    label: Date
  tags:
    type: tags
    label: Tags
  status:
    type: select
    label: Status
    options:
      draft: Draft
      published: Published
    default: draft
```

### Entry File (`my-post.md`)

Entry files use a section-delimited format with `===` field headers:

```
=== title
My Blog Post

=== content
This is the main **content** of the entry.

It supports Markdown formatting like:

- Bold text
- Lists
- Links
- Code blocks

=== date
2026-06-01

=== status
published

=== tags
php, cms, markdown
```

### Available Field Types

| Type        | Description                          |
|-------------|--------------------------------------|
| `text`      | Single-line text                     |
| `textarea`  | Multi-line text                      |
| `markdown`  | Markdown editor with toolbar         |
| `email`     | Email input with validation          |
| `url`       | URL input with validation            |
| `number`    | Numeric input with min/max           |
| `date`      | Date picker                          |
| `time`      | Time picker                          |
| `checkbox`  | Boolean switch                       |
| `select`    | Dropdown selection                   |
| `multiselect` | Multi-option selection             |
| `tags`      | Tag input with autocomplete          |
| `image`     | Image file selector                  |
| `file`      | File selector                        |
| `structure` | Nested repeatable blocks             |
| `blocks`    | Flexible content block builder       |

## Template System

Templates are PHP files in `site/templates/`. They receive the following variables:

- `$page` — The current page object
- `$site` — The site root object
- `$content` — Array of page content fields
- `$locale` — The current locale string
- `$collection` — (Entry routes) The current collection
- `$entry` — (Entry routes) The current entry

### Example Template (`default.php`)

```php
<!DOCTYPE html>
<html lang="<?= $locale ?>">
<head>
    <meta charset="UTF-8">
    <title><?= $page->title() ?> - <?= $site->option('site.title') ?></title>
</head>
<body>
    <?php snippet('header') ?>
    
    <main>
        <h1><?= $page->title() ?></h1>
        
        <?php if ($page->subtitle()): ?>
            <p class="subtitle"><?= $page->subtitle() ?></p>
        <?php endif; ?>
        
        <div class="content">
            <?= Str::markdown($page->content()) ?>
        </div>
    </main>
    
    <?php snippet('footer') ?>
</body>
</html>
```

### Snippets

Snippets are reusable partials stored in `site/snippets/`:

```php
<?php // site/snippets/header.php ?>
<header>
    <nav>...</nav>
</header>
```

Include snippets in templates:

```php
<?php snippet('header', ['var' => 'value']) ?>
<?php echo snippet('header', ['var' => 'value'], true) ?>
```

### Internationalized Templates

Templates use i18n helpers for translatable strings:

```php
<h1><?= __('homepage-title') ?></h1>
<p><?= _e('welcome-message') ?></p>
<p><?= _e('entry-count', ['count' => $count]) ?></p>
<p><?= formatDate($entry->date(), 'long') ?></p>
```

Translation files are stored in `site/translations/{locale}.json`:

```json
{
  "homepage-title": "Welcome",
  "welcome-message": "Welcome to our site",
  "entry-count-singular": "{count} entry",
  "entry-count-plural": "{count} entries"
}
```

Locale detection is automatic: URL prefix (`/de/`, `/en/`) → session → browser Accept-Language → config default.

## API Endpoints

All API endpoints return JSON and require authentication (except login). Write-heavy endpoints are rate-limited.

### Authentication

| Method | Endpoint          | Description       |
|--------|-------------------|-------------------|
| POST   | `/api/login`      | Authenticate user |
| POST   | `/api/logout`     | Logout            |

### Pages

| Method | Endpoint                  | Description          |
|--------|---------------------------|----------------------|
| GET    | `/api/pages/`             | List all pages       |
| GET    | `/api/pages/show.php?slug=` | Get single page      |
| POST   | `/api/pages/create.php`   | Create new page       |
| POST   | `/api/pages/update.php`   | Update existing page |
| POST   | `/api/pages/delete.php`   | Delete page          |

### Collections

| Method | Endpoint                        | Description               |
|--------|----------------------------------|---------------------------|
| GET    | `/api/collections/`              | List all collections      |
| GET    | `/api/collections/show.php?name=` | Get single collection   |
| POST   | `/api/collections/create.php`    | Create new collection     |
| POST   | `/api/collections/update.php`    | Update collection config  |
| POST   | `/api/collections/duplicate.php` | Duplicate collection      |
| POST   | `/api/collections/delete.php`    | Delete collection         |

### Entries

| Method | Endpoint                       | Description              |
|--------|---------------------------------|--------------------------|
| GET    | `/api/entries/?collection=&page=&sort=` | List entries with pagination |
| GET    | `/api/entries/show.php?collection=&slug=` | Get single entry    |
| POST   | `/api/entries/create.php`       | Create new entry         |
| POST   | `/api/entries/update.php`       | Update entry             |
| POST   | `/api/entries/duplicate.php`    | Duplicate entry          |
| POST   | `/api/entries/translate.php`    | Create entry translation |
| POST   | `/api/entries/delete.php`       | Trash entry              |

### Files

| Method | Endpoint                        | Description               |
|--------|---------------------------------|--------------------------|
| GET    | `/api/files/?subdir=`           | List uploaded files       |
| POST   | `/api/files/upload.php`         | Upload file(s)            |
| POST   | `/api/files/rename.php`         | Rename file               |
| DELETE | `/api/files/delete.php`         | Delete file(s)            |
| GET    | `/api/files/thumbnail.php?path=&size=` | Serve image thumbnail |
| GET    | `/api/files/folders.php`        | List folder structure     |
| POST   | `/api/files/folder-rename.php`  | Rename folder             |
| POST   | `/api/files/folder-delete.php`  | Delete folder             |

### Locales

| Method | Endpoint                        | Description               |
|--------|---------------------------------|--------------------------|
| GET    | `/api/locales/index.php`         | List available locales    |
| GET    | `/api/locales/translations.php`  | Get locale translations   |

### Plugins

| Method | Endpoint                        | Description               |
|--------|---------------------------------|--------------------------|
| GET    | `/api/plugins/`                  | List all plugins          |
| GET    | `/api/plugins/show.php?slug=`   | Get plugin details        |
| POST   | `/api/plugins/activate.php`     | Activate plugin           |
| POST   | `/api/plugins/deactivate.php`   | Deactivate plugin          |
| POST   | `/api/plugins/delete.php`       | Delete plugin files       |
| GET    | `/api/plugins/settings.php`     | Get plugin settings        |

### Revisions

| Method | Endpoint                             | Description               |
|--------|-------------------------------------------------------|---------------------------|
| GET    | `/api/revisions/?collection=&entry=`  | List revisions for entry  |
| GET    | `/api/revisions/show.php?id=`         | Show revision             |
| POST   | `/api/revisions/restore.php`         | Restore revision           |

### Trash

| Method | Endpoint                        | Description               |
|--------|---------------------------------|--------------------------|
| GET    | `/api/trash/`             | List trashed entries     |
| POST   | `/api/trash/restore.php`  | Restore from trash       |
| POST   | `/api/trash/delete.php`   | Permanently delete       |

### Blueprints

| Method | Endpoint                        | Description               |
|--------|---------------------------------|--------------------------|
| GET    | `/api/blueprints/`               | List all blueprints       |
| GET    | `/api/blueprints/show.php?name=` | Get blueprint details     |
| POST   | `/api/blueprints/update.php`     | Update blueprint fields   |

### Updates

| Method | Endpoint                        | Description               |
|--------|---------------------------------|--------------------------|
| GET    | `/api/update/check.php`     | Check for updates           |
| GET    | `/api/update/download.php`  | Download update package     |
| POST   | `/api/update/apply.php`     | Apply downloaded update     |
| GET    | `/api/update/info.php`      | Get update information      |
| GET    | `/api/update/log.php`       | List installed versions     |

### Users (admin only)

| Method | Endpoint                 | Description            |
|--------|--------------------------|------------------------|
| GET    | `/api/users/`            | List all users         |
| GET    | `/api/users/me.php`      | Get current user       |
| POST   | `/api/users/create.php`  | Create user            |
| POST   | `/api/users/update.php`  | Update user            |
| POST   | `/api/users/delete.php`  | Delete user            |

### Other

| Method | Endpoint             | Description              |
|--------|----------------------|--------------------------|
| GET    | `/api/site.php`      | Get/set site config      |
| DELETE | `/api/cache.php`     | Clear all caches         |
| GET    | `/api/search?q=&collection=` | Global search          |
| GET    | `/api/activity/`     | Activity log (admin)     |

### Example API Request (JavaScript)

```javascript
// Login
const loginResponse = await fetch('/api/login', {
    method: 'POST',
    body: new FormData(Object.entries({
        username: 'admin',
        password: process.env.CMS_ADMIN_PASSWORD || 'ADMIN_PASSWORD'
    }))
});

const data = await loginResponse.json();
console.log(data); // { success: true, user: {...} }
```

## Admin Panel

The admin panel is a Single Page Application (SPA) built with vanilla JavaScript. It provides:

### Dashboard

- Overview of site statistics (pages, entries, files)
- Quick links to common tasks

### Pages Management

- View all pages in a table
- Create new pages with slug and title
- Edit existing pages with Markdown editor
- Delete pages (with confirmation dialog)
- Auto-generate slug from title, unsaved changes warning

### Collections & Entries

- Browse collections with entry counts and metadata
- Visual blueprint editor with drag-and-drop field reordering
- Entry table with sort controls (date, title, status, modified)
- Entry editor with dynamic form generation from blueprint
- Client-side form validation with inline error display
- Markdown toolbar for rich text fields
- Structure field editor for nested blocks
- Tag management

### File Browser

- Card-based grid with thumbnails
- Drag-and-drop upload with progress indicators
- Modal file picker (preserves editing context)
- Inline rename with validation
- Bulk operations (delete, copy URLs)
- Search and filter
- Image preview lightbox

### Site Settings

- View and edit site configuration
- Manage blueprints

### Plugins

- List installed plugins with status
- Activate/deactivate plugins
- View plugin settings
- Delete plugins

### Users (admin only)

- List, create, edit, and delete users
- Role assignment: admin (everything), redakteur (all content, no structure), autor (create & edit, no delete), mitarbeiter (read-only)

### Trash

- View trashed entries with expiry dates
- Restore or permanently delete

### Updates

- Check for new versions
- Download and apply updates
- Automatic backup before updates

### Global Search

- Search across all entries and pages (Ctrl+K shortcut)

### Theme

- Three-state theme toggle: auto / light / dark
- Dark mode with WCAG AA contrast ratios
- Persisted to localStorage

## Global Helper Functions

| Function              | Description                                    |
|-----------------------|------------------------------------------------|
| `app()`               | Get the application container instance         |
| `config($key)`        | Retrieve a configuration value (dot notation)  |
| `url($path)`          | Generate a root-relative URL                   |
| `asset($path)`        | Generate a URL for a static asset              |
| `snippet($name)`      | Render a template snippet                      |
| `e($value)`           | Escape a string for HTML output (delegates to `gestalt\Html::e()`) |
| `logger($level, $msg)` | Write a log entry (the name cannot be `log()`: PHP builtin collision) |                              |
| `event($name, $data)` | Dispatch an event                              |
| `cache()`             | Get the cache singleton                        |
| `cache_enabled()`     | Check if caching is enabled                    |
| `plugin($slug)`       | Get a plugin instance or the plugin manager    |
| `plugin_manager()`    | Get the PluginManager singleton                |
| `updater()`           | Get the updater singleton                      |
| `cms_version($key)`   | Get the current CMS version                    |
| `__($key, $params)`   | Translate a string                             |
| `_e($key, $params)`   | Echo a translated string                       |

| `formatDate(string $date, string $format = 'long'): string` | Locale-aware date formatting (`long`, `medium`) |
| `atomicFilePutContents(string $filename, string $data): bool|int` | Atomic file write with temp file + rename + LOCK_EX |

## Plugin System

Plugins are installed via ZIP upload in the admin panel or by copying a plugin directory into `plugins/`. **By project decision (`.agents/decisions/0006`), cms.gestalt operates no plugin marketplace** (maintenance reasons).

Plugins are directories inside `plugins/` with a `plugin.json` manifest:

```json
{
  "name": "Hello World",
  "slug": "hello-world",
  "version": "1.0.0",
  "description": "A sample plugin",
  "author": "Your Name",
  "license": "MIT"
}
```

And an `index.php` entry point that defines a class extending `gestalt\Plugin`:

```php
<?php
class HelloWorldPlugin extends gestalt\Plugin {
    public function onActivate(): void {
        // Plugin activation logic
    }
}
```

## Security Features

1. **Session-based Authentication** — Secure login with PHP sessions, idle timeout, absolute session limit, and fixation prevention
2. **Role-based Access Control** — Admin-only endpoint validation with HTTP 403 responses
3. **CSRF Protection** — Token validation with single-use token rotation for all state-changing operations
4. **Rate Limiting** — File-based rate limiter on all write-heavy API endpoints (HTTP 429)
5. **Security Headers** — Content-Security-Policy, HSTS, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy
6. **Password Hashing** — bcrypt password hashing
7. **Input Sanitization** — Type-aware sanitization via [`Sanitizer`](core/security/sanitizer.php) class (`string()`, `html()`, `email()`, `url()`, `slug()`, `int()`, `float()`, `alphanumeric()`, `filename()`, `json()`)
8. **Input Validation** — Generic validation via [`Validator`](core/security/validator.php) (`make()`, `rule()`, `validate()`, `passes()`, `fails()`, `errors()`) and blueprint-driven field validation via [`Blueprint::validateEntryData()`](core/entries/blueprint.php)
9. **File Upload Validation** — MIME type and extension checking
10. **Directory Traversal Prevention** — Path validation on all file and directory operations
11. **Atomic File Writes** — Temp file + rename pattern prevents partial writes
12. **File Locking** — flock(LOCK_EX) on all content read/write operations
13. **Error Handling** — Generic error messages to clients; full details logged server-side in production

## Development

### Adding New Field Types

Add a new field type to the blueprint system:

1. Add the type to the validator in `core/entries/blueprint.php` (e.g. in `validateEntryData()`)
2. Add sanitization in `sanitizeField()` in the same file
3. Add a corresponding field template in the panel (`panel/js/app.js` → `generateFieldHtml()`)

### Adding New API Endpoints

Create a new PHP file in the `api/` directory:

```php
<?php
declare(strict_types=1);

namespace gestalt;

require_once __DIR__ . '/../bootstrap.php';

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Response;
use gestalt\JsonResponse;

header('Content-Type: application/json');

Auth::require();
Csrf::require();

// Your endpoint logic here
JsonResponse::send(['success' => true]);
```

### Creating Plugins

1. Create a directory in `plugins/` with a `plugin.json` manifest
2. Create an `index.php` entry point extending `gestalt\Plugin`
3. Override `onActivate()`, `onDeactivate()`, or add custom methods
4. Plugin settings are available via the admin panel

### Running Tests

```bash
./vendor/bin/phpunit
```

## Events

The event system dispatches events for content operations, authentication, plugins, and updates. Listeners are registered in `core/events/bootstrap.php`:

- `entry.created` — After an entry is created
- `entry.updated` — After an entry is updated
- `entry.deleted` — After an entry is deleted
- `page.created` — After a page is created
- `page.updated` — After a page is updated
- `page.deleted` — After a page is deleted
- `auth.login` — After a successful login
- `auth.logout` — After logout
- `plugin.activated` — After a plugin is activated
- `plugin.deactivated` — After a plugin is deactivated
- `plugin.uninstalled` — After a plugin is removed
- `cms.plugins_loaded` — After all activated plugins have loaded
- `update.checked` — After an update check completes
- `update.applied` — After an update is applied
- `update.failed` — After an update fails

## Git Workflow

```bash
git checkout main && git pull origin main
git checkout -b feat/<topic>
git add <specific-files>
git commit -m "feat: <description>"
git push origin feat/<topic>          # then open a PR → main
```

- **Branch**: `main` — one feature branch per task, merged via PR (see AGENTS.md §"Git & Commit Rules")
- **Remote**: `origin` → use git credential helper or `.env` (`GIT_REMOTE_TOKEN`)
- **Conventional Commits**: `feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`

## License

MIT © [WEBERRUSS Studio](mailto:mail@weberruss.com) — see [LICENSE](LICENSE).

The license text ships in every release ZIP
(`bin/build-release.sh` copies `LICENSE` into the build stage).

## Credits

Built with 💖 for gestaltpark
