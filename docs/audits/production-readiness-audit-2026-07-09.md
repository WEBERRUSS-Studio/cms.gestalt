# Production-Readiness-Audit — gestalt CMS

**Datum:** 2026-07-09
**Kontext:** Solo-Projekt, vibecoded, kein Team. Dieses Audit ist bewusst ehrlich und
aus mehreren Rollen-Perspektiven geschrieben. Es bewertet den Stand auf Branch
`main-development` (HEAD `0791564`).

---

## Executive Summary

**Verdikt: Noch nicht production-ready — aber näher dran, als für ein vibecoded
Solo-Projekt zu erwarten wäre.**

Das Sicherheits-Fundament (Argon2id, CSRF-Token-Pool, Rate Limiting, Security
Headers, atomare Writes, Path-Validierung, solide Upload-Validierung inkl.
SVG-Sanitizing) ist ungewöhnlich gut. 959 PHPUnit-Tests existieren und laufen.

Was fehlt, ist nicht "mehr Features", sondern **Betriebsreife**: Es gibt
Debug-Artefakte im Webroot, Credentials in der Git-Historie, keinen CI-Lauf,
eine kaputte JS-Testsuite, kein Backup-Konzept für Content und eine
Deployment-Story, die nur auf Apache hält, was das README verspricht.

**Realistische Einordnung nach Einsatzszenario:**

| Szenario | Status |
|---|---|
| Eigene Site, Apache, du selbst als einziger Admin | 🟡 ~1–2 Wochen entfernt (P0-Liste) |
| Eigene Site auf nginx | 🔴 Blocker (siehe SEC-3) |
| Produkt, das Fremde installieren | 🔴 Mehrere Monate entfernt |

---

## Rolle 1: Security Engineer

### 🔴 SEC-1: Debug- und Test-Artefakte im Webroot (Kritisch)

- `api/debug-login.php` (untracked, aber im Dateisystem): gibt **ohne
  Authentifizierung** `password_verify`-Ergebnisse, Session-ID, Session-Status
  und CSRF-Pool-Infos als JSON zurück. Jeder Deployment-Sync (rsync, FTP-Upload
  des Ordners) nimmt die Datei mit.
- `test_auth.php`, `test_session.php`, `test-login.mjs` — **git-getrackt** und
  im Webroot. `test_auth.php` startet eine Session und leakt Konfigurationsdetails.
- `.phpunit.result.cache` und `test-results/` sind ebenfalls getrackt.

**Maßnahme:** Alle vier Dateien löschen, `git rm`, und ein Pre-Deploy-Check
(oder `.gitignore` + Deploy-Excludes), der `debug-*`, `test_*` im Root/api
verbietet. Aufwand: < 1 Stunde.

### 🔴 SEC-2: Credentials in Git-Historie (Kritisch)

`site/config.php` steht zwar in `.gitignore`, ist aber **git-getrackt**
(`.gitignore` wirkt nicht auf bereits getrackte Dateien). Die Datei enthält den
Argon2id-Hash des Admin-Passworts. Schlimmer: Commit `61b0c54` heißt wörtlich
*"feat: change default admin credentials to admin:admin123"* — Default-Zugangsdaten
sind damit öffentlich dokumentiert, falls das Repo je geteilt wird.

**Maßnahme:**
1. `git rm --cached site/config.php` + Commit.
2. Produktiv-Passwort rotieren (der Hash in der Historie bleibt sonst angreifbar).
3. Vor jeder Veröffentlichung des Repos: Historie mit `git filter-repo` bereinigen.
4. `site/config.example.php` als getrackte Vorlage anlegen.
Aufwand: 1–2 Stunden.

### 🔴 SEC-3: Schutz sensibler Pfade existiert nur in `.htaccess` (Kritisch auf nginx)

