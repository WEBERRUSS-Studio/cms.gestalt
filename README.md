# Flat-File CMS - Entwicklungsumgebung

## 🚀 Schnellstart

### 1. Docker starten
```bash
docker compose up -d
```

### 2. Im Browser öffnen
- **Web:** http://localhost:8080
- **phpMyAdmin:** http://localhost:8081
- **MailHog UI:** http://localhost:8025

### 3. Container Shell
```bash
docker compose exec web bash
```

### 4. Composer Dependencies
```bash
docker compose exec web composer install
```

### 5. Stoppen
```bash
docker compose down
```

### 6. Stoppen + Daten löschen
```bash
docker compose down -v
```

---

## 📁 Verzeichnisstruktur

```
project/
├── public/              # Web-root (Apache DocumentRoot)
│   ├── index.php        # Frontend Entry Point
│   └── .htaccess        # URL-Rewriting & Security
├── content/             # Flat-File Inhalte (Markdown)
│   ├── pages/           # Seiten
│   ├── blog/            # Blog-Einträge
│   └── media/           # Medien
├── templates/           # Twig Templates
│   ├── partials/        # Parts (header, footer, etc.)
│   └── blocks/          # Content-Blöcke
├── assets/              # Statische Dateien
│   ├── css/
│   ├── js/
│   └── images/
├── src/                 # PHP Source-Code
├── config/              # Konfiguration
├── scripts/             # Hilfs-Skripte
│   └── deploy.sh        # Deploy zu Remote-Server
├── docker/
│   └── db/init/         # Datenbank-Initialisierung
├── docker-compose.yml   # Docker Konfiguration
├── Dockerfile           # Web-Server Image
├── .env                 # Umgebungsvariablen
└── .gitignore
```

---

## 🔧 Docker Services

| Service | Port | Beschreibung |
|---------|------|-------------|
| **web** | 8080 | PHP 8.3 + Apache (mit Xdebug) |
| **db** | 3306 | MySQL 8.0 |
| **phpmyadmin** | 8081 | Datenbankverwaltung |
| **mailhog** | 1025 / 8025 | E-Mail Testing |

---

## 📦 Deploy zum Server

```bash
# Nach Dev-Server
REMOTE_HOST=dev.example.com REMOTE_USER=www ./scripts/deploy.sh dev

# Nach Staging
REMOTE_HOST=staging.example.com REMOTE_USER=www ./scripts/deploy.sh staging

# Nach Production
REMOTE_HOST=example.com REMOTE_USER=www ./scripts/deploy.sh production
```

---

## 🐛 Debugging

### Xdebug mit VS Code
1. Installiere die **PHP Debug** Extension
2. Erstelle `.vscode/launch.json`:
```json
{
    "version": "0.2.0",
    "configurations": [
        {
            "name": "Listen for Xdebug",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "/var/www/html": "${workspaceFolder}"
            }
        }
    ]
}
```

### Log-Dateien
```bash
docker compose logs -f web
docker compose logs -f db
```

---

## 🔑 Standard-Zugangsdaten

| Service | User | Password |
|---------|------|----------|
| MySQL Root | root | rootpass |
| MySQL Database | mysite | secret |
| phpMyAdmin | root | rootpass |

---

## 📝 Konfiguration anpassen

Bearbeite die `.env`-Datei für:
- Ports
- Datenbank-Zugangsdaten
- Projekt-Name
