# gestalt CMS — Flat-File Content Management System

**gestalt** is a PHP-based flat-file CMS with no database. All content lives as Markdown files.

## Stack

| Component | Technology |
|-----------|------------|
| **PHP** | 8.2+ (Apache) |
| **Storage** | Markdown + YAML (no database) |
| **Frontend** | Pure PHP (no Twig/framework) |
| **Admin Panel** | Vanilla JS SPA (no build step) |
| **API** | REST endpoints with session auth |

## Development Environment

The Apache server runs **outside** the container:

| URL | Description |
|-----|-------------|
| `http://LAN-HOST:8080/gestalt-dev/` | Frontend |
| `http://LAN-HOST:8080/gestalt-dev/panel/` | Admin Panel |
| `http://LAN-HOST:8080/gestalt-dev/api/` | REST API |

**Login**: admin / admin123

## Browser Automation

A headless Chrome (Puppeteer) is available at `http://chrome-host:3000`:

```bash
# Screenshot
curl -s -X POST http://chrome-host:3000/screenshot \
  -H 'Content-Type: application/json' \
  -d '{"url":"http://LAN-HOST:8080/gestalt-dev/"}' -o /tmp/shot.png

# Rendered HTML (after JS execution)
curl -s -X POST http://chrome-host:3000/content \
  -H 'Content-Type: application/json' \
  -d '{"url":"http://LAN-HOST:8080/gestalt-dev/"}'

# Execute JS code (Puppeteer)
curl -s -X POST http://chrome-host:3000/function \
  -H 'Content-Type: application/json' \
  -d '{"code":"module.exports = async ({ page }) => { await page.goto(\"http://LAN-HOST:8080/gestalt-dev/\"); return { type: \"json\", data: await page.title() }; };"}'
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
- **Remote**: `origin` → `http://LAN-HOST:3022/daniel/gestalt.git`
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