`content/`, `.cache/`, `.logs/`, `.backups/`, `.env`, `config.php` werden
ausschließlich per Apache-`.htaccess` geblockt. Das README verspricht
"zero web server configuration" und "works out of the box" — auf **nginx ist
davon nichts wahr**: Drafts, Logs, Backups und `.env` (inkl. `CMS_ADMIN_PASSWORD`
und `GIT_REMOTE_TOKEN`) sind dort direkt herunterladbar.

**Maßnahme:** Entweder (a) Doku ehrlich machen ("Apache only" bzw. nginx-Config
als Pflicht dokumentieren und eine vollständige `nginx.conf` mitliefern, die die
Deny-Regeln enthält), oder (b) sensible Verzeichnisse aus dem Webroot bewegen
(z. B. `content/` über einen PHP-Endpoint ausliefern). (a) ist für v1 realistisch.
Aufwand: 0,5–1 Tag inkl. Test auf echtem nginx.

### 🟠 SEC-4: Kein PHP-Execution-Block in `uploads/` (Hoch)

Die Upload-Validierung ist gut (Extension-Allowlist, finfo-MIME-Abgleich,
SVG-Sanitizing, Zufalls-Suffix im Dateinamen). Aber Defense-in-Depth fehlt:
`uploads/.htaccess` mit `php_flag engine off` / Handler-Removal existiert nicht.
Eine einzige Fehlkonfiguration (`allowedExtensions` in config erweiterbar!) oder
ein künftiger Bug macht daraus Remote Code Execution.

**Maßnahme:** `uploads/.htaccess` mit PHP-Ausführungsverbot + entsprechender
nginx-Location-Block in der Beispiel-Config. Aufwand: < 1 Stunde.

### 🟠 SEC-5: User-Verwaltung schreibt ausführbares PHP (Hoch)

`api/users/create|update|delete.php` und `api/site.php` serialisieren die
komplette Config per `var_export()` in `site/config.php` zurück. Das ist
(a) ein Single Point of Failure — ein Schreibfehler = Parse Error = Site
komplett down inkl. Login, (b) potenziell Code-Injection, falls je ein Wert
unzureichend validiert in die Config gelangt, (c) racy bei parallelen Requests.

**Maßnahme mittelfristig:** User-Daten aus der PHP-Config in eine JSON/YAML-Datei
(`site/accounts/`) verlagern. Kurzfristig: nach dem Schreiben
`php -l`-äquivalente Validierung (Datei in Subprozess parsen oder
`include` in try/catch mit Backup-Rollback). Aufwand: kurzfristig 0,5 Tag,
sauber 2–3 Tage.

### 🟡 SEC-6: Self-Update ohne Signatur (Mittel)

Der Updater prüft SHA-256 — aber der Hash kommt **aus demselben Manifest wie das
ZIP**. Wer den Manifest-Host kompromittiert, tauscht beides. Zudem existiert ein
"permissive mode"-Fallback ("No manifest cached — cannot verify, allow").
Für ein Solo-Projekt akzeptabel, muss aber dokumentiert sein; bei Weitergabe an
Dritte: ed25519-Signatur über das Manifest. Aufwand: 1–2 Tage (bei Bedarf).

### 🟡 SEC-7: Kein Passwort-Reset / Single-Admin-Lockout (Mittel)

Es gibt keinen Reset-Flow. Wer als einziger Admin sein Passwort vergisst, muss
`site/config.php` per SSH/FTP editieren. Für dich okay — **dokumentiere den
Recovery-Weg** (CLI-Snippet mit `password_hash()`) in README/Troubleshooting.
Keine 2FA — für ein öffentlich erreichbares Panel mit Rate-Limit (5/300s ✓)
vertretbar, aber erwähnenswert.

### ✅ Was sicherheitsseitig bereits gut ist

- Argon2id-Hashing, Migration von bcrypt vorhanden
- CSRF mit Token-Pool und Rotation, `Csrf::require()` konsequent in Endpoints
- Login-Rate-Limit (5 Versuche / 5 Min) + generisches API-Rate-Limiting im Bootstrap
- Security Headers zentral (CSP mit Nonce, HSTS, X-Frame-Options …)
- Session: HttpOnly, Secure (hinter Proxy via `X-Forwarded-Proto`), SameSite=Lax,
  Idle-Timeout, Fixation-Prevention
