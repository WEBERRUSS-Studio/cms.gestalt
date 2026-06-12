# Agent Knowledge Base

**Aktiv:** 2026-06-11  
**Ziel:** Gestalt CMS Entwicklung & Fehlerbehebung

---

## 🎯 Aktuelle Priorität

> ⚠️ **Hinweis**: CSRF-Audit wurde durchgeführt. Prüfe `audits/current/csrf-error-handling-audit.md` für den aktuellen Status.

### CSRF + Error Handling
- Siehe Audit-Datei für Details
- Alle POST/PUT/DELETE Endpoints benötigen `Csrf::require()`
- Kritische Operationen in try-catch Blöcken

---

## 🔴 Kritische Probleme (13 gefunden)

Siehe `/workspace/audits/current/csrf-error-handling-audit.md` für Details.

**Zusammenfassung:**
- api/pages/create.php - CSRF + Error Handling
- api/pages/delete.php - CSRF + Error Handling
- api/pages/index.php - CSRF + Error Handling
- api/files/delete.php - CSRF + Error Handling
- api/files/upload.php - CSRF + Error Handling
- api/cache.php - CSRF + Error Handling
- api/collections/delete.php, duplicate.php, show.php
- api/plugins/install.php, marketplace.php, marketplace-show.php

---

## 🤖 LLM Models (LlamaCPP)

**Provider**: llamacpp  
**Base URL**: http://llamacpp.service/v1  
**Konfiguration**: /root/.pi/agent/models.json

### Geladen (1):
- `qwen3.6-35b-code` - 17.3 GB, 128k Kontext, 35.5B Parameter

### Entladen (21):
- **Gemma 4:** 12b, 26b, 31b, e4b (+ think Varianten)
- **GLM 4.7 Flash:** Standard, Code, Think
- **GPT-OSS:** 20b, 120b (+ think Varianten)
- **Qwen 3.6:** 27b, 35b (+ code, think, crack Varianten)

**Provider:** llamacpp  
**Base URL:** http://llamacpp.service/v1  
**Konfiguration:** /root/.pi/agent/models.json

### Geladen (1):
- `qwen3.6-35b-code` - 17.3 GB, 128k Kontext, 35.5B Parameter

### Entladen (21):
- **Gemma 4:** 12b, 26b, 31b, e4b (+ think Varianten)
- **GLM 4.7 Flash:** Standard, Code, Think
- **GPT-OSS:** 20b, 120b (+ think Varianten)
- **Qwen 3.6:** 27b, 35b (+ code, think, crack Varianten)

---

## 🌐 Translation UI

### Implementiert:
- ✅ 409 Error Handling: Bei existierender Translation zum Edit wechseln
- ✅ "Edit" Button in Translation-Matrix
- ✅ "Copy from Default" Button
- ✅ Übersetzungsfortschritt-Anzeige
- ✅ Missing Fields Indicator
- ✅ Default Entry im Store speichern

### Dateien:
- `panel/js/app.js` - Translation UI Logic
- `panel/css/admin.css` - Translation UI CSS
- `panel/js/store.js` - Default Entry Loading

### Implementiert:
- ✅ 409 Error Handling: Bei existierender Translation zum Edit wechseln
- ✅ "Edit" Button in Translation-Matrix
- ✅ "Copy from Default" Button
- ✅ Übersetzungsfortschritt-Anzeige
- ✅ Missing Fields Indicator
- ✅ Default Entry im Store speichern

### Dateien:
- `panel/js/app.js` - Translation UI Logic
- `panel/css/admin.css` - Translation UI CSS
- `panel/js/store.js` - Default Entry Loading

---

## 📁 Projektstruktur

Siehe AGENTS.md für vollständige Verzeichnisstruktur.

```
/workspace/
├── api/                    # API Endpoints (146 PHP files)
│   ├── entries/           # Entry CRUD
│   ├── pages/            # Page CRUD
│   ├── files/            # File Upload/Delete
│   ├── collections/      # Collection CRUD
│   ├── plugins/          # Plugin Management
│   └── update/           # Update System
├── core/                 # Core Logic
│   ├── entries/          # Entry Management
│   ├── pages/            # Page Management
│   ├── security/         # Auth, CSRF, Rate Limiter
│   └── cache/            # Cache System
├── panel/                # Admin Panel
│   ├── js/               # Frontend Logic (50 files)
│   └── css/              # Styles
├── content/              # Content Files
└── site/                 # Site Configuration
```

---

## 🔧 Git Workflow

**Branch:** `main-development`  
**Remote:** `origin` → `http://LAN-HOST:3022/daniel/gestalt.git`

```bash
git add -A && git commit -m "<conventional-commit>"
git push origin main-development
```

---

## ⚠️ Wichtige Erinnerungen

1. **CSRF Protection:** Alle POST/PUT/DELETE Endpoints müssen `Csrf::require()` haben
2. **Error Handling:** Alle kritischen Operationen in try-catch Blöcke
3. **Rate Limiting:** API Endpoints sollten Rate Limiting haben
4. **Input Validation:** Alle POST Endpoints sollten Validation haben
5. **Cache Invalidation:** Nach Updates muss Cache geleert werden

---

## 📚 Referenzen

- **CSRF Audit:** `/workspace/audits/current/csrf-error-handling-audit.md`
- **Pi Models:** `/root/.pi/agent/models.json`
- **Full Docs:** `AGENTS.md`

---

**Letzte Aktualisierung:** 2026-06-12  
**Status:** Bereinigt — Docker-Dateien entfernt, Referenzen aktualisiert
