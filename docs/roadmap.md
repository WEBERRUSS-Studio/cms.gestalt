# gestalt CMS — Roadmap

> Stand: 2026-07-10 | Basis: Codebase-Analyse, Audit-Report, cms-insights-Plan, Feature-Brainstorming, **QA-Critical-Review (2026-07-10)**

---

## Aktueller Stand (v1.1.0 — released)

Was bereits läuft:
- Flat-file CMS, PHP 8.1+, REST API, SPA-Panel (Vanilla JS)
- Authentifizierung, Rollen, Session-Sicherheit (alle 9 Audit-Issues behoben)
- Mehrsprachigkeit (i18n) — Pages & Entries, Locale-Detection, Übersetzungs-Workflow
- Blueprint-driven Page Sections — Felder in `_config.yml` definieren Panel-Formulare
- Plugin-System — Marketplace, Rating, A/B-Aktivierung
- File Manager — Upload, Ordner, Thumbnails, SVG-Sanitization
- Revisions / Soft-Delete (Trash)
- Dark/Light Theme, Mobile-Layout
- ETag-Unterstützung in API-Responses

---

## v1.2 — Produktionsreife

> **QA-Review Urteil: 6.5/10** — Struktur solide, aber Testabdeckung und inkonsistente Utility-Nutzung verhindern Release.

Fokus: Lücken schließen, die vor einem öffentlichen Release kritisch sind.

**QA-Review Prioritäten (ergänzt 2026-07-10):**
1. Test-Infrastruktur + Core-Tests (Auth, Sanitizer, Csrf, Validator, Entry)
2. Password-Hashing auf ARGON2ID
3. Atomic File Writes konsequent anwenden
4. Session-Regeneration nach Password-Change
5. XSS-Sicherstellung bei `Str::markdown()`
6. CSP Nonces statt `'unsafe-inline'`
7. Rate-Limiter Logging bei Lock-Failure

### Security & Stabilität
| Priorität | Aufgabe | Datei / Kontext |
|-----------|---------|-----------------|
| 🔴 Hoch | **Test-Infrastruktur aufbauen** — PHPUnit + Jest als CI-Gate | `tests/`, `jest.config.js` |
| 🔴 Hoch | **Password-Hashing auf ARGON2ID umstellen** — `PASSWORD_ARGON2ID` statt `PASSWORD_BCRYPT` | `core/security/auth.php` |
| 🔴 Hoch | **Atomic File Writes** — `atomicFilePutContents()` überall verwenden (config.php, `changePassword()`) | `api/users/create.php`, `core/security/auth.php` |
| 🔴 Hoch | **Session-Regeneration nach Password-Change** — Session-Hijacking verhindern | `core/security/auth.php` |
| 🔴 Hoch | **XSS-Sicherstellung bei `Str::markdown()`** — Output auf korrektes Escaping prüfen | `core/utils/str.php`, `site/snippets/blocks.php` |
| 🔴 Hoch | **Core-Tests schreiben** — Auth, Sanitizer, Csrf, Validator, Entry CRUD (alle ungetestet) | `tests/core/` |
| 🟠 Mittel | CSP Nonces statt `'unsafe-inline'` — Inline-Skripte im Panel härten | `panel/index.php`, `core/security/headers.php` |
| 🟠 Mittel | CSRF-Token-Regeneration bei Multi-Tab-Nutzung stabilisieren | `core/security/csrf.php` |
| 🟠 Mittel | Rate-Limiter Logging bei Lock-Failure — silent fail-open dokumentieren/addieren | `core/security/ratelimiter.php` |
| 🟠 Mittel | HTMLPurifier vollständig für HTML-Felder aktivieren (statt `strip_tags`) | `core/security/sanitizer.php` |
| 🟠 Mittel | `Content-Type: application/json` auf allen JSON-Responses sicherstellen | `core/helpers/json-response.php` |
| 🟡 Niedrig | Plugin-Sandbox: `disable_functions` Empfehlung in Dokumentation | `core/plugins/plugin-manager.php` |
| 🟡 Niedrig | N+1-Query-Problem in Templates lösen | `site/templates/*.php` |
| 🟡 Niedrig | Input-Validierung für `entryId` in API-Endpunkten standardisieren | `api/entries/*.php` |

