# Agent Knowledge Base

**Active:** 2026-06-12  
**Goal:** Gestalt CMS Development & Bug Fixing

---

## 🎯 Current Priorities

> ⚠️ **Note**: CSRF audit has been completed. Check `audits/current/csrf-error-handling-audit.md` for the current status.

### CSRF + Error Handling
- See audit file for details
- All POST/PUT/DELETE endpoints require `Csrf::require()`
- Critical operations in try-catch blocks

---

## 🔴 Critical Issues (13 found)

See `/workspace/audits/current/csrf-error-handling-audit.md` for details.

**Summary:**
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

**Provider:** llamacpp  
**Base URL:** http://llamacpp.service/v1  
**Configuration:** /root/.pi/agent/models.json

### Loaded (1):
- `qwen3.6-35b-code` - 17.3 GB, 128k context, 35.5B parameters

### Unloaded (21):
- **Gemma 4:** 12b, 26b, 31b, e4b (+ think variants)
- **GLM 4.7 Flash:** Standard, Code, Think
- **GPT-OSS:** 20b, 120b (+ think variants)
- **Qwen 3.6:** 27b, 35b (+ code, think, crack variants)

---

## 🌐 Translation UI

### Implemented:
- ✅ 409 Error Handling: Switch to edit when translation already exists
- ✅ "Edit" button in translation matrix
- ✅ "Copy from Default" button
- ✅ Translation progress indicator
- ✅ Missing Fields indicator
- ✅ Default entry saved in store

### Files:
- `panel/js/app.js` - Translation UI Logic
- `panel/css/admin.css` - Translation UI CSS
- `panel/js/store.js` - Default Entry Loading

---

## 📁 Project Structure

See AGENTS.md for the full directory structure.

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
**Remote:** `origin` → use git credential helper or `.env` (`GIT_REMOTE_TOKEN`)

```bash
git add -A && git commit -m "<conventional-commit>"
git push origin main-development
```

---

## ⚠️ Important Reminders

1. **CSRF Protection:** All POST/PUT/DELETE endpoints must have `Csrf::require()`
2. **Error Handling:** All critical operations in try-catch blocks
3. **Rate Limiting:** API endpoints should have rate limiting
4. **Input Validation:** All POST endpoints should have validation
5. **Cache Invalidation:** Cache must be cleared after updates

---

## 📚 References

- **CSRF Audit:** `/workspace/audits/current/csrf-error-handling-audit.md`
- **Troubleshooting:** `docs/troubleshooting.md`
- **Pi Models:** `/root/.pi/agent/models.json`
- **Full Docs:** `AGENTS.md`

---

**Last Updated:** 2026-06-12  
**Status:** Cleaned up — Docker files removed, references updated
