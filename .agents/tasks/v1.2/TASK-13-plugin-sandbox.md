# TASK-13: Plugin-Sandbox — disable_functions Empfehlung

> **Priorität:** 🟡 Niedrig | **Status:** ✅ Verified (paid 2026-12-11 — Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 0.5 Tage | **Impact:** Dokumentation — Plugin-Sicherheit wird dokumentiert

---

## Hintergrund

Plugins können beliebigen PHP-Code ausführen. Ein kompromittiertes Plugin hat **vollen Zugriff** auf:
- Dateisystem
- Datenbank (wenn vorhanden)
- Konfigurationsdateien
- Session-Daten
- Server-Umgebung

**Aktueller Code:**
```php
// core/plugins/plugin-manager.php:163
$bootstrapFile = $plugin->path() . DIRECTORY_SEPARATOR . 'index.php';
if (is_file($bootstrapFile)) {
    try {
        require_once $bootstrapFile;
    } catch (\Exception $e) {
        // ...
    }
}
```

**Problem:** Es gibt **keine Sandbox** für Plugins.

---

## Anforderungen

### 13.1 Dokumentation: disable_functions Empfehlung

```markdown
# Plugin-Sicherheit

## Sandbox-Empfehlung

Plugins haben vollen PHP-Zugriff. Um das Risiko zu minimieren, empfehlen wir:

### php.ini — disable_functions

```ini
disable_functions = exec,passthru,shell_exec,system,proc_open,popen,curl_exec,curl_multi_exec,parse_ini_file,show_source
```

### open_basedir

```ini
open_basedir = <DEPLOY_ROOT>:/tmp
```

### Suhosin (optional)

```ini
suhosin.executor.disable_emodifier = 1
suhosin.executor.disable_eval = 1
```
```

### 13.2 Plugin-Trust-Level im Panel anzeigen

```php
// panel/index.php — Plugin-Liste
<?php foreach ($plugins as $plugin): ?>
    <tr>
        <td><?= htmlspecialchars($plugin['name']) ?></td>
        <td>
            <span class="trust-badge trust-<?= $plugin['verified'] ? 'verified' : 'unverified' ?>">
                <?= $plugin['verified'] ? '✓ Verified' : '⚠ Unverified' ?>
            </span>
        </td>
        <!-- ... -->
    </tr>
<?php endforeach; ?>
```

### 13.3 Plugin-Installation nur für verified Plugins

```php
// core/plugins/plugin-manager.php
class PluginManager
{
    private const VERIFIED_PLUGIN_HASHES = [
        'plugin-slug' => 'sha256:abc123...',
    ];
    
    public static function install(string $pluginSlug, string $downloadUrl): bool
    {
        // Prüfen ob Plugin verifiziert ist
        if (!self::isVerified($pluginSlug)) {
            throw new \RuntimeException("Plugin '{$pluginSlug}' is not verified. Installation blocked.");
        }
        
        // ... Download und Installation
    }
    
    private static function isVerified(string $pluginSlug): bool
    {
        return isset(self::VERIFIED_PLUGIN_HASHES[$pluginSlug]);
    }
}
```

**Bewertung:** Dies ist ein **v1.3-Feature** — Plugin-Verifizierung über Marketplace. Für v1.2 reicht die Dokumentation.

---

## Acceptance Criteria

- [ ] Dokumentation: Plugin-Sicherheit im README
- [ ] `disable_functions` Empfehlung enthalten
- [ ] `open_basedir` Empfehlung enthalten
- [ ] Panel zeigt Trust-Level für Plugins
- [ ] Unverified Plugins werden im Panel gewarnt

---

## Definition of Done

- [ ] Plugin-Sicherheitsdokumentation erstellt
- [ ] disable_functions Empfehlung dokumentiert
- [ ] Panel zeigt Trust-Level für Plugins

---

## Nächste Schritte nach Done

- TASK-14: N+1 Query (unabhängig)
- TASK-15: Input-Validierung entryId (unabhängig)

---

## Verifikation (2026-09-10, claim-verifier)

**Urteil: PARTIAL.** Sandbox-Doku (disable_functions, open_basedir, FPM-Pool) in `.agents/docs/plugin-security.md`.

**Offen:** Doku nicht im Plugin-README verlinkt; kein Trust-Level/Unverified-Warnung im Panel.

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE.** Die Zeile verlangte zwei Dinge; beide sind jetzt wahr —
das eine geliefert, das andere entschieden-gegen und ersetzt.

**AC 13.1 (Härtungs-Doku):** die Empfehlungen stehen jetzt **öffentlich** —
`docs/developer-guide.md`, § „Hardening the host around installed
extensions": `disable_functions` (mit der begründeten Ausnahme — `curl_exec`
auszuschalten schaltet den Self-Update aus), `open_basedir =
<DEPLOY_ROOT>:/tmp` (Platzhalter, portabel), PHP-FPM-Pool-Isolation als
stärkere Form, Suhosin ausdrücklich als nicht mehr entwickelt abgeraten
(steht so auch in der internen Fassung). Vorher: `grep disable_functions
docs/*.md` = 0 Treffer; der Text existierte nur in
`.agents/docs/extension-security.md`, das in `bin/publish-paths.txt`
nirgends genannt ist — ein Dritt-Install sah ihn nie. Pin:
`ExtensionTrustStatementTest::testTheDeveloperGuideCarriesTheServerHardeningGuidance`
— benennt die Knöpfe (`disable_functions`, `open_basedir`, `php-fpm`),
rot-first gegen die alte Fassung, grün mit der neuen. Die interne Datei
trägt einen Hinweis, dass die öffentliche Auskopie dort steht; ihre
Erfindungen (Support-Mail `security@gestalt-cms.org`, `option()`-Helper)
sind **nicht** mitgewandert — sie sind nicht Produktwahrheit.

**AC 13.2 (Trust-Level-Badge im Panel):** entschieden-gegen, mit Ersatz.
Ein Badge wäre Self-Attestation: Audit **SEC-3** (geschlossen mit PR #59)
machte `verified` zu einer ausschließlich serverseitigen Allowlist
(`ExtensionManager::verifiedSlugs()`, Standard `BUNDLED_VERIFIED`); ein
`"verified"` im eigenen Manifest wird ignoriert
(`tests/core/extensions/ExtensionTrustTest.php`). Das Panel zeigt deshalb
bewusst **keine** Badge — der Ersatz wirkt am Akt selbst: die
Upload-Bestätigung nennt Code und fehlende Sandbox in beiden Locales,
gepinnt von `ExtensionTrustStatementTest` (QUALITY-10). Signatur-Prüfung
bleibt als v1.3-Idee notiert (ed25519-Pipeline des Self-Updates, ADR 0007).
