# gestalt CMS — Projektinformation

> **Zuletzt aktualisiert:** 2026-06-11  
> **Status:** Entwicklung (main-development Branch)

---

## 🚀 Schnellstart

```bash
# Repository klonen
git clone http://LAN-HOST:3022/daniel/gestalt.git
cd gestalt

# Branch wechseln
git checkout main-development

# Docker Umgebung starten
docker compose up -d

# Dependencies installieren
docker compose exec web composer install
```

---

## 🔐 Zugangsdaten

| Service | Benutzer | Passwort |
|---------|----------|----------|
| Gitea Repository | `dev` | `12345678` |
| Git Remote | http://LAN-HOST:3022/daniel/gestalt.git | — |

---

## 📁 Repository

- **URL:** `http://LAN-HOST:3022/daniel/gestalt.git`
- **Branch:** `main-development`
- **Remote Name:** `origin`

---

## 🏗️ Architektur

### Tech Stack
- **Backend:** PHP 8.3
- **Webserver:** Apache (Docker)
- **Frontend:** Vue.js (Admin Panel)
- **Templates:** Twig
- **Testing:** PHPUnit 10.5
- **Package Manager:** Composer

### Projektstruktur
```
gestalt/
├── api/              # REST API Endpoints
├── assets/           # Statische Dateien (CSS, JS, Images)
├── core/             # Kern-Framework (gestalt\ Namespace)
├── content/          # Flat-File Inhalte (Markdown)
├── panel/            # Admin Panel (Vue.js)
├── plans/            # Entwicklungspläne & Dokumentation
├── plugins/          # Plugin-System
├── site/             # Site-Konfiguration
├── templates/        # Twig Templates
├── tests/            # PHPUnit Tests
├── uploads/          # Medien-Uploads
├── index.php         # Frontend Entry Point
├── style.css         # Styling
├── composer.json     # PHP Dependencies
├── docker-compose.yml # Docker Umgebung
├── Dockerfile        # Webserver Image
├── .htaccess         # Apache Rewrite & Security
├── .env              # Umgebungsvariablen
├── docs/
│   └── changelog.md  # Versionshistorie
```

---

## 🐳 Docker Umgebung

### Services
| Service | Port | Beschreibung |
|---------|------|--------------|
| **web** | 8080 | PHP 8.3 + Apache + Xdebug |

### Ports
| Port | Zugang |
|------|--------|
| **8080** | CMS Webinterface |

### Docker Befehle
```bash
# Starten
docker compose up -d

# Stoppen
docker compose down

# Logs
docker compose logs -f web

# Shell im Container
docker compose exec web bash

# Dependencies installieren
docker compose exec web composer install

# Tests ausführen
docker compose exec web ./vendor/bin/phpunit
```

---

## 📝 Entwicklung

### Git Workflow
```bash
# Neuen Branch erstellen
git checkout -b feature/meine-funktion main-development

# Committen
git add .
git commit -m "feat: beschreibung der änderung"

# Pushen
git push origin main-development
```

### Composer
```bash
# Neue Package hinzufügen
docker compose exec web composer require vendor/package

# Dependencies aktualisieren
docker compose exec web composer update

# Autoloader regenerieren
docker compose exec web composer dump-autoload
```

### PHPUnit
```bash
# Alle Tests
docker compose exec web ./vendor/bin/phpunit

# Einzelne Testklasse
docker compose exec web ./vendor/bin/phpunit tests/ExampleTest.php

# Mit Coverage
docker compose exec web ./vendor/bin/phpunit --coverage-html coverage/
```

---

## 🔧 Konfiguration

### .env (Umgebungsvariablen)
```env
PROJECT_NAME=gestalt
APP_PORT=8080
```

### core/ (Framework)
- Router
- Config Manager
- Database (optional)
- Auth System
- Cache
- Middleware
- Sanitizer

### site/ (Site-Konfiguration)
- Seiten
- Navigation
- Plugins
- Themes

---

## 📚 Wichtige Dateien

| Datei | Beschreibung |
|-------|--------------|
| `index.php` | Frontend Entry Point |
| `core/` | Framework Kern |
| `api/` | REST API |
| `panel/` | Admin Panel |
| `site/` | Site Konfiguration |
| `content/` | Flat-File Content |
| `templates/` | Twig Templates |
| `plans/` | Entwicklungspläne |
| `docs/changelog.md` | Versionshistorie |
| `readme.md` | Projekt-Dokumentation |

---

## 🐛 Debugging

### Xdebug
- **Port:** 9003
- **Modus:** develop,debug
- **Config:** `xdebug.start_with_request=yes`

### Logs
```bash
# Container Logs
docker compose logs -f web

# PHP Errors
docker compose exec web php -v

# Apache Config
docker compose exec web apache2ctl -t
```

---

## 📦 Deploy

```bash
# Nach Production
REMOTE_HOST=example.com REMOTE_USER=www ./scripts/deploy.sh production
```

---

## 🤝 Entwicklungsteam

- **Account:** dev
- **Repository Owner:** daniel
- **Plattform:** Gitea (LAN-HOST:3022)

---

## 📞 Support

- **Issue Tracker:** Gitea Issues
- **Pull Requests:** Gitea MRs
- **Documentation:** `plans/` Verzeichnis

---

*Erstellt am 2026-06-11*