- Fehlerbehandlung: generische Meldungen an Client, Details nur bei `DEBUG`
- Atomare Writes mit Locking, Path-Traversal-Validator

---

## Rolle 2: QA Lead

### 🔴 QA-1: Keine CI (Kritisch)

Es gibt kein `.github/workflows/`, keinen anderen CI-Runner. 959 Tests, die nur
laufen, wenn jemand daran denkt, sind bei einem Solo-Vibecoding-Workflow
faktisch optional — genau dort entstehen Regressionen.

**Maßnahme:** Eine einzige GitHub-Actions-Datei: PHPUnit + Jest + `php -l` über
alle Dateien, bei jedem Push. Aufwand: 0,5 Tag. **Höchster ROI im ganzen Audit.**

### 🔴 QA-2: JS-Testsuite ist kaputt (Kritisch)

`npx jest` schlägt fehl: `jest-environment-jsdom` ist nicht installiert. Die
5 JS-Testdateien (router, store, theme, i18n, api) laufen aktuell **gar nicht**.
Gleichzeitig ist `panel/js/app.js` mit **9.768 Zeilen** der größte und
änderungsintensivste Teil des Projekts — und komplett ungetestet.

**Maßnahme:** `npm i -D jest-environment-jsdom`, Suite grün machen, in CI
aufnehmen. Aufwand: 0,5 Tag.

### 🟠 QA-3: 5 rote PHPUnit-Tests (Hoch)

`StrTest` schlägt 5× fehl: Umlaut-Transliteration liefert `mullerstrasse` statt
`muellerstrasse` (ü→u statt ü→ue). Das ist kein Test-Rauschen, sondern ein
echter Bug in `Str::slug()` — und das Projekt zielt auf deutschsprachige Inhalte
(gestaltpark). Deutsche Entry-Slugs sind aktuell falsch. Rote Tests, die man
"kennt", trainieren außerdem an, Failures zu ignorieren.

**Maßnahme:** Transliterationstabelle in `Str::slug()` fixen (ä→ae, ö→oe, ü→ue,
ß→ss vor der generischen ASCII-Faltung). Aufwand: 1–2 Stunden.

### 🟠 QA-4: Testabdeckung extrem asymmetrisch (Hoch)

Laut `features/README.md` (Selbsteinschätzung, die stimmt): Core-Utils und
Security gut getestet, aber **File Manager, Revisions, Trash, Cache, Self-Update,
User-API, REST-Infrastruktur, Block-Editor: ungetestet**. Das sind genau die
Teile mit destruktivem Potenzial (Löschen, Überschreiben, Selbst-Update!).

**Maßnahme (priorisiert):** 1. Updater (kann die Installation zerstören),
2. Trash/Revisions (Datenverlust), 3. users-API (Lockout/Config-Korruption).
Je Feature 0,5–1 Tag für die kritischen Pfade, keine Vollabdeckung nötig.

### 🟡 QA-5: E2E nur ad-hoc

Playwright/Puppeteer wird manuell genutzt (test-results/ existiert), aber es
gibt keinen versionierten, wiederholbaren E2E-Smoke-Test (Login → Entry anlegen
→ speichern → Frontend zeigt ihn). Ein einziger solcher Test hätte mehrere der
dokumentierten Panel-Bugs (siehe `docs/troubleshooting.md`, Memory) früher gefangen.
Aufwand: 1 Tag.

---

## Rolle 3: DevOps / SRE

### 🔴 OPS-1: Kein Backup-Konzept für Content (Kritisch)

`content/` und `uploads/` sind nicht in Git (korrekt), aber es gibt **keinen
Backup-Mechanismus** außer den Update-Backups (die nur Code sichern). Ein
`rm`-Fehler, ein kaputtes Trash-Auto-Expiry oder ein fehlgeschlagenes Update
bedeutet unwiederbringlichen Datenverlust. Für ein Flat-File-CMS ist das *der*
Betriebsrisiko-Punkt Nr. 1.

