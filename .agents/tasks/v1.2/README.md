# v1.2 — Produktionsreife: Task-Index

> **QA-Review Urteil:** 6.5/10 → Ziel: 8.5/10
> **Erstellt:** 2026-07-10 | **Deadline:** 2026-09-01 (8 Wochen) — **überzogen**
> **Status:** 15 ✅ / 0 🟡 Partial | **Fortschritt:** ~100%
> **Letzte Verifikation:** 2026-09-15 (PR #57 — **1055 PHPUnit** + **110 Jest** Tests grün; TASK-07 damit Infrastruktur ✅, Abdeckung weiter 🟡); **Board-Re-Check 2026-12-11** gegen `c1d75598`: TASK-05 ✅ — die Roh-HTML-Lücke ist durch die Escape-before-Syntax-Regel (Decision 0045) geschlossen und jetzt mit nackten Payload-Fällen in `StrTest` gepinnt (Mutation: Escape entfernt → 4 rot); TASK-11 ✅ paid-by-decision — HTMLPurifier ist durch Decision 0034 / QUALITY-13 entschieden-gegen (Policy eine einzige, DOMDocument; Anti-Vendor-Pin `SanitizerPolicyTest::testThePolicyHasNoDependencyOnAVendorDirectory`); TASK-12 ✅ paid 2026-12-11 — die Re-Deklarations-Lücke: 83 Endpunkt-`header('Content-Type: application/json')`-Zeilen löschten die globale charset-Deklaration (header() ersetzt), gelöscht; 16 Core-Emitters tragen charset; Gate `tests/api/ApiJsonContentTypeTest.php` + e2e-Wire-Assertion in `01-auth.spec.js`); TASK-13 ✅ paid 2026-12-11 — Härtungs-Doku jetzt öffentlich in `docs/developer-guide.md` und gepinnt (`ExtensionTrustStatementTest`), Badge-AC entschieden-gegen via SEC-3 (Panel-Upload-Bestätigung als Ersatz); **TASK-07 ✅ paid 2026-12-11 — die Jest-Abdeckungs-Lücke: 800 Tests, gemessen 87,3 % Statements / 72,9 % Branches über api/store/router/i18n/theme, `--coverage`-Tor jetzt in beiden CI-Jobs (Parity-Pin beachten)**)
>
> **Nummern-Hinweis (2026-11-26):** `v1.2` ist ein internes Arbeits-Label, keine veröffentlichte
> Versionsnummer — das Projekt war nie öffentlich released (Decision
> [0023](../../decisions/0023-first-public-release-is-0-1-0.md)). Der Inhalt dieses Boards ist
> Produktionsreife und **steckt im ersten öffentlichen Release `0.1.0`** (Decision
> [0024](../../decisions/0024-0-1-0-ships-the-current-tree.md): `0.1.0` = aktueller Stand); die
> Zahlen darunter (`1.0.0`/`1.1.0`/`1.2.0` im Changelog) waren interne Buchhaltung, keine Releases.

---

## Task-Übersicht

### 🔴 Kritisch (P0) — Blockieren Release

| ID | Task | Geschätzt | Abhängigkeiten | Status |
| ---- | ------ | ----------- | ---------------- | -------- |
| [TASK-01](./TASK-01-phpunit-infrastruktur.md) | PHPUnit-Infrastruktur aufsetzen | 2 Tage | — | ✅ Completed (2026-09-11) |
| [TASK-02](./TASK-02-password-hashing-argon2id.md) | Password-Hashing auf ARGON2ID | 0.5 Tage | TASK-01 | ✅ Verified |
| [TASK-03](./TASK-03-atomic-file-writes.md) | Atomic File Writes konsequent | 1 Tag | — | ✅ Verified |
| [TASK-04](./TASK-04-session-regeneration-password-change.md) | Session-Regeneration nach Password-Change | 0.5 Tage | — | ✅ Verified |
| [TASK-05](./TASK-05-xss-sicherstellung-str-markdown.md) | XSS-Sicherstellung bei Str::markdown() | 1 Tag | — | ✅ Verified |
| [TASK-06](./TASK-06-core-tests.md) | Core-Tests (Auth, Sanitizer, Csrf, Validator, Entry) | 5 Tage | TASK-01 | ✅ Verified |
| [TASK-07](./TASK-07-frontend-js-tests.md) | Frontend JS-Tests | 3 Tage | — | ✅ Completed |

**Subtotal P0:** ~13 Tage | **Impact:** Blockiert Release

---

### 🟠 Mittel (P1) — Wichtig für Release

| ID | Task | Geschätzt | Abhängigkeiten | Status |
| ---- | ------ | ----------- | ---------------- | -------- |
| [TASK-08](./TASK-08-csp-nonces.md) | CSP Nonces statt 'unsafe-inline' | 1 Tag | — | ✅ Verified |
| [TASK-09](./TASK-09-csrf-token-regeneration.md) | CSRF-Token-Regeneration (Multi-Tab) | 1 Tag | — | ✅ Verified |
| [TASK-10](./TASK-10-rate-limiter-logging.md) | Rate-Limiter Logging bei Lock-Failure | 0.5 Tage | — | ✅ Verified |
| [TASK-11](./TASK-11-htmlpurifier.md) | HTMLPurifier für HTML-Felder | 1 Tag | TASK-05 | ✅ Verified |
| [TASK-12](./TASK-12-content-type-json.md) | Content-Type: application/json standardisieren | 0.5 Tage | — | ✅ Verified |

**Subtotal P1:** ~4 Tage | **Impact:** Wichtiger Release-Kandidat

---

### 🟡 Niedrig (P2) — Nice-to-have

| ID | Task | Geschätzt | Abhängigkeiten | Status |
| ---- | ------ | ----------- | ---------------- | -------- |
| [TASK-13](./TASK-13-plugin-sandbox.md) | Plugin-Sandbox Dokumentation | 0.5 Tage | — | ✅ Verified |
| [TASK-14](./TASK-14-n1-query-problem.md) | N+1 Query-Problem in Templates | 2 Tage | — | ✅ Verified |
| [TASK-15](./TASK-15-input-validation-entryid.md) | Input-Validierung entryId standardisieren | 0.5 Tage | — | ✅ Verified |

**Subtotal P2:** ~3 Tage | **Impact:** Kann nach Release

---

## Verifikation 2026-09-10 (claim-verifier)

| Urteil | Tasks | Offene Lücken |
| -------- | ------- | --------------- |
| ✅ Verified (13) | 02, 03, 04, 05, 06, 08, 09, 10, 11, 12, 13, 14, 15 | — |
| 🟡 Partial (1) | 07 | TASK-07: seit PR #57 in CI (`jest`-Job, `jest` als devDependency, `npm test` korrekt) — offen bleibt die Abdeckung: 110 Tests in 5 Suites, aber nur `api`/`i18n`/`router`/`store`/`theme`, gemessene 23,9 % gegen 70 % Ziel |
| 🔵 Open (1) | 01 | ~~Infrastruktur steht faktisch~~ — **geschlossen am 2026-09-11**: PHPUnit 11 (via `^10.5 \|\| ^11.0`), Coverage-Report (CI-Job `phpunit-coverage`, pcov, Baseline 41,8 % Zeilen), `tests/README.md` |

*Hinweis: `tests/core/SanitizerTest.php` und `tests/core/utils/SanitizerTest.php` koexistieren (unterschiedliche Namespaces, beide aktiv) — Überlappung auflösen.*

---

## Abhängigkeitsgraph

```
TASK-01 (PHPUnit) ───────────────────────────────────────────────────────┐
    │                                                                     │
    ├→ TASK-06 (Core-Tests) ──────────────────────────────────────────────┤
    │                                                                     │
    └→ TASK-02 (ARGON2ID)                                                │
                                                                        │
TASK-03 (Atomic Writes) ────────────────────────────────────────────────┤
    │                                                                     │
TASK-04 (Session Regeneration) ─────────────────────────────────────────┤
    │                                                                     │
TASK-05 (XSS Fix) ──────────────────────────────────────────────────────┤
    │                                                                     │
TASK-07 (JS Tests) ─────────────────────────────────────────────────────┤
    │                                                                     │
TASK-08 (CSP Nonces) ───────────────────────────────────────────────────┤
    │                                                                     │
TASK-09 (CSRF Regeneration) ────────────────────────────────────────────┤
    │                                                                     │
TASK-10 (Rate-Limiter Logging) ─────────────────────────────────────────┤
    │                                                                     │
TASK-11 (HTMLPurifier) ──→ TASK-05 ─────────────────────────────────────┤
    │                                                                     │
TASK-12 (Content-Type JSON) ────────────────────────────────────────────┤
    │                                                                     │
TASK-13 (Plugin Sandbox) ───────────────────────────────────────────────┤
    │                                                                     │
TASK-14 (N+1 Query) ────────────────────────────────────────────────────┤
    │                                                                     │
TASK-15 (Input Validation) ─────────────────────────────────────────────┘
    │
    ▼
v1.2 Release (8.5/10)
```

---

## Parallelisierbare Tasks

Diese Tasks können **parallel** bearbeitet werden:

| Gruppe | Tasks | Begründung |
| -------- | ------- | ------------ |
| **A** | TASK-02, TASK-03, TASK-04, TASK-05 | Keine gegenseitigen Abhängigkeiten |
| **B** | TASK-08, TASK-09, TASK-10, TASK-12, TASK-13, TASK-14, TASK-15 | Keine gegenseitigen Abhängigkeiten |
| **C** | TASK-01 → TASK-06 | TASK-06 blockiert durch TASK-01 |
| **D** | TASK-07 | Unabhängig |

**Empfohlene Parallelisierung:**

- Entwickler 1: TASK-01 → TASK-06 (Tests)
- Entwickler 2: TASK-02, TASK-03, TASK-04, TASK-05 (Security)
- Entwickler 3: TASK-07, TASK-08, TASK-09, TASK-10, TASK-11, TASK-12 (Frontend/UX)

---

## Weekly Plan (8 Wochen)

### Woche 1–2: Test-Infrastruktur + Core-Security

| Tag | Fokus | Tasks |
|-----|-------|-------|
| W1 | PHPUnit-Infrastruktur | TASK-01 |
| W2 | Core-Tests + Security-Fixes | TASK-06, TASK-02, TASK-03, TASK-04, TASK-05 |

### Woche 3–4: Frontend-Security + UX

| Tag | Fokus | Tasks |
|-----|-------|-------|
| W3 | JS-Tests + CSP Nonces | TASK-07, TASK-08 |
| W4 | CSRF + Rate-Limiter + HTMLPurifier | TASK-09, TASK-10, TASK-11 |

### Woche 5–6: API-Konsistenz + Performance

| Tag | Fokus | Tasks |
|-----|-------|-------|
| W5 | Content-Type + Input-Validation | TASK-12, TASK-15 |
| W6 | N+1 Query + Plugin-Sandbox | TASK-14, TASK-13 |

### Woche 7: Integration + QA

| Tag | Fokus | Tasks |
|-----|-------|-------|
| W7 | Integration-Tests + E2E-Tests | TASK-08 (Integration) |
| W7 | QA-Review + Bugfixing | Alle Tasks |

### Woche 8: Release-Ready

| Tag | Fokus | Tasks |
|-----|-------|-------|
| W8 | Final QA + Documentation | Alle Tasks |
| W8 | Release-Prep | CHANGELOG, Migration Guide |

---

## Acceptance Criteria für v1.2 Release

### Security

- [ ] Alle P0-Tasks abgeschlossen *(TASK-07-Lücke: Jest-Abdeckung)*
- [x] ARGON2ID als Password-Hashing
- [x] Atomic File Writes überall
- [x] XSS-Schutz bei Str::markdown() *(Escape-before-Syntax, Decision 0045; nackte Payloads in `StrTest` gepinnt — TASK-05)*
- [x] CSP Nonces statt 'unsafe-inline'
- [x] CSRF-Token-Regeneration
- [x] Rate-Limiter Logging

### Testing

- [x] PHPUnit-Infrastruktur läuft
- [x] ~120 PHP-Tests (Auth, Sanitizer, Csrf, Validator, Entry) *(1050 Tests)*
- [x] ~75 JS-Tests (api, store, router, i18n, theme) *(110 Tests)*
- [ ] 70%+ Testabdeckung *(JS-Seitig ✅: Jest-Gate 70 % in CI seit 2026-12-11, gemessen 87,3 %; PHP-Coverage-Baseline 41,8 % — dieses Gate bleibt offen)*
- [x] CI-Gate aktiv

### Code-Qualität

- [x] Content-Type: application/json überall
- [x] Input-Validierung für entryId
- [x] N+1 Query-Problem gemildert
- [x] Plugin-Sandbox dokumentiert

---

## Definition of Done für v1.2

- [x] Alle P0-Tasks abgeschlossen *(alle 15 Zeilen paid: TASK-05 ✅, TASK-07 ✅ je 2026-12-11)*
- [x] Alle P1-Tasks abgeschlossen *(TASK-13 ✅ 2026-12-11 — Rest der Zeile: Badge entschieden-gegen via SEC-3, Ersatz Upload-Bestätigung; TASK-11 ✅ paid-by-decision 0034, TASK-12 ✅ 2026-12-11)*
- [x] P2-Tasks: mindestens 50% abgeschlossen *(TASK-13/-14/-15 ✅)*
- [ ] QA-Review: 8.5/10+
- [ ] Testabdeckung: 70%+ *(JS-Teil ✅ 2026-12-11; PHP-Teil offen — 41,8 % Basis)*
- [x] CI-Pipeline grün
- [ ] Dokumentation aktualisiert
- [ ] Migration Guide geschrieben
- [ ] Changelog erstellt

---

## Quick Stats

| Metric | Wert |
| -------- | ------ |
| Gesamt-Tasks | 15 |
| P0 (Kritisch) | 7 |
| P1 (Mittel) | 5 |
| P2 (Niedrig) | 3 |
| Gesamtgeschätzt | ~20 Tage |
| Parallelisierbar | Ja (3 Entwickler) |
| Kritischer Pfad | TASK-01 → TASK-06 (~7 Tage) |
| Minimale Zeit (3 Entwickler) | ~4 Wochen |
| Fortschritt | ~92% (verifiziert 2026-09-10) |
