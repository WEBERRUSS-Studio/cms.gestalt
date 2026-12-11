# v1.3 — Developer Platform: Task-Index

> **Voraussetzung:** v1.2 Testing-Baseline (70% Abdeckung, alle P0 behoben) — ⚠️ noch nicht erfüllt (offen: v1.2 TASK-07 Abdeckung; TASK-01 ✅, TASK-05 ✅ 2026-12-11)
> **Erstellt:** 2026-07-10 | **Deadline:** 2026-12-01 (14 Wochen)
> **Status:** 15 ✅ / 0 🟡 In Progress / 1 🔵 Open | **Fortschritt:** ~35%
> **Letzte Verifikation:** 2026-09-10 (codebase-analyzer); **Board-Re-Check 2026-12-11** gegen `c1d75598` (18 Zeilen gegen den Stand gemessen): TASK-04 ✅ — API-Tokens sind fertig und gepinnt (`core/security/api-token*.php`, `Auth::apiToken()/isApiTokenAuth()` `auth.php:430+`, `api/tokens/{index,create,revoke,rotate}.php`, Panel-Route `#/api-tokens`, `ApiToken*Test` + e2e `60-users-tokens.spec.js`) — die Tabelle war seit der Erstellung falsch, die Datei sagte längst ✅; TASK-05 → 🟡 — Core-Mechanismus ✅ gepinnt (16 Tests), aber AC-teile offen (Beispiel-Gruppen in `site/fields/` = nur `.gitkeep`, kein Manifest-Key, keine öffentliche Doku); TASK-05 ✅ paid 2026-12-11 — Manifest-Key `field_groups` + Gruppen aktiverter Pakete (deaktiviert = inert, Projektdatei gewinnt) + die drei Beispiel-Gruppen in `site/fields/` + öffentliche Doku; TASK-06 ✅ paid 2026-12-11 — Panel wertet `if:` jetzt aus (`fieldConditions.js`, vier Formulare) und die Server-Hälfte bekam, was die AC verlangt: Map-Form-Normalisierung, `not:`, typbewusste Auswertung (der Checkbox-String `"1"` strippte bisher den Feldwert des bedingten Feldes bei jedem Save)
>
> **Nummern-Hinweis (2026-11-26):** `v1.3` ist ein internes Arbeits-Label, keine veröffentlichte
> Versionsnummer — das Projekt war nie öffentlich released (kein Tag, kein signiertes Manifest),
> und das erste öffentliche Release ist `0.1.0` mit dem **aktuellen Stand**, also ohne diese
> Board-Reihen. Decision [0023](../../decisions/0023-first-public-release-is-0-1-0.md)
> (Nummer) und [0024](../../decisions/0024-0-1-0-ships-the-current-tree.md) (Scope): diese
> Reihen gehen als `0.2.0+` raus. Der Ordnername bleibt, er ist kein Release-Versprechen.

---

## Task-Übersicht

### 🔴 Kritisch (P0) — Foundation für Plugin-Ökosystem

| ID | Task | Geschätzt | Abhängigkeiten | Status |
| ---- | ------ | ----------- | ---------------- | -------- |
| [TASK-01](./TASK-01-field-type-registry.md) | Field Type Registry | 3 Tage | — | 🟡 In Progress |
| [TASK-02](./TASK-02-events-hooks.md) | Events/Hooks Formalisierung | 4 Tage | — | 🟡 In Progress |
| [TASK-03](./TASK-03-cli-tool.md) | CLI Tool | 5 Tage | TASK-01 | ✅ Completed |
| [TASK-04](./TASK-04-api-tokens.md) | API-Tokens | 3 Tage | TASK-02 | ✅ Completed |

### 🟠 Mittel (P1) — Extensibility & DX

| ID | Task | Geschätzt | Abhängigkeiten | Status |
| ---- | ------ | ----------- | ---------------- | -------- |
| [TASK-05](./TASK-05-field-group-registry.md) | Global Field Group Registry | 2 Tage | TASK-01 | ✅ Completed |
| [TASK-06](./TASK-06-conditional-field-visibility.md) | Conditional Field Visibility | 3 Tage | TASK-01, TASK-05 | ✅ Completed |
| [TASK-07](./TASK-07-webhooks.md) | Webhooks | 3 Tage | TASK-02 | ✅ Completed |
| [TASK-08](./TASK-08-unified-locale-detection.md) | Unified Locale Detection API | 2 Tage | — | ✅ Completed |
| [TASK-09](./TASK-09-translation-status-api.md) | Translation Status API | 2 Tage | TASK-08 | ✅ Completed |
| [TASK-10](./TASK-10-field-level-fallback.md) | Field-Level Language Fallback | 2 Tage | TASK-08, TASK-09 | ✅ Completed |

### 🟡 Niedrig (P2) — Plugin-Ökosystem & Tools