**Maßnahme:** Cron mit `tar` + Rotation (7 täglich / 4 wöchentlich) auf ein
anderes Volume/Remote (rclone), plus dokumentierter Restore-Test. Aufwand: 0,5 Tag.

### 🟠 OPS-2: Kein Monitoring, kein Healthcheck (Hoch)

Kein `/api/health`-Endpoint, kein Uptime-Check, kein Error-Alerting. Fehler
landen in `error_log`/`.logs/`, aber niemand erfährt davon. Als Solo-Betreiber
brauchst du Push statt Pull: Uptime-Robot o. ä. auf einen Healthcheck-Endpoint
(prüft: config lesbar, content/ beschreibbar, Session startbar), plus optional
Log-Level ≥ ERROR an ntfy/Mail. Aufwand: 0,5–1 Tag.

### 🟠 OPS-3: Deployment ist undefiniert (Hoch)

Es gibt keinen dokumentierten oder scriptbaren Weg von `main-development` zu
einem Server. Kein Release-Artefakt (ZIP ohne tests/, docs/, node_modules,
Debug-Dateien), keine Excludes, kein Tag. Genau daraus entsteht SEC-1 (Debug-Dateien
landen in Produktion).

**Maßnahme:** `build.sh`, das ein Deploy-ZIP mit expliziter **Include**-Liste
baut (nicht Exclude!), + Checkliste. Aufwand: 0,5 Tag.

### 🟡 OPS-4: Dateirechte & Umgebungs-Drift (Mittel)

Im Dev liegen viele Dateien auf 777 (laut Memory bewusst); README sagt 755.
Nirgends steht, welche Rechte Produktion braucht (Webserver-User als Owner von
`content/`, `uploads/`, `.cache/`, `.logs/`, `site/config.php` beschreibbar für
users-API — das ist heikel und gehört dokumentiert). PHP-Version: README
widerspricht sich (8.2+ im Stack, 8.0+ in Requirements). Aufwand: 2 Stunden Doku.

---

## Rolle 4: Release Manager / Tech Lead

### 🟠 REL-1: Repo-Hygiene und Doku-Drift (Hoch)

- Root ist vollgestellt mit Prozess-Artefakten: `oracle_advice.md`,
  `phase3_plan.md`, `login_evaluation.md`, `login_oracle_advice.md`,
  `login_phase3_plan.md`, `evaluation.md`, `HEARTBEAT.md`, `test-login.mjs` …
  Das sind Vibecoding-Sitzungsreste, keine Projektdateien → nach `docs/archive/`
  oder löschen.
- Untracked Verzeichnisse `.auto/`, `.opcache_cache/` unklarer Herkunft.
- README beschreibt eine Beispiel-`config.php`, die von der echten Struktur
  abweicht (z. B. `locale.default` vs. `default_locale`); `${DEV_URL}`-Platzhalter
  ungefüllt; API-Beispiel enthält kaputten Code (`new FormData(Object.entries(...))`).
- Uncommitted Changes auf `main-development` seit mehreren Sessions.

### 🟠 REL-2: Kein Versions-/Release-Prozess (Hoch)

Es gibt `core/version.php` und einen Self-Updater — aber keine Git-Tags, keine
Releases, kein Changelog-Disziplin-Prozess. Der Updater ist damit ein Feature
ohne Gegenstück: Es gibt nichts Definiertes, worauf man updaten könnte.
**Maßnahme:** Erst Release-Prozess (Tag → build.sh → Manifest generieren),
dann Updater ernst nehmen. Bis dahin: Updater im Panel als "experimentell"
kennzeichnen oder deaktivieren.

### 🟡 REL-3: `panel/js/app.js` Monolith (Mittel, wachsend)

