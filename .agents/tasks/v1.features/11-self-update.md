# Long Task: 11 — Self-Update

## Ziel

Updater testen, Zip-Slip-Schutz, SSRF-Schutz, Maintenance-Mode,
Downgrade-Schutz, Backup-Atomizität.

## Ausgangslage

- **Feature-Doc:** `.agents/features/self-update.md`
- **Key Files:** `core/update/updater.php`, `api/update/*.php`, `.backups/`
- **Getestet:** Keine Tests
- **Offen:** Updater-Tests, Zip-Slip, SSRF, Maintenance-Mode, Downgrade-Schutz

## Stand 2026-11-26 — Update-Kanal auf der Release-Plattform

Der Update-Quell ist kein statisches Manifest mehr, sondern ein Kanal auf
`releases.weberruss.studio` (Produkt `cms-gestalt`, `update.channel` = `stable`/`beta`).
Decision [0027](../../decisions/0027-update-channel-is-the-release-platform.md);
Mechanismus, Konfiguration und Vertrauenskette stehen in
[self-update.md](../../features/self-update.md); die **von außen offenen Punkte**
(Produkt fehlt, `POST /download` verlangt ein Credential) mit Messwerten in
[update-channel-platform-prerequisites.md](../../notes/update-channel-platform-prerequisites.md).
Stand der Tests unten; `CMS_UPDATE_TRUSTED_KEYS` ist ausgeliefert **leer** — ohne
hinterlegten Schlüssel installiert keine Installation irgendetwas.

## Subtasks

- [x] **1. Updater Unit-Tests** (2026-11-26, PR #185)
  - `tests/core/update/`: `ArtifactVerifierTest` 10, `UpdateChannelTest` 16,
    `UpdateChannelHttpTest` 9 (gegen eine Fixture-Plattform auf `php -S` mit echten
    signierten URLs), `UpdateTrustChainTest` 7, `UpdaterGuardTest` 12,
    `UpdaterUserOwnedTest` 21; dazu `tests/panelUpdateChannel.test.js` 10 (Jest)
  - fehlten weiterhin: `apply()` / `rollback()` als Ganzes (Zip-Roundtrip durch
    `applyUpdate()`), `getUpdateLog()`
  - `check()` — Remote-Abruf (mock), Cache, Version-Vergleich
  - `download()` — SHA-256-Verifikation, Fehlerfälle (Netzwerk, falscher Hash)
  - `apply()` — Backup + Entpacken + Dateien ersetzen
  - `rollback()` — Wiederherstellung aus Backup
  - `getLog()` — Historie lesen

- [x] **3. SSRF-Schutz** (2026-11-26, PR #185)
  - Der Update-Quell ist Konfiguration, kein Input: `PlatformClient` baut nur eine
    absolute `https`-URL (Loopback als Ausnahme für die Test-Fixture), lehnt `file://`
    und hostlose Adressen ab, und der Artefakt-Abruf bleibt an den Host der Plattform
    gepinnt — eine signierte URL auf einen fremden Host wird verworfen.
  - Tests: `PlatformClientTest` 7 (URL-Form, https-Zwang, Loopback),
    `UpdateChannelHttpTest::testDownloadUrlOnAnotherHostIsRefused`.

- [ ] **2. Zip-Slip-Schutz** — umgesetzt, aber ungetestet
  - `applyUpdate()` prüft beim Entpacken: kein `..`, kein Nullbyte, kein absoluter
    Pfad, und der Zielort muss per `realpath()` innerhalb der Installation liegen;
    geschrieben wird zuerst in ein Staging-Verzeichnis, erst dann `rename()`.
  - Offen bleibt der geforderte Test: ein bösartiges ZIP, das durch
    `applyUpdate()` muss (Backup + Staging inklusive).

- [ ] **4. Maintenance-Mode**
  - Während des Applys: `maintenance.php` aktivieren (503 für Frontend)
  - Nach Apply: Mode deaktivieren

- [x] **5. Downgrade-Schutz**
  - `UpdateChannel::check()` bietet nur an, was per `compareSemVer` **über**
    `GESTALT_VERSION` liegt; `downloadUpdate()` akzeptiert ausschließlich die Version,
    die der Check auf diesem Kanal genannt hat. Herunterladen ist damit kein Weg nach
    hinten. (Test: `UpdateChannelTest` — aktuelle Version ist die höchste ⇒ nichts
    angeboten.)

## Definition of Done

- [ ] Nicht alle 5 Subtasks erledigt — Maintenance-Mode und der Zip-Slip-Test fehlen
- [x] Updater-Tests: 15+ Tests (Stand 2026-11-26: **98 / 224 Assertions** in `tests/core/update/` + 10 Panel-Jest)
- [x] SSRF geschützt und getestet; Zip-Slip geschützt, Test fehlt
- [ ] Maintenance-Mode aktiv während Update
- [x] Feature-Doc `self-update.md` aktualisiert (2026-11-26)