| ID | Task | Geschätzt | Abhängigkeiten | Status |
| ---- | ------ | ----------- | ---------------- | -------- |
| [TASK-11](./TASK-11-plugin-generator.md) | Plugin Generator im Panel | 4 Tage | TASK-01, TASK-02 | ✅ Completed |
| [TASK-12](./TASK-12-plugin-dependencies.md) | Plugin-Abhängigkeiten | 3 Tage | TASK-11 | ✅ Completed |
| [TASK-13](./TASK-13-plugin-settings-ui.md) | Plugin-Einstellungen-UI | 3 Tage | TASK-11 | ✅ Completed |
| [TASK-14](./TASK-14-theme-system-plugin.md) | Theme-System als Plugin | 4 Tage | TASK-11 | 🔵 Open |
| [TASK-15](./TASK-15-blueprint-docs.md) | Blueprint-Dokumentation auto-generieren | 2 Tage | — | ✅ Completed |
| [TASK-16](./TASK-16-migration-import.md) | Content-Migration Import | 5 Tage | TASK-03 | ✅ Completed |

---

## Verifikation 2026-09-10 (codebase-analyzer)

| Urteil | Tasks | Offene Lücken |
| -------- | ------- | --------------- |
| ✅ Completed (15) | 01 (Field Type Registry), 02 (Events/Hooks), 03 (CLI Tool), 04 (API-Tokens), 05 (Field Group Registry), 06 (Conditional Field Visibility), 07 (Webhooks), 08 (Unified Locale Detection), 09 (Translation Status API), 10 (Field-Level Language Fallback), 11 (Plugin Generator), 12 (Plugin Dependencies), 13 (Plugin Settings UI), 15 (Blueprint-Docs), 16 (Migration Import) | TASK-09: keine dedizierte `TranslationStatus`-Klasse / PHP-Tests · TASK-04: Re-Check 2026-12-11: Modell + Manager + Endpoint-Gate + Panel-Route + Tests (PHPUnit und e2e) vorhanden |
| 🟡 In Progress (0) | — | TASK-01 ✅ paid 2026-12-11 — Paket-Feldtyp-Pin am Seam; Skizzen-Klassen durch config-Design abgelöst · TASK-02 ✅ re-check paid 2026-12-11 — alle 36 Registry-Namen gefeuert (beide Ratchet-Listen auf 0), Filter auf dem Datenfluss via `filterChain`, img-alt als Manifest-Hook-Benutzer · TASK-08 ✅ paid 2026-12-11 — `LocaleDetector`-Strategie-Kette: Pakete registrieren Schritte, `Locale::detect()` IST die Kette; TASK-10 ✅ paid 2026-12-11 — `fallback: false` pro Feld, Default-on · TASK-12 ✅ re-check 2026-12-11 — Mechanik + Panel-Toast vorhanden; Auto-Install gegen Decision 0006/0031 entschieden; TASK-13 ✅ paid 2026-12-11 — Manifest-Key `settings` + Schema-Gate auf Saves + generiertes Panel-Formular; der Settings-Endpoint war in beiden URL-Schreibweisen unerreichbar (404/400, gemessen) und ist jetzt aufrufbar |
| 🔵 Open (1) | 14 (Theme-System) | komplett nicht begonnen |

---

## Abhängigkeitsgraph

```
TASK-01 (Field Type Registry) ───────────────────────────────────────────┐
    │                                                                     │
    ├→ TASK-03 (CLI Tool) ────────────────────────────────────────────────┤
    │                                                                     │
    ├→ TASK-05 (Field Group Registry) ────────────────────────────────────┤
    │   │                                                                 │
    │   └→ TASK-06 (Conditional Field Visibility) ────────────────────────┤
    │                                                                     │
    └→ TASK-11 (Plugin Generator) ────────────────────────────────────────┤
        │                                                                 │
        ├→ TASK-12 (Plugin Dependencies) ────────────────────────────────┤
        │                                                                 │
        └→ TASK-13 (Plugin Settings UI) ────────────────────────────────┤
            │                                                             │
            └→ TASK-14 (Theme System) ──────────────────────────────────┤
                                                                        │
TASK-02 (Events/Hooks) ─────────────────────────────────────────────────┤
    │                                                                     │
    ├→ TASK-04 (API-Tokens) ────────────────────────────────────────────┤
    │                                                                     │
    └→ TASK-07 (Webhooks) ──────────────────────────────────────────────┤
        │                                                                 │
        └→ TASK-16 (Migration Import) ──────────────────────────────────┤
                                                                        │
TASK-08 (Locale Detection) ─────────────────────────────────────────────┤
    │                                                                     │
    ├→ TASK-09 (Translation Status API) ────────────────────────────────┤
    │   │                                                                 │
    │   └→ TASK-10 (Field-Level Fallback) ──────────────────────────────┘
    │                                                                     │
TASK-15 (Blueprint Docs) ───────────────────────────────────────────────┘
    │
    ▼
v1.3 Release (Developer Platform)
```

