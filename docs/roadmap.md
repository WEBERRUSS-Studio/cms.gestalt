# gestalt CMS — Roadmap

> Stand: 2026-06-16 | Basis: Codebase-Analyse, Audit-Report, cms-insights-Plan, Feature-Brainstorming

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

Fokus: Lücken schließen, die vor einem öffentlichen Release kritisch sind.

### Security & Stabilität
| Priorität | Aufgabe | Datei / Kontext |
|-----------|---------|-----------------|
| 🔴 Hoch | Rate Limiting auf **alle** API-Endpunkte ausweiten | `api/*/index.php`, `api/search.php` etc. |
| 🔴 Hoch | Error Information Disclosure beheben — kein Stack-Trace in Produktion | `api/bootstrap.php`, Error-Handler |
| 🟠 Mittel | `Content-Type: application/json` auf allen JSON-Responses sicherstellen | `core/helpers/json-response.php` |
| 🟠 Mittel | CSRF-Token-Regeneration bei Multi-Tab-Nutzung stabilisieren | `core/security/csrf.php` |
| 🟠 Mittel | HTMLPurifier vollständig für HTML-Felder aktivieren (statt `strip_tags`) | `core/security/sanitizer.php` |
| 🟡 Niedrig | N+1-Query-Problem in Templates lösen | `site/templates/*.php` |

### Testing
| Priorität | Aufgabe |
|-----------|---------|
| 🔴 Hoch | Tests für alle Security-kritischen Module (`auth.php`, `csrf.php`, `sanitizer.php`) |
| 🟠 Mittel | Integration-Tests für alle API-Endpunkte (Happy Path + Auth-Fehler) |
| 🟡 Niedrig | 80% Abdeckung als CI-Gate setzen |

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

---

## v1.3 — Developer Platform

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
v1.1 ──── v1.2 ─────────────── v1.3 ──────────────── v1.4 ───────────────────── v2.0
(jetzt)  (Produktionsreife)  (Dev Platform)         (Content Power)           (Skala)
          Security, Tests,    Field Registry,        Draft/Publish, Preview,   DB opt.,
          Rate Limiting,      Events/Hooks,          Relationship Fields,      Redis,
          Dashboard,          CLI, Webhooks,         Repeater, Scheduled,      Search
          Error Handling,     API-Tokens,            Live Preview,
          Login-Protokoll,    Plugin-DX,             Image Opt., Feeds,
          Daten-Export        i18n Phase 1           Drag & Drop,
                                                    Übersetzungen löschen,
                                                    Autor-Anzeige, Revisions-Autoren
```
