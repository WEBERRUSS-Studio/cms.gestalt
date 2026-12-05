# 0007 — Update-Manifest-Signatur ist Pflicht, Self-update ist opt-in

- **Status:** Accepted — die Invarianten gelten weiter; der Mechanismus (statisches
  Manifest + `manifest.json.sig`) wurde durch
  [0032](0032-update-channel-is-the-release-platform.md) ersetzt (Signatur über das
  Artefakt, Quelle `releases.weberruss.studio`). Die hier genannten Skripte
  `bin/sign-manifest.php` und `bin/publish-release.sh` existieren nicht mehr.
- **Date:** 2026-09-15
- **Deciders:** user + agent

## Context

Das Release-Readiness-Audit (`.agents/audits/pending/release-readiness-audit-2026-09-09.md`, §1.3)
hat zwei unabhängige Mängel an der Vertrauenskette des Self-Updaters festgestellt:
`CMS_UPDATE_PUBLIC_KEY` war `null`, damit war die Signaturverifikation **deaktiviert**
(„manifests are accepted unsigned"), und `CMS_UPDATE_MANIFEST_URL` zeigte auf
`https://updates.gestalt.page/manifest.json`, einen Host, der zum Zeitpunkt des
Audits nicht erreichbar war. Ein Self-Updater, der standardmäßig aktiv ist und
ein unsigniertes Manifest von einem unbeobachteten Host zieht, bedeutet: kompromittierter
Manifest-Host = beliebiger Code auf jeder installierten Site. Die Verifikations-
und Signatur-Pipeline selbst war bereits vorhanden und getestet
(`Updater::verifyManifestSignature()`, `bin/generate-update-keys.php`,
`bin/sign-manifest.php`, `bin/publish-release.sh`) — es fehlte nur das Backen des
Schlüssels und die Entscheidung über den Default.

## Decision

1. **Der Public Key ist eingebacken.** `core/version.php` definiert
   `CMS_UPDATE_PUBLIC_KEY` (ed25519, base64). Damit greift der bestehende harte
   Abbruch in `Updater::fetchRemoteManifest()`: fehlende `.sig`, unlesbare
   Signatur oder Fremd-Signatur ⇒ Manifest wird verworfen. **Einen permissiven
   Fallback für „Key ist null" gibt es nicht und darf es nicht geben.**
2. **Der Secret Key verlässt das Repository nie.** Ablage außerhalb von Repo und
   Webroot (`chmod 600`), `.gitignore` enthält `*.key`, ein Test
   (`UpdateTrustChainTest::testNoSigningKeyInsideRepository`) bewacht das.
   Veröffentlicht wird mit `bin/publish-release.sh <key-file>`.
3. **Self-update ist opt-in.** `update.enabled` ist standardmäßig `false`
   (`Updater::selfUpdateBlockedReason()`), das Config-Beispiel dokumentiert das.
   Eine Installation, die sich selbst updaten will, muss das ausdrücklich
   einschalten. Update-*Prüfung* (`checkForUpdates`) bleibt unabhängig davon
   möglich, damit das Panel „Update verfügbar" weiterhin anzeigen kann.

## Consequences

- Ein Release zu veröffentlichen erfordert den Secret Key; ohne ihn ist
  `publish-release.sh` nutzlos. **Bei Verlust des Schlüssels können bestehende
  Installationen nie wieder per Self-Update versorgt werden** — deshalb ist die
  Offline-Kopie (Passwortmanager plus ein zweites Medium) Teil des Prozesses.
- Key-Rotation ist kein Mandat pro Release, sondern ein Ausnahmeereignis: Sie
  erfordert eine neue Version, deren `core/version.php` den neuen Key enthält,
  und betrifft nur Installationen, die dieses Update noch nicht eingespielt haben.
- Der nicht erreichbare Manifest-Host ist kein Risiko mehr, sondern nur noch
  ein fehlender Komfort: Der Updater ist per Default wirkungslos, und wer ihn
  einschaltet, konfiguriert `update.manifest_url` ohnehin selbst.
- Bestehende Installationen, die sich bisher auf „Self-update ist an" verlassen
  haben, müssen `update.enabled => true` setzen. Das ist gewollt (bewusster
  Schritt statt stillschweigender Default) und im Changelog dokumentiert.
- Der Test `UpdateTrustChainTest` ist das Regressionsfenster: null Key,
  Fremd-Signatur oder ein `*.key` im Repo lassen die Suite scheitern.

## Alternatives (briefly)

- **Key backen, `update.enabled` auf `true` lassen** — verworfen: setzt voraus,
  dass der Manifest-Host sofort produktiv läuft und dauerhaft überwacht wird;
  beides ist nicht gegeben.
- **Manifest-URL auf leer/Platzhalter setzen** — verworfen: nimmt die
  Release-Infrastruktur aus der Doku heraus, obwohl sie gebaut ist, und macht
  `updates.gestalt.page`-Betrieb zu einer späteren Einzelentscheidung statt zur
  konfigurierten Möglichkeit.
- **Unsigned Manifests erlauben, solange kein Key gesetzt ist** (der alte
  Zustand) — verworfen: genau der vom Audit benannte Supply-Chain-Vektor.
- **Self-update ganz aus dem Core entfernen** — verworfen: Mechanik inklusive
  Backup/Rollback ist vorhanden, getestet und für Flat-File-Sites ohne
  Git-Zugang nützlich; das Problem war der Default, nicht die Funktion.
