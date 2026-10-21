# v1.features — Feature-basierte Long Tasks

> **Basiert auf:** `.agents/features/` Dokumentation (18 Features)
> **Erstellt:** 2026-06-23 | **Ziel:** Robuster, modularer, getesteter — iterativ aus den Feature-Docs
> **Workflow:** Jeder Long Task = ein Feature → mehrere Subtasks → Definition of Done → Nächster
> **Stand 2026-09-10:** Alle 18 Features im Code (Spot-Check verifiziert) — verbleibende Qualitätslücken laufen in [v1.2](../v1.2/README.md) / [v1.3](../v1.3/README.md)

---

## Feature-Task-Index

| # | Feature | Priorität | Geschätzt | Feature-Doc | Status |
| --- | --------- | ----------- | ----------- | ------------- | -------- |
| 01 | **Authentifizierung & Sicherheit** | 🔴 Hoch | 4 Tage | [auth-security.md](../../features/auth-security.md) | ✅ Built |
| 02 | **Content Pages** | 🟠 Mittel | 2 Tage | [content-pages.md](../../features/content-pages.md) | ✅ Built |
| 03 | **Collections & Entries** | 🔴 Hoch | 5 Tage | [collections-entries.md](../../features/collections-entries.md) | ✅ Built |
| 04 | **Admin Panel SPA** | 🔴 Hoch | 8 Tage | [admin-panel.md](../../features/admin-panel.md) | ✅ Built |
| 05 | **Plugin-System** | 🟠 Mittel | 4 Tage | [plugin-system.md](../../features/plugin-system.md) | ✅ Built |
| 06 | **i18n / Übersetzungen** | 🟠 Mittel | 3 Tage | [i18n-translation.md](../../features/i18n-translation.md) | ✅ Built |
| 07 | **File Manager** | 🟠 Mittel | 2 Tage | [file-manager.md](../../features/file-manager.md) | ✅ Built |
| 08 | **Revisions & Versioning** | 🟠 Mittel | 2 Tage | [revisions.md](../../features/revisions.md) | ✅ Built |
| 09 | **Trash / Soft Delete** | 🟡 Niedrig | 1 Tag | [trash.md](../../features/trash.md) | ✅ Built |
| 10 | **Cache-System** | 🟡 Niedrig | 1 Tag | [cache.md](../../features/cache.md) | ✅ Built |
| 11 | **Self-Update** | 🟡 Niedrig | 2 Tage | [self-update.md](../../features/self-update.md) | ✅ Built |
| 12 | **Template Engine & Frontend** | 🟠 Mittel | 2 Tage | [template-frontend.md](../../features/template-frontend.md) | ✅ Built |
| 13 | **User Management** | 🟠 Mittel | 2 Tage | [user-management.md](../../features/user-management.md) | ✅ Built |
| 14 | **Events & Hooks** | 🟠 Mittel | 2 Tage | [events-hooks.md](../../features/events-hooks.md) | ✅ Built |
| 15 | **REST API Infrastructure** | 🟠 Mittel | 2 Tage | [rest-api.md](../../features/rest-api.md) | ✅ Built |
| 16 | **Block Editor** | 🟡 Niedrig | 3 Tage | [block-editor.md](../../features/block-editor.md) | ✅ Built |
| 17 | **Dashboard & Activity Log** | 🟡 Niedrig | 2 Tage | [dashboard-activity.md](../../features/dashboard-activity.md) | ✅ Built |
| 18 | **Blueprint-System** | 🔴 Hoch | 4 Tage | [blueprints.md](../../features/blueprints.md) | ✅ Built |

---

## Nutzung

Jede Task-Datei ist ein vollständiger **Long Task** — kann einzeln oder als Kette in `pi_long_task` ausgeführt werden:

```bash
# Einzelner Task
cat .agents/tasks/v1.features/01-auth-security.md | pi_long_task

# Alle Tasks nacheinander
for f in tasks/v1.features/*.md; do cat "$f" | pi_long_task; done
```

**Fortschritt pro Feature** in der Tabelle oben aktualisieren nach Abschluss.

---

## Task-Format

Jeder Long Task folgt diesem Schema:

```markdown
# Long Task: <Feature-Name>

## Ziel
Kurzbeschreibung was erreicht werden soll.

## Ausgangslage
- Feature-Doc: features/<name>.md
- Key Files: ...
- Offene Punkte aus der Doc

## Subtasks
- [ ] 1. ...
- [ ] 2. ...
- [ ] N. ...

## Definition of Done
- [ ] Alle Subtasks erledigt
- [ ] Tests geschrieben und grün
- [ ] Feature-Doc aktualisiert (Haken in Checkliste)
- [ ] Keine Regressionen in verwandten Features
```