9.768 Zeilen in einer Datei ohne Build-Step und ohne Tests. Für die
Funktionsfähigkeit heute kein Blocker, aber der größte Treiber künftiger
Regressionen (die Memory-Einträge über Save/Edit-Bugs und CSP-Handler-Bugs
zeigen das Muster bereits). Strategie: bei jeder Änderung betroffene Logik in
Module unter `panel/js/components/` extrahieren (begonnen mit `entryEditor.js`) —
kein Big-Bang-Refactor.

---

## Priorisierte Maßnahmenliste

### P0 — Vor jedem Produktivgang (≈ 3–4 Tage)

| # | Maßnahme | Aufwand | Status |
|---|---|---|---|
| 1 | Debug-/Test-Artefakte löschen (`api/debug-login.php`, `test_*.php`, `test-login.mjs`) + `git rm` | 1 h | ✅ 2026-07-09 |
| 2 | `git rm --cached site/config.php`, Passwort rotieren, `config.example.php` | 2 h | ✅ untracked + Example; ⚠️ **Passwort-Rotation offen (manuell!)** |
| 3 | `Str::slug()`-Umlaut-Bug fixen → PHPUnit grün | 2 h | ✅ 959/959 grün |
| 4 | `jest-environment-jsdom` installieren → Jest grün | 2 h | ✅ 110/110 grün |
| 5 | CI-Pipeline (PHPUnit + Jest + Lint bei jedem Push) | 0,5 T | ✅ `.github/workflows/ci.yml` (Gitea Actions liest den Pfad); ⚠️ Runner-Verfügbarkeit prüfen |
| 6 | `uploads/.htaccess` (PHP-Execution off) | 1 h | ✅ |
| 7 | Content-Backup-Cron + Restore-Test | 0,5 T | ✅ `bin/backup.sh` getestet; ⚠️ **Cron auf Server einrichten (manuell!)** |
| 8 | Deploy-Skript mit Include-Liste + nginx-Entscheidung (SEC-3) | 1 T | ✅ `bin/build-release.sh` (Include-Liste, Debug-Guard) + vollständige `nginx.conf` + README-Warnung |

**Bonus-Fund bei der Umsetzung:** `AuthTest` überschrieb bei jedem PHPUnit-Lauf
die echte `site/config.php` mit einer Test-Config und zerstörte damit den
Admin-Login (bekanntes Ärgernis aus früheren Sessions). Gefixt: Backup/Restore
in `setUp()`/`tearDown()`.

### P1 — Erste Betriebswochen (≈ 4–5 Tage)

- Healthcheck-Endpoint + Uptime-Monitoring + Error-Alerting (OPS-2)
- Config-Schreibpfad absichern: Parse-Validierung + Rollback (SEC-5 kurzfristig)
- E2E-Smoke-Test versioniert (QA-5)
- Tests für Updater, Trash, Revisions, users-API (QA-4)
- Admin-Recovery dokumentieren (SEC-7)
- Root aufräumen, README-Drift beheben (REL-1)

### P2 — Bevor Dritte es installieren

- User-Storage aus config.php herauslösen (SEC-5 sauber)
- Update-Signaturen (SEC-6), Release-Prozess (REL-2)
- app.js-Modularisierung fortsetzen (REL-3)
- Install-Wizard statt manueller config.php

---

## Ehrliches Fazit

Für ein Solo-Vibecoding-Projekt ist die **Substanz überraschend gut** — die
Security-Schicht ist durchdachter als bei vielen kommerziellen Kleinprojekten.
Die Lücken sind fast alle **Prozess-Lücken** (CI, Backups, Deployment, Hygiene),
nicht Architektur-Lücken. Das ist die gute Nachricht: Die P0-Liste ist in einer
Woche machbar und erfordert kein Refactoring.

Die unbequeme Wahrheit: Ohne CI und Backups ist jede weitere Vibecoding-Session
russisches Roulette — ein Agent, der `content/` anfasst oder eine Regression in
app.js einbaut, wird ohne diese Netze erst in Produktion bemerkt. **Erst die
Netze spannen, dann weiter Features bauen.**