### Testing
| Priorität | Aufgabe | Ziel |
|-----------|---------|------|
| 🔴 Kritisch | **PHPUnit-Infrastruktur aufsetzen** — aktuell: 1 Testklasse (RequestTest) bei ~8.000 PHP-Zeilen | Basis |
| 🔴 Kritisch | **Auth-Tests** — `attempt()`, `changePassword()`, `needsPasswordChange()`, Session-Regeneration | ~30 Tests |
| 🔴 Kritisch | **Sanitizer-Tests** — `html()`, `sanitizeSvg()`, `markdown()` Output | ~25 Tests |
| 🔴 Kritisch | **Csrf-Tests** — `token()`, `validate()`, Rotation, Multi-Tab | ~15 Tests |
| 🔴 Kritisch | **Validator-Tests** — Alle Regel-Typen (email, url, min, max, in, required, etc.) | ~30 Tests |
| 🔴 Kritisch | **Entry-CRUD-Tests** — `save()`, `delete()`, `getFilePath()`, Cache-Invalidation | ~20 Tests |
| 🔴 Kritisch | **Frontend JS-Tests** — `store.js`, `api.js`, `router.js` mit Jest | ~40 Tests |
| 🟠 Hoch | **Integration-Tests** — API-Endpunkte (Happy Path + Auth-Fehler) | ~50 Tests |
| 🟠 Hoch | **Updater-Tests** — SHA-256-Verifikation, Backup/Rollback, SSRF-Schutz | ~20 Tests |
| 🟡 Mittel | **E2E-Tests** — Panel-Workflow (Login → Entry erstellen → veröffentlichen) | ~10 Tests |
| 🟡 Mittel | **CI-Gate** — 70% Abdeckung v1.2, 80% v1.3 | `github/workflows/` |

### UX & Vollständigkeit
| Aufgabe | Status |
|---------|--------|
| `api/users/change-password.php` fertigstellen | In Arbeit (untracked) |
| Client-seitige Formular-Validierung im Panel | Bisher nur server-seitig |
| Audit-Log für alle Write-Operationen | Logging-Klasse vorhanden, lückenhaft |
| **Dashboard** — Startseite mit letzten Änderungen, Entwurfs-Zähler, Systemstatus | Fehlt komplett |
| **Login-Protokoll** — wer hat sich wann von welcher IP eingeloggt, fehlgeschlagene Versuche | Fehlt komplett |
| **Environment-Flag** — `APP_ENV=production` blendet Debug-Infos aus, aktiviert aggressiveres Caching | Fehlt komplett |
| **Daten-Export** — Content als ZIP aus dem Panel herunterladen (Backup-Funktion) | Fehlt komplett |
| **JavaScript-Event-Delegation** — Inline `onclick` durch delegation ersetzen (app.js) | QA-Review Find #11 |

---

## v1.3 — Developer Platform

> **Voraussetzung:** v1.2 Testing-Baseline erreicht (70% Abdeckung, alle P0 behoben).

Fokus: Plugin-Ökosystem, Extensibility und Developer Experience.

### Phase 1: Foundational (cms-insights Tasks 1–7)

| Task | Aufgabe | Mehrwert |
|------|---------|----------|
| 1 | **Field Type Registry** — Plugins können eigene Feldtypen registrieren | Extensibility |
| 2 | **Global Field Group Registry** — SEO-Felder, Author-Felder etc. wiederverwendbar | DRY in Blueprints |
| 3 | **Conditional Field Visibility** — Felder anzeigen/verstecken per `if:`-Bedingung | Bessere UX in komplexen Formularen |
| 4 | **Events/Hooks Formalisierung** — `before`/`after`/`filter` + `HookNames`-Konstanten | Plugin-Integration |
| 5 | **Field-Level Language Fallback** — Felder aus Default-Locale wenn Übersetzung fehlt | Mehrsprachige Sites |
| 6 | **Unified Locale Detection API** — eine einzige Detektions-Kette überall | Konsistenz |
| 7 | **Translation Status API** — welche Entries fehlen in welcher Sprache | Redakteur-Workflow |

### Developer Tools
| Aufgabe | Mehrwert |
|---------|----------|
| **CLI Tool** — `gestalt init`, `gestalt make:collection`, `gestalt make:plugin` | Scaffolding ohne Panel, passt zur Zero-Config-Philosophie |
| **Webhooks** — URL registrieren die bei `entry.save`, `entry.delete` etc. gefeuert wird | Integrationen mit externen Services; baut auf Events/Hooks aus Task 4 auf |
| **API-Tokens** — stateless API-Keys neben Session-Auth | Ermöglicht CI/CD und externe Tools ohne Browser-Session |
| **Blueprint-Dokumentation auto-generieren** — aus `_config.yml` eine Markdown-Doku erzeugen | Gut für Teams und Onboarding |
| **Content-Migration Import** — Import-Scripts für WordPress, Contentful (JSON/XML) | Senkt Migrations-Hürde für neue Nutzer massiv |

