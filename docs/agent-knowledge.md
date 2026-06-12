# Agent Knowledge Base

**Aktiv:** 2026-06-11  
**Ziel:** Gestalt CMS Entwicklung & Fehlerbehebung

---

## 🎯 Aktuelle Priorität

### Week 1 (Sofort):
1. api/pages/create.php - CSRF + Error Handling
2. api/pages/delete.php - CSRF + Error Handling
3. api/pages/index.php - CSRF + Error Handling
4. api/files/delete.php - CSRF + Error Handling
5. api/files/upload.php - CSRF + Error Handling
6. api/cache.php - CSRF + Error Handling

### Week 2:
7. api/collections/*.php - CSRF + Error Handling
8. api/plugins/*.php - CSRF + Error Handling
9. core/update/updater.php - Cache Invalidation

### Week 3:
10. Rate Limiting Standardisierung
11. Input Validation Hinzufügen
12. Logging Best Practices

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

## 🤖 LlamaCPP Models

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

## 🌐 Translation UI Verbesserungen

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
**Commands:**
```bash
git add -A
git commit -m "feat: <message>"
git push origin main-development
```

---

## 📝 Commit Message Convention

```
feat: <description>
fix: <description>
refactor: <description>
test: <description>
docs: <description>
```

---

## ⚠️ Wichtige Erinnerungen

1. **CSRF Protection:** Alle POST/PUT/DELETE Endpoints müssen `Csrf::require()` haben
2. **Error Handling:** Alle kritischen Operationen müssen in try-catch Blöcke
3. **Rate Limiting:** API Endpoints sollten Rate Limiting haben
4. **Input Validation:** Alle POST Endpoints sollten Validation haben
5. **Cache Invalidation:** Nach Updates muss Cache geleert werden

---

## 📚 Referenzen

- **Vollständiges Audit:** `/workspace/audits/current/csrf-error-handling-audit.md`
- **Translation UI Plan:** `/workspace/plans/multilingual-ui-integration.md`
- **Codebase Rules:** `/workspace/.roo/rules/`
- **Pi Models:** `/root/.pi/agent/models.json`

---

**Letzte Aktualisierung:** 2026-06-11  
**Status:** Audit abgeschlossen, bereit zur Fehlerbehebung
