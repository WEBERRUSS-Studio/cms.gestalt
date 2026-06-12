# gestalt CMS — Flat-File Content Management System

**gestalt** ist ein PHP-basiertes Flat-File CMS ohne Datenbank. Alle Inhalte leben als Markdown-Dateien.

## Stack

| Komponente | Technologie |
|------------|-------------|
| **PHP** | 8.2+ (Apache) |
| **Speicher** | Markdown + YAML (keine Datenbank) |
| **Frontend** | Reines PHP (kein Twig/Framework) |
| **Admin Panel** | Vanilla JS SPA (kein Build-Step) |
| **API** | REST-Endpoints mit Session-Auth |

## Entwicklungsumgebung

Der Apache-Server läuft **ausserhalb** des Containers:

| URL | Beschreibung |
|-----|-------------|
| `http://LAN-HOST:8080/gestalt-dev/` | Frontend |
| `http://LAN-HOST:8080/gestalt-dev/panel/` | Admin Panel |
| `http://LAN-HOST:8080/gestalt-dev/api/` | REST API |

**Login**: admin / admin123

## Browser Automation

Ein Headless Chrome (Puppeteer) steht unter `http://chrome-host:3000` zur Verfügung:

```bash
# Screenshot
curl -s -X POST http://chrome-host:3000/screenshot \
  -H 'Content-Type: application/json' \
  -d '{"url":"http://LAN-HOST:8080/gestalt-dev/"}' -o /tmp/shot.png

# Gerendertes HTML (nach JS-Ausführung)
curl -s -X POST http://chrome-host:3000/content \
  -H 'Content-Type: application/json' \
  -d '{"url":"http://LAN-HOST:8080/gestalt-dev/"}'

# JS-Code ausführen (Puppeteer)
curl -s -X POST http://chrome-host:3000/function \
  -H 'Content-Type: application/json' \
  -d '{"code":"module.exports = async ({ page }) => { await page.goto(\"http://LAN-HOST:8080/gestalt-dev/\"); return { type: \"json\", data: await page.title() }; };"}'
```

## Schnellstart

### PHPUnit Tests

```bash
# Alle Tests
php vendor/bin/phpunit

# Einzeltest
php vendor/bin/phpunit --filter=testGetSimple

# Einzelne Datei
php vendor/bin/phpunit tests/core/utils/ArrTest.php
```

### PHP-Klassen testen (inline)

```bash
cd /workspace && php -r '
define("BASE_PATH", "/workspace");
require_once "tests/bootstrap.php";
echo json_encode(Collection::all(), JSON_PRETTY_PRINT);
'
```

## Projektstruktur

```
/workspace/
├── api/                    # REST API Endpoints
├── core/                   # PHP Core (gestalt\ namespace)
├── content/                # Flat-File Content (Markdown)
├── panel/                  # Admin Panel SPA
├── site/                   # Templates, Snippets, Translations
├── tests/                  # PHPUnit Tests
├── uploads/                # User-Uploads
├── media/                  # Medien-Assets
├── .cache/                 # Runtime Cache
├── .logs/                  # Log-Dateien
├── composer.json           # Dependencies
└── phpunit.xml             # PHPUnit Konfiguration
```

## Git Workflow

```bash
git add -A && git commit -m "feat: <description>"
git push origin main-development
```

- **Branch**: `main-development`
- **Remote**: `origin` → `http://LAN-HOST:3022/daniel/gestalt.git`
- **Conventional Commits**: `feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`

## Sicherheit

- **CSRF**: Token-basiert (`Csrf::validate()`)
- **Auth**: Session-basiert mit Timeout-Checks
- **Rate Limiting**: API-Ratenbegrenzung
- **Path Validation**: Verhindert Directory Traversal
- **Sanitizer**: Input/Output Sanitization
- **Security Headers**: `Headers::security()`

## Credits

Entwickelt mit 💖 für gestaltpark