### Plugin-Ökosystem
| Aufgabe | Mehrwert |
|---------|----------|
| **Plugin Generator im Panel** — "Neues Plugin erstellen" generiert Dateistruktur | Senkt Einstiegshürde für Plugin-Entwickler |
| **Plugin-Abhängigkeiten** — Plugin A kann Plugin B als Requirement deklarieren, Auto-Install | Dependency-Management |
| **Plugin-Einstellungen-UI** — Plugins registrieren eigene Settings-Seiten im Panel | Konfiguration ohne direkt in `config.php` zu tippen |
| **Theme-System als Plugin** — CSS/Templates als installierbares Paket im Marketplace | Öffnet zweites Ecosystem neben Plugins |

---

## v1.4 — Content Power

> **Voraussetzung:** v1.3 Plugin-Ökosystem stabil + 80% Testabdeckung.

Fokus: Redaktions-Workflow, mächtige Feldtypen und Performance.

### Phase 2: Advanced (cms-insights Tasks 8–13)

| Task | Aufgabe | Mehrwert |
|------|---------|----------|
| 8 | **Unified Query Language** — `EntryList::where()->orderBy()->paginate()` | Komplexe Abfragen in Templates |
| 9 | **Plugin Hook Registration via Events** — Hooks in `plugin.json` deklarieren | Zero-PHP-Plugin-Authoring |
| 10 | **Plugin Version Constraint Resolver** | Dependency-Konflikte verhindern |
| 11 | **Lazy-Loading für große Collections** | Performance bei 1000+ Entries |
| 12 | **Security Headers Enhancement** — Permissions-Policy, CORP/COEP | Härtung |

### Redakteur-Workflow
| Aufgabe | Mehrwert |
|---------|----------|
| **Draft / Published Status** — `status: draft\|published` im Frontmatter, Entries ohne Veröffentlichung speicherbar | Grundlage für jeden Redaktions-Workflow |
| **Scheduled Publishing** — Veröffentlichungsdatum setzen, Cron-Job oder API-Aufruf aktiviert Entry | Zeitgesteuerte Inhalte |
| **Live Preview** — Panel öffnet Frontend-URL im geteilten Fenster, aktualisiert beim Speichern | Kein Build-Step nötig, PHP rendert direkt |
| **Inhalts-Locks** — Redakteur A editiert Entry → Redakteur B sieht Warnung; als `.lock`-Datei implementierbar | Verhindert gleichzeitiges Überschreiben |
| **Inhalts-Duplikation mit Übersetzungs-Workflow** — Entry duplizieren, Original links / Übersetzung rechts | Macht i18n-Arbeit dramatisch schneller |
| **Übersetzungen löschen** — einzelne Übersetzungen pro Entry und Sprache entfernen (z.B. wenn Content nicht mehr benötigt wird) | Redakteure können veraltete oder falsche Übersetzungen bereinigen |
| **Entry-Templates / Vorlagen** — "Neuer Artikel basierend auf Vorlage X" mit vordefinierten Inhalten | Gut für wiederkehrende Content-Formate |
| **Sortierbare Entries per Drag & Drop** — manuelle Reihenfolge als `_order` im Frontmatter | Fehlt bei vielen Flat-file-CMS |
| **2FA für Admin-Accounts** | Sicherheit für sensitive Accounts |
| **Bulk-Operationen** — mehrere Entries gleichzeitig veröffentlichen/löschen/übersetzen | Zeitersparnis bei vielen Entries |
| **Erweiterte Suchfilter** — nach Feld, Datum, Autor, Status | Schnelleres Finden in großen Collections |
| **Autor auf Seiten und Entries** — Author-Feld wird auf Pages und Collection-Entries angezeigt (z.B. im List-Overlay und Detail-View) | Transparenz wer Content erstellt hat |
| **Revisions mit Autorenschaft** — in der Versionshistorie wird angezeigt wer welche Änderung vorgenommen hat | Nachvollziehbarkeit bei Review und Audit |

### Neue Feldtypen
| Feldtyp | Beschreibung |
|---------|-------------|
| **Relationship** — Feld verweist auf andere Entries (z.B. Autor → Team-Collection) | Erschließt komplexe Site-Strukturen ohne DB |
| **Repeater** — Gruppe von Feldern die beliebig oft wiederholt wird (z.B. mehrere Ansprechpartner) | Mächtigster neuer Feldtyp |
| **Table** — Strukturierte Tabellen-Daten direkt im Panel, als YAML im Frontmatter gespeichert | Strukturierte Daten ohne eigene Collection |
| **Berechnete Felder (Read-only)** — Wert ergibt sich aus anderen Feldern (z.B. Lesezeit aus Wortanzahl) | Wird bei Save berechnet, nie live |
| **Feld-Validierung mit Custom Messages** — Custom-Fehlermeldungen pro Feld in der Blueprint-Konfiguration | Bessere UX bei Validierungsfehlern |

