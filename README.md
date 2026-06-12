# gestalt CMS — Flat-File Content Management System

**gestalt** is a PHP-based flat-file CMS with no database. All content lives as Markdown files.

## Stack

| Component | Technology |
|-----------|------------|
| **PHP** | 8.2+ (Apache or nginx + PHP-FPM) |
| **Storage** | Markdown + YAML (no database) |
| **Frontend** | Pure PHP (no Twig/framework) |
| **Admin Panel** | Vanilla JS SPA (no build step) |
| **API** | REST endpoints with session auth |

## Server Configuration

gestalt requires **zero web server configuration**. Upload the folder and it works.

### How it works

All API endpoints are direct `.php` files — the web server serves them natively:

```
/api/login.php           → api/login.php
/api/pages/              → api/pages/index.php
/api/collections/        → api/collections/index.php
/api/entries/bulk-translate → api/entries/bulk-translate.php
```

No URL rewriting. No router. No server-specific config.

### Apache

The `.htaccess` file handles frontend SPA routing (non-existent pages → `index.php`).
Ensure `AllowOverride All` is set in your Apache config.

### nginx

The `.htaccess` file is **ignored by nginx**. If you get 404s on frontend SPA routes,
add a PHP handler. See `nginx.conf` for a minimal example.

### cPanel / Plesk / Shared Hosting

Works out of the box. Upload via FTP/cPanel file manager.

### Requirements

| Requirement | Details |
|-------------|---------|
| **PHP** | 8.2+ with `session`, `json`, `mbstring` |
| **Web Server** | Any PHP-capable server (Apache, nginx, IIS, etc.) |
| **mod_rewrite** | Only for frontend SPA (not for API) |
| **URL rewriting** | Only for frontend SPA (not for API) |

### Subdirectory Installation

gestalt works in subdirectories (e.g. `example.com/gestalt/`). The PHP layer
detects the base path automatically — no configuration needed.

## Development Environment

The web server runs **outside** the container:

| URL | Description |
|-----|-------------|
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
/workspace/
├── api/                    # REST API Endpoints
├── core/                   # PHP Core (gestalt\ namespace)
├── content/                # Flat-File Content (Markdown)
├── panel/                  # Admin Panel SPA
├── site/                   # Templates, Snippets, Translations
├── tests/                  # PHPUnit Tests
├── uploads/                # User Uploads
├── media/                  # Media Assets
├── .cache/                 # Runtime Cache
├── .logs/                  # Log Files
├── composer.json           # Dependencies
└── phpunit.xml             # PHPUnit Configuration
```

## Git Workflow

```bash
git add -A && git commit -m "feat: <description>"
git push origin main-development
```

- **Branch**: `main-development`
- **Remote**: `origin` → use git credential helper or `.env` (`GIT_REMOTE_TOKEN`)
- **Conventional Commits**: `feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`

## Security

- **CSRF**: Token-based (`Csrf::validate()`)
- **Auth**: Session-based with timeout checks
- **Rate Limiting**: API rate limiting
- **Path Validation**: Prevents directory traversal
- **Sanitizer**: Input/Output sanitization
- **Security Headers**: `Headers::security()`

## Credits

Built with 💖 for gestaltpark