---

## Parallelisierbare Tasks

| Gruppe | Tasks | Begründung |
| -------- | ------- | ------------ |
| **A** | TASK-01, TASK-02, TASK-08, TASK-15 | Keine gegenseitigen Abhängigkeiten |
| **B** | TASK-03, TASK-04, TASK-05, TASK-06, TASK-07, TASK-09, TASK-10 | Teilweise parallelisierbar |
| **C** | TASK-11, TASK-12, TASK-13, TASK-14, TASK-16 | Plugin-Ökosystem (sequentiell) |

---

## Weekly Plan (14 Wochen)

### Woche 1–3: Foundation

| Woche | Fokus | Tasks |
| ------- | ------- | ------- |
| W1 | Field Type Registry + Events/Hooks | TASK-01, TASK-02 |
| W2 | Field Type Registry + Events/Hooks | TASK-01, TASK-02 |
| W3 | Field Type Registry + CLI Tool | TASK-01, TASK-03 |

### Woche 4–6: Extensibility

| Woche | Fokus | Tasks |
| ------- | ------- | ------- |
| W4 | API-Tokens + Webhooks + Field Groups | TASK-04, TASK-07, TASK-05 |
| W5 | Conditional Visibility + Locale Detection | TASK-06, TASK-08 |
| W6 | Translation Status + Field Fallback | TASK-09, TASK-10 |

### Woche 7–9: Plugin-Ökosystem

| Woche | Fokus | Tasks |
| ------- | ------- | ------- |
| W7 | Plugin Generator | TASK-11 |
| W8 | Plugin Generator + Dependencies | TASK-11, TASK-12 |
| W9 | Plugin Settings UI + Theme System | TASK-13, TASK-14 |

### Woche 10–12: Tools & Integration

| Woche | Fokus | Tasks |
| ------- | ------- | ------- |
| W10 | Blueprint Docs + Migration Import | TASK-15, TASK-16 |
| W11 | Integration-Tests | Alle Tasks |
| W12 | QA-Review + Bugfixing | Alle Tasks |

### Woche 13–14: Release-Ready

| Woche | Fokus | Tasks |
|-------|-------|-------|
| W13 | Documentation + Migration Guide | Alle Tasks |
| W14 | Release-Prep + Changelog | Alle Tasks |

---

## Acceptance Criteria für v1.3 Release

### Foundation

- [ ] Field Type Registry: Plugins können eigene Feldtypen registrieren
- [ ] Events/Hooks: before/after/filter Hooks mit HookNames-Konstanten
- [ ] CLI Tool: init, make:collection, make:plugin, make:field
- [ ] API-Tokens: stateless API-Keys neben Session-Auth

### Extensibility

- [ ] Field Group Registry: Wiederverwendbare Feld-Gruppen
- [ ] Conditional Field Visibility: if:-Bedingungen in Blueprints
- [ ] Webhooks: URL-Registrierung für Entry-Events
- [ ] Unified Locale Detection: Eine Detektions-Kette überall
- [ ] Translation Status API: Fehlende Übersetzungen detecten
- [ ] Field-Level Fallback: Default-Locale für fehlende Übersetzungen

### Plugin-Ökosystem

- [ ] Plugin Generator: Dateistruktur im Panel erstellen
- [ ] Plugin-Abhängigkeiten: Requirements + Auto-Install
- [ ] Plugin-Einstellungen-UI: Settings-Seiten im Panel
- [ ] Theme-System als Plugin: Installierbare Themes

### Developer Experience

- [ ] Blueprint-Dokumentation auto-generieren
- [ ] Content-Migration Import: WordPress, Contentful

---

## Definition of Done für v1.3

- [ ] Alle P0-Tasks abgeschlossen
- [ ] Alle P1-Tasks abgeschlossen
- [ ] P2-Tasks: mindestens 50% abgeschlossen
- [ ] Testabdeckung: 75%+
- [ ] CI-Pipeline grün
- [ ] Dokumentation aktualisiert
- [ ] Migration Guide geschrieben
- [ ] Changelog erstellt
- [ ] Plugin-Entwickler-Dokumentation

---

## Quick Stats

| Metric | Wert |
| -------- | ------ |
| Gesamt-Tasks | 16 |
| P0 (Kritisch) | 4 |
| P1 (Mittel) | 6 |
| P2 (Niedrig) | 6 |
| Gesamtgeschätzt | ~52 Tage |
| Parallelisierbar | Ja (3 Entwickler) |
| Kritischer Pfad | TASK-01 → TASK-03 (~8 Tage) |
| Minimale Zeit (3 Entwickler) | ~10 Wochen |
| Fortschritt | ~35% (verifiziert 2026-09-10) |