### Panel UX
| Aufgabe | Mehrwert |
|---------|----------|
| **Focal Point für Bilder** — Klick definiert Bildmittelpunkt für Thumbnails | Kleines Feature, großer UX-Gewinn |
| **Keyboard Shortcuts** — `Cmd+S` speichern, `Cmd+Enter` veröffentlichen, `Esc` schließen | Produktivität für viel-tippende Redakteure |
| **Mediathek-Verbesserungen** — Tags, Bulk-Upload, Verwendungsnachweis (wo wird Bild genutzt?) | Überblick bei vielen Dateien |

### Infrastruktur & Output
| Aufgabe | Mehrwert |
|---------|----------|
| **RSS / JSON Feed Auto-Generierung** — Collection erzeugt Feed per Blueprint-Flag `feed: true` | `/feed/news.rss` ohne eigenes Template |
| **Image Optimization Pipeline** — WebP-Konvertierung und Lazy-Resize beim Upload | Bessere Core Web Vitals |
| **IP-Allowlist für Panel** — Admin-Panel nur für bestimmte IP-Ranges, konfigurierbar aus Panel | Hardening für Agenturen und Teams |
| **Content Security Policy Wizard** — Panel-Interface zum Anpassen der CSP-Config | CSP ist da, aber hardcoded |

---

## v2.0 — Plattform (langfristig)

> **Voraussetzung:** Nachweisbare Nutzerzahlen, die Flat-File-Limits erreichen.

Nur wenn Nutzer- oder Content-Menge es erfordert:

| Bereich | Option |
|---------|--------|
| Datenbank | SQL-Migration als Drop-in (API-Schicht bleibt gleich) |
| Cache | APCu / Redis für Multi-Server-Setups |
| Suche | Meilisearch / Elasticsearch für große Content-Mengen |
| Concurrency | Advisory File Locking (`flock()`) vollständig implementieren |
| API | REST-Versionierung (`/api/v2/`) wenn Breaking Changes nötig |

---

## Was ist bewusst **kein** Ziel

- Headless CMS
- Multi-Tenancy
- Real-Time Collaboration
- Build-Step für das Panel

---

## Schnell-Übersicht

```
v1.1 ──── v1.2 ──────────────────── v1.3 ──────────────────── v1.4 ──────────────────────── v2.0
(jetzt)  (Produktionsreife)       (Dev Platform)             (Content Power)              (Skala)
          ┌─────────────────┐     ┌─────────────────┐       ┌─────────────────┐        ┌──────────────┐
          │ 🔴 Test-Infra   │     │ Field Registry  │       │ Draft/Publish   │        │ DB opt.,     │
          │ 🔴 ARGON2ID     │     │ Events/Hooks    │       │ Relationship    │        │ Redis,       │
          │ 🔴 Atomic Writes│     │ CLI, Webhooks   │       │ Repeater        │        │ Search       │
          │ 🔴 Session Reg. │     │ API-Tokens      │       │ Scheduled       │        │              │
          │ 🔴 XSS Fix      │     │ Plugin-DX       │       │ Live Preview    │        │              │
          │ 🟠 CSP Nonces   │     │ i18n Phase 1    │       │ Image Opt.,     │        │              │
          │ 🟠 Rate-Limit   │     │                 │       │ Feeds, Drag&Drop│        │              │
          │ Logging         │     │                 │       │ Übersetzungen   │        │              │
          │                 │     │                 │       │ Autor/Revisions │        │              │
          ├─────────────────┤     ├─────────────────┤       ├─────────────────┤        ├──────────────┤
          │ Dashboard       │     │                 │       │ Bulk Ops, 2FA   │        │              │
          │ Login-Protokoll │     │                 │       │ Erweiterte      │        │              │
          │ Daten-Export    │     │                 │       │ Suchfilter      │        │              │
          │ Error Handling  │     │                 │       │                 │        │              │
          └─────────────────┘     └─────────────────┘       └─────────────────┘        └──────────────┘
```

---

## QA-Review Zusammenfassung (2026-07-10)

| Kategorie | Bewertung | Hauptproblem |
|---|---:|---|
| Sicherheit | 7/10 | Solide Grundlagen, ARGON2ID und CSP-Nonces fehlen |
| Code-Qualität | 6/10 | Gut strukturiert, aber inkonsistente Utility-Nutzung |
| Architektur | 7/10 | Klar getrennt, aber zu viel Duplikation |
| **Testabdeckung** | **2/10** | **Nur 1 Testklasse bei ~8.000 PHP-Zeilen** |
| Frontend | 6/10 | Funktionell, aber Inline-Handler und keine JS-Tests |
| Performance | 6/10 | Cache vorhanden, aber N+1-Abfragen in Templates |
