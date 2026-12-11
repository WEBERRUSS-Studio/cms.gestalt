# TASK-12: Plugin-Abhängigkeiten

> **Priorität:** 🟡 Niedrig | **Status:** ✅ Completed (2026-12-11 — Re-Check; Auto-Install entschieden dagegen, Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-11 (Plugin Generator) | **Vorgänger:** TASK-11
> **Geschätzt:** 3 Tage | **Impact:** Dependency-Management für Plugins

---

## Hintergrund

Aktuell haben Plugins **keine Abhängigkeiten**. Plugin A kann nicht Plugin B als Requirement deklarieren.

**Problem:**

1. Keine Plugin-Abhängigkeiten
2. Keine Auto-Install von Dependencies
3. Keine Dependency-Resolution

---

## Anforderungen

### 12.1 plugin.json mit Dependencies

```json
{
    "name": "my-plugin",
    "version": "1.0.0",
    "description": "A cms.gestalt plugin",
    "author": "Your Name",
    "license": "MIT",
    "requires": {
        "another-plugin": "^1.0.0"
    },
    "provides": {
        "field-types": ["color", "rating"],
        "hooks": ["entry.after_save"]
    }
}
```

### 12.2 PluginDependencyResolver

```php
// core/plugins/plugin-dependency-resolver.php
namespace gestalt;

class PluginDependencyResolver
{
    /**
     * Löst Abhängigkeiten für ein Plugin auf.
     */
    public static function resolve(string $pluginName): array
    {
        $plugin = PluginManager::getPlugin($pluginName);
        
        if (!$plugin) {
            throw new \InvalidArgumentException("Plugin not found: {$pluginName}");
        }
        
        $requires = $plugin->getRequires() ?? [];
        $resolved = [];
        
        foreach ($requires as $requiredPlugin => $versionConstraint) {
            // Check if dependency is already installed
            $installedPlugin = PluginManager::getPlugin($requiredPlugin);
            
            if (!$installedPlugin) {
                // Dependency not installed — add to install queue
                $resolved[] = [
                    'name' => $requiredPlugin,
                    'version_constraint' => $versionConstraint,
                    'status' => 'missing',
                ];
                continue;
            }
            
            // Check version constraint
            if (!self::checkVersionConstraint($installedPlugin->getVersion(), $versionConstraint)) {
                $resolved[] = [
                    'name' => $requiredPlugin,
                    'version_constraint' => $versionConstraint,
                    'status' => 'version-mismatch',
                    'installed_version' => $installedPlugin->getVersion(),
                ];
                continue;
            }
            
            // Dependency satisfied
            $resolved[] = [
                'name' => $requiredPlugin,
                'version_constraint' => $versionConstraint,
                'status' => 'satisfied',
                'installed_version' => $installedPlugin->getVersion(),
            ];
        }
        
        return $resolved;
    }
    
    /**
     * Prüft eine Version-Constraint.
     */
    private static function checkVersionConstraint(string $installedVersion, string $constraint): bool
    {
        // Parse constraint
        if (preg_match('/\^(\d+)\.(\d+)\.(\d+)/', $constraint, $matches)) {
            // ^1.0.0 means >=1.0.0 <2.0.0
            $minVersion = $matches[0];
            $maxMajor = (int)$matches[1] + 1;
            
            // Compare versions
            return self::compareVersions($installedVersion, $minVersion) >= 0
                && self::compareVersionMajor($installedVersion, $maxMajor) < 0;
        }
        
        if (preg_match('/~(\d+)\.(\d+)\.(\d+)/', $constraint, $matches)) {
            // ~1.0.0 means >=1.0.0 <1.1.0
            $minVersion = $matches[0];
            $maxMinor = (int)$matches[2] + 1;
            
            return self::compareVersions($installedVersion, $minVersion) >= 0
                && self::compareVersionMinor($installedVersion, $maxMinor) < 0;
        }
        
        // Exact version
        return $installedVersion === $constraint;
    }
    
    /**
     * Vergleicht zwei Versionen.
     */
    private static function compareVersions(string $v1, string $v2): int
    {
        return version_compare($v1, $v2);
    }
    
    /**
     * Vergleicht die Major-Version.
     */
    private static function compareVersionMajor(string $version, int $major): int
    {
        $parts = explode('.', $version);
        return (int)$parts[0] - $major;
    }
    
    /**
     * Vergleicht die Minor-Version.
     */
    private static function compareVersionMinor(string $version, int $minor): int
    {
        $parts = explode('.', $version);
        return (int)$parts[1] - $minor;
    }
    
    /**
     * Installiert fehlende Dependencies.
     */
    public static function installDependencies(string $pluginName): bool
    {
        $resolved = self::resolve($pluginName);
        $installed = true;
        
        foreach ($resolved as $dependency) {
            if ($dependency['status'] === 'missing') {
                // Install dependency
                $installResult = PluginManager::install($dependency['name']);
                
                if (!$installResult) {
                    $installed = false;
                }
            }
        }
        
        return $installed;
    }
}
```

### 12.3 PluginManager mit Dependency-Support

```php
// core/plugins/plugin-manager.php
class PluginManager
{
    /**
     * Aktiviert ein Plugin mit Dependency-Check.
     */
    public static function activate(string $pluginName): bool
    {
        // Check dependencies
        $resolved = PluginDependencyResolver::resolve($pluginName);
        
        foreach ($resolved as $dependency) {
            if ($dependency['status'] !== 'satisfied') {
                throw new \RuntimeException(
                    "Cannot activate plugin '{$pluginName}': " .
                    "Dependency '{$dependency['name']}' is {$dependency['status']}"
                );
            }
        }
        
        // Activate plugin
        return parent::activate($pluginName);
    }
}
```

### 12.4 Panel-UI für Dependency-Management

```html
<!-- panel/js/components/plugin-dependencies.js -->
<template id="plugin-dependencies-template">
    <div class="plugin-dependencies">
        <h2 data-i18n="plugin-dependencies-title">Plugin Dependencies</h2>
        
        <table class="dependencies-table">
            <thead>
                <tr>
                    <th>Plugin</th>
                    <th>Required Version</th>
                    <th>Installed Version</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="dep in dependencies">
                    <td>{{ dep.name }}</td>
                    <td>{{ dep.version_constraint }}</td>
                    <td>{{ dep.installed_version || '—' }}</td>
                    <td>
                        <span class="status status-satisfied" v-if="dep.status === 'satisfied'">✓ Satisfied</span>
                        <span class="status status-missing" v-else-if="dep.status === 'missing'">✗ Missing</span>
                        <span class="status status-version-mismatch" v-else>⚠ Version Mismatch</span>
                    </td>
                    <td>
                        <button v-if="dep.status === 'missing'" @click="install(dep.name)">Install</button>
                        <button v-if="dep.status === 'version-mismatch'" @click="update(dep.name)">Update</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
```

---

## Acceptance Criteria

- [ ] `PluginDependencyResolver`-Klasse erstellt
- [ ] Version-Constraint-Checking (^, ~, exact)
- [ ] Dependency-Resolution für Plugins
- [ ] Auto-Install von fehlenden Dependencies
- [ ] Panel-UI für Dependency-Management
- [ ] Tests: Dependency-Resolution funktioniert
- [ ] Tests: Version-Constraint-Checking funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Zirkuläre Abhängigkeiten (A requires B, B requires A) | Hoch | Zyklus-Erkennung im DependencyResolver |
| Breaking Change für bestehende Plugins | Mittel | Dependencies optional |
| Auto-Install zu aggressiv | Mittel | Manual-Install nur, keine Auto-Install |

---

## Definition of Done

- [x] Mechanik implementiert — `Extension::checkDependencies()/checkConflicts()` + `ExtensionManager` (Abweichung: kein eigener Resolver-Klasse)
- [x] `VersionComparator` (=, ^, ~, >=, <=, zusammengesetzt), `VersionComparatorTest`
- [x] Aktivierungs-Blocking (422, Namen in der Nachricht) + cascading Deactivation
- [ ] **Entschieden dagegen** (nicht offen — Begründung unten)
- [x] Karten-Badge `status_incompatible` + deaktivierte Aktivierung; Ab-Lehnung toastet die API-Nachricht („Unmet dependencies: …“)
- [x] `VersionComparatorTest`, `ExtensionActivateFailureShapeTest`

---

## Nächste Schritte nach Done

- TASK-13: Plugin Settings UI (abhängig von PLUGIN-12)
- TASK-14: Theme System (unabhängig)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: PARTIAL.** Manifest-`dependencies`/`conflicts`; `checkDependencies()`/`checkConflicts()`/`isCompatible()` (`plugin.php`); `VersionComparator` (=, ^, ~, >=, <=, compound); Aktivierungs-Blocking + Cascading-Deactivation (`plugin-manager.php:233-249,326-345`); Tests: `VersionComparatorTest.php`.

**Offen:** Auto-Install fehlender Dependencies (aktuell nur Blockierung); Panel-UI; dedizierter DependencyResolver.

---

## Verifikation (2026-12-11, re-check — die Zeile schließt)

**Urteil: DONE, mit einer AC entschieden dagegen.**

- **Was existiert und gepinnt ist:** Manifest-`dependencies`/`conflicts`
  (install-Validator, Extension-only-Keys), `checkDependencies()`/
  `checkConflicts()`/`isCompatible()` mit `VersionComparator` (Test-Datei
  seit 2026-07), Aktivierung blockiert mit **422** und der Nachricht
  `Unmet dependencies: …` (Namen + Constraint), cascading Deactivation im
  Manager, und das Panel zeigt beides: inkompatible Karten tragen das
  Warn-Badge und einen deaktivierten Aktivierungs-Knopf
  (`routes/extensions.js`), und `activateExtension` toastet im Fehlerfall
  die API-Nachricht (`app.js:9185`, `err.message` aus dem Envelope —
  gemessen am Handler, nicht am Schirm).
- **Auto-Install fehlt nicht — es ist gegen das Produkt entschieden:**
  es gibt keine Install-Quelle. Decision 0006 (kein Marketplace) und 0031
  (Installation = ZIP-Upload des Admins, kein Remote-Katalog) lassen dem
  Core nichts, woraus er eine fehlende Dependency holen dürfte, und der
  Upload ist by design willkürliche PHP-Ausführung (QUALITY-10-
  Trust-Statement: „an installed package is code“). Auto-Install wäre
  Ausführung ohne die Zustimmung des Admins. Die Zeile verlangt ihn —
  das Produkt verweigert ihn aus seiner eigenen Sicherheitsarchitektur
  heraus; das ist hiermit entschieden und dokumentiert, nicht offen.
- **„Dedicated DependencyResolver“:** die Auflösungs-Mechanik lebt, wo die
  Pakete leben (`Extension` prüft gegen die aktive Menge, der Manager
  orchestriert Reihenfolge und Kaskade). Eine Extra-Klasse wäre ein Name,
  keine Funktion — verzeichnet als Abweichung von der Skizze.
- Diese Zeile ist eine reine Re-Check-Inversion (Doku, kein Code).
