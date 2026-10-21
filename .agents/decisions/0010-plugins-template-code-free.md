# 0010 — Plugins liefern Verhalten ohne Template-Code

- **Status:** Accepted
- **Date:** 2026-09-29
- **Deciders:** user (Mandat) + agent

## Context

Die Studio-Frontpage brauchte responsive Bilder (srcset/Ladder, `sizes`, Cover-Crop).
Die erste Umsetzung (weberruss.studio) landete als Custom-Helper in
`site/pictures.php` plus Custom-Helper-Aufrufen in den Templates. Das ist ein
zweiter Code-Pfad außerhalb des Plugin-Systems: Die Logik ist in keinem anderen
Projekt wiederverwendbar, und die Templates akkumulieren Plugin-spezifisches PHP,
das beim Deaktivieren des Plugins kaputte Seiten ergibt. Das image-variants-Plugin
(`weberruss.studio/www/plugins/image-variants`) zeigt die Alternative bereits:
es liefert responsive Bilder vollständig über den `page.html`-Filter, die
Templates bleiben plain. Dieses Muster wird jetzt zur Regel.

## Decision

1. **Zero Template Code.** Ein Plugin muss sein komplettes Verhalten über
   Hooks + Konfiguration bereitstellen. Konsument-Projekte schreiben
   **plain Markup** — kein Plugin-Helper in Templates. Wenn ein Template einen
   Plugin-spezifischen Funktionsaufruf bräuchte, ist das ein Designfehler des
   Plugins, kein Feature des Templates. Die einzigen Ausnahmen sind Core-Helper
   (`entry(...)`, `url(...)`, …) und bewusst als Core verankerte Features.
2. **Config owns the project values.** Alle projekteigenen Werte — URLs,
   Pfade, Class-Namen, Breakpoints, `sizes`-Ausdrücke, Qualitätsstufen — liegen
   in der Plugin-Konfiguration (`config.json` / Site-Config), **nie** in der
   Plugin-Quelle. Projektwerte in der Quelle sind der direkte Widerspruch zu
   Portabilität (Vorgabe seit image-variants, Changelog 0.0.2).
3. **Delivery über die bestehenden Hooks** (`core/events/hook-names.php`):
   - `page.html` — Filter auf dem kompletten HTML-Response (Markup-Aufwertung,
     z. B. plain `<img>` → `<picture>` + srcset),
   - `content.markdown` — Filter auf gerendertem Markdown pro Feld,
   - `blueprint.field-type.register` — neue Feldtypen ohne Template-Änderung,
   - `file.*`-Lifecycle — abgeleitete Artefakte (Varianten, Crops) folgen
     Upload/Rename/Delete automatisch,
   - `cms.plugins_loaded` — Defaults setzen, eigene Config anlegen.
4. **Portabilität ist ein Testkriterium.** Ein Plugin ist nur dann generisch,
   wenn es sich in einem *anderen* cms.gestalt-Projekt installieren und
   **ohne Template-Änderung** (reine Config) betreiben lässt. Site-spezifische
   Plugins dürfen in den Site-Repos leben (z. B. `weberruss.studio/www/plugins/`),
   aber ihre Architektur muss so bleiben, dass das Generische später in den
   Core-Master überführt werden kann.
5. **Fehlende Mechanik → Core erweitern, nicht Templates häkeln.** Wenn ein
   Verhalten nur mit Template-Code erreichbar wäre, fehlt ein Hook bzw. eine
   Core-Funktion: dann ist das ein Core-PR (feature branch → PR → `main`),
   und das Plugin nutzt den neuen Hook.

## Consequences

- Templates werden stabil und austauschbar: Plugins lassen sich aktivieren,
  deaktivieren, ersetzen — die Seiten bleiben lesbar (Fallback: plain Markup
  ohne Aufwertung statt kaputtem HTML).
- Plugins werden portierbar und reviewbar: Die gesamte projektweite Wirkung
  eines Plugins ist in seinen Hooks + seiner Config ablesbar, nicht verstreut
  in fremden Templates.
- Der `page.html`-Filter parst jede Antwort — Plugins müssen das als Kosten
  akzeptieren (Tag-Limits, Idempotenz: bestehendes `<picture>`/schon
  aufgewertetes Markup bleibt unberührt) oder gezielt deaktivierbar sein.
- Die Abgrenzung "generisch vs. site-spezifisch" wird an der Portabilität gemessen,
  nicht am Bauchgefühl — Abgrenzungsfragen bleiben aber Decisions (siehe
  `core-separation.md`).
- Bestehende Custom-Helper in Sites (z. B. `site/pictures.php` im Studio) sind
  Migrationskandidaten: ihr Verhalten wandert ins (bestehende oder neue) Plugin,
  die Templates werden plain, der Helper wird gelöscht.

## Alternatives (briefly)

- **Template-Helper pro Plugin** (Status quo im Studio) — verworfen: doppelter
  Code-Pfad, keine Wiederverwendung, Templates kuppeln an Plugin-APIs.
- **Alles in den Core** — verworfen: Core bläht sich auf um Nischenfeatures;
  die Hook-/Config-Architektur ist genau dafür da (siehe `core-separation.md`).
- **Data-Attribut-Protokoll als Pflicht im Markup** — verworfen als *Pflicht*:
  Attribut-Protokolle sind als *Option* in der Config umschaltbar sinnvoll
  (explizite Slots), aber die Default-Lösung bleibt klassen-/config-gesteuert,
  damit das Markup wirklich plain bleibt.
