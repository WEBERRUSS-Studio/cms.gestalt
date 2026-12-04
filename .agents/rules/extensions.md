# Extensions

Erweiterungen der Extensions-Säule (Decision [0031](../decisions/0031-name-the-layers-core-modules-extensions.md)). **Übergangs-Status:** bis PILLAR-03 heißt die Ebene physisch `extensions/`, das Manifest `extension.json` und die Panel-Beschriftung „Extensions" — was hier `extension*` heißt, ist der beschlossene Stand; neue Dateien folgen ihm nicht blind, sondern der Task, der die Umbenennung trägt.

- **Installation: ZIP-Upload** im Panel oder manuelles Kopieren nach `extensions/`. **Kein Marketplace, keine Mechanik dazu** — Decision 0006, geändert durch 0031: die Marketplace-Klassen, Endpoints, Config-Keys und Panel-Views werden gelöscht, nicht deaktiviert. Ein `marketplace_*`-Schalter darf nicht wiederkehren.
- **Anatomie:** Verzeichnis `extensions/<slug>/` mit:
  - `extension.json` — Manifest (name, slug, version, gestalt_min_version, Hooks …), validiert per `ManifestValidator` (ein Validator für beide Paketarten; die Art entscheidet das vorhandene Manifest: `extension.json` vs `module.json`)
  - `index.php` — Bootstrap, prozedural (keine Klassen auf Paketebene): Lifecycle-Funktionen `{slug}_activate` / `{slug}_deactivate` / `{slug}_uninstall`, aufgerufen vom generischen Dispatch (`function_exists` auf den abgeleiteten Namen); eigene Bibliotheken namespaaciirt in `lib/` (Muster: `password`)
- **Grenze der Ebene:** eine Extension liefert Verhalten über Hooks — **kein Datenmodell, keine Blueprints, keine Content-Strukturen** (das ist ein Modul, `core-separation.md`). Eigene Helper-Endpoints nur für Hook-Verhalten (Muster: `password`).
- **Lifecycle:** Discovery (Scan von `extensions/`) → Aktivierung/Deaktivierung (pro User) → Hooks via Event-Bus; Hook-Funktionen `{slug}_{hook}`.
- **Sicherheit:** ZIP-Validierung vor Extraktion; Trust-Modell: `../docs/extension-security.md` (Dokument folgt der Umbenennung mit PILLAR-03).
- **Konfiguration:** Extension-Config in `extensions/.settings.json` (pro Installation, git-ignoriert) und `extensions.*` in der Site-Config; `extensions.verified` ist die eine getrackte Config-Liste (Decision 0021) — Core kennt keine Slugs als Konstante.

## Zero Template Code (Decision 0010) — bindend, jetzt für Extensions

- **Templates bleiben plain.** Verhalten einer Extension muss vollständig über Hooks + Konfiguration erreichbar sein (`page.html`, `content.markdown`, `blueprint.field-type.register`, `file.*`-Lifecycle, `cms.extensions_loaded` — Registry: `core/events/hook-names.php`). Kein Extension-Helper in Templates; Fallback ohne Extension = unverändertes plain Markup, nie kaputtes HTML.
- **Config owns the project values.** Projektwerte (URLs, Pfade, Class-Namen, Breakpoints, `sizes`, Qualitäten) liegen in `config.json`/Site-Config — nie in der Extension-Quelle. Das macht Extensions portierbar über Projekte.
- **Portabilität ist Testkriterium.** Generisch = in einem anderen cms.gestalt-Projekt ohne Template-Änderung (reine Config) betreibbar. Site-spezifische Extensions leben in den Site-Repos, ihre Architektur bleibt Core-fähig. Abgrenzungsfragen → Decision Record.
- **Fehlende Mechanik → Core-PR,** nicht Template-Code: Wenn ein Verhalten nur mit Template-Code erreichbar wäre, fehlt ein Hook.
- **Workflow:** Skill `.agents/skills/gestalt-extension/` (wird mit PILLAR-03 zu `gestalt-extension`) operationalisiert Anatomie, Hook-Nutzung, Config-Schema, Tests, Versionierung und Packaging.

## Switch, surface, documentation (Decision 0019) — bindend

- **Deactivated = inert.** Nur die Extension selbst erreicht ihr `lib/`. Kein Template und keine andere Extension ruft eine Extension-Bibliothek direkt auf — die Aktivierung ist der Contract, nicht die Dekoration. Benötigt Markup einen Extension-Wert, liefert ihn die Extension (Endpoint + über `page.html` injizierter Loader, Ziel-Element per Selector in der Config) oder es fehlt ein Hook → Core-PR.
- **Gate-Status je Endpoint ist eine Regel.** Ob das Password Gate einen Extension-Endpoint abdeckt, entscheidet eine Config (`public_paths` in `Gate::enforce()`) — nicht die Frage, ob zufällig `loadActivated()` geladen wird. Status steht in der Extension-README.
- **Secrets sind keine Content-Felder.** Panel-Felder schreiben in versionierten Content; Credentials leben in der gitignorierten lokalen Config oder einer Umgebungsvariable. Ein Config-Default darf nie einen eingebauten Schlüssel versprechen.
- **Doku ist Teil der Extension.** README je Paket: Was es tut (erster Satz = Summary, die Panel-Karte zeigt es an), Installation, Config-Referenz (Schlüssel, Typ, Default, wo ändern), genutzte Hooks, Endpoints + Gate-Status, CLI, bekannte Grenzen — dazu `changelog.md`, `license`, `gestalt_min_version`. Ohne das ist eine Extension nicht veröffentlichbar. **Door:** `tests/core/extensions/BundledExtensionManifestTest.php` failt jedes `extensions/*`-Verzeichnis (heute: `extensions/*`), dem `README.md` oder `changelog.md` fehlt (C38, 2026-10-31).
- **Keine zweite Generation, kein toter Schalter, kein Drift.** Mechanik erweitern statt parallelisieren; jeder Config-Schalter in beiden Zuständen getestet oder gelöscht; Manifest-Felder ohne Code entfernt; `version`-Bump + Changelog-Zeile gehören in denselben Commit wie die Änderung. **Door:** dieselbe Test-Datei.
- **Portabilität wird gemessen.** Grep nach Projekt-Wörtern in `lib/`+`hooks/` ist leer, und der Nachweis gelingt auf einer **Frischinstallation** — Aktivierung liegt pro Installation in `extensions/.settings.json` (git-ignoriert), eine Messung auf einem provisionierten Host beweist über eine Installation nichts.

**Ehemals:** `.pi/rules/60-extensions.md` — **geändert:** Marketplace-Betrieb entfernt (Decision 0006); Zero-Template-Code-Regel ergänzt (Decision 0010); Switch-/Gate-/Doku-Contract ergänzt (Decision 0019); Tür für Doku- und Versions-Disziplin ergänzt (C38, 2026-10-31); **2026-12-04:** Umbenennung `extensions.md` → `extensions.md`, Vokabular und Marketplace-Löschung nach Decision 0031.
