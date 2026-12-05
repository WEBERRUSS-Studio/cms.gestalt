# Core, Modules, Extensions

Drei Säulen (Decision [0031](../decisions/0031-name-the-layers-core-modules-extensions.md), Concept: `project.md` § Three Pillars). **Status:** alle drei Ebenen existieren — `core/` trägt die Mechanik einschließlich der Runtime beider Paket-Ebenen (`core/modules/`, `core/extensions/`), `modules/` die Domänen, `extensions/` das Hook-Verhalten; das Content-Domänen-Bündel liegt noch in `core/` (PILLAR-04) — die Benennungsregeln unten gelten für jede neue Datei ab sofort.

## Die Ebenen

- **Core** (`core/`): Mechanik — Parsen, Routing, Discovery, Regystries, Event-Bus, Security, Cache, i18n, Logging, Template, Update, und die **Runtime** von Modules und Extensions. Test, ob eine Klasse Core ist: *wäre sie für ein System mit anderen Content-Typen nützlich?* Core referenziert **kein** Modul und **keine** Extension beim Namen — auch nicht als Default; gebündelte Defaults stehen als Config-Liste (`site/config.example.php`), nie als Konstante im Code (Muster Decision 0021).
- **Modules** (`modules/<slug>/`): diskrete Domänen nach dem Co-location-Prinzip — Datenmodell, Blueprints/Content-Strukturen, Helpers, Templates in einem Verzeichnis, Manifest `module.json`. **Eine Schicht, die ein Datenmodell oder Content-Strukturen definiert, ist ein Modul.** Das Content-Bündel (Page/Entry/Collection/Blueprint/Search/Revision/Trash) ist *eine* Domäne → ein Modul `modules/content/`, niemals in sich referenzierende Teil-Module.
- **Extensions** (`extensions/<slug>/`): querschnittliches Verhalten ausschließlich über Hooks + Config (Decision 0010 bleibt, nur umbenannt), Manifest `extension.json`. Eine Extension definiert **kein** Datenmodell, **keine** Blueprints, **keine** Content-Strukturen. Eigene Helper-Endpoints sind erlaubt, wenn sie nur Hook-Verhalten bedienen (Muster: `password`-Gate).

## Die Einweg-Regeln

- Core → kein Paket mit Namen; Packages → Core-Klassen ja, Interna anderer Packages nein.
- Kein Modul referenziert ein anderes Modul; keine Extension greift in Modul-Interna. Die **öffentlichen Modell-Klassen von `modules/content/` sind Contract, nicht Interna** — der Event-Bus übergibt sie den Listeners.
- Registry-Mechanik ist Core; registriert wird von außen.
- Verlassen einer Ebene → nie still: Abgrenzungsfall (gehört das Feature in Core?) → Decision Record.

## Was ein Agent anfassen darf

- Neue Features: **nur** neue Dateien unter `modules/` oder `extensions/`.
- Ein Core-Change, den ein Feature erzwingt, ist ein eigener Core-PR (meist: ein Hook fehlt) — nie im Feature-Commit.
- Die Regeln sind erst erfüllt, wenn sie getestet sind (PILLAR-05: `CoreBoundaryTest` macht sie ausführbar; Rule-Dateien sind Advisory, der Test ist die Grenze).

## Systemcode der Ebenen ist Core

Die Runtime von Modules und Extensions (`core/modules/`, `core/extensions/`) ist Core: sie kennt die *Form* eines Pakets (Manifest, Validator, Discovery), nie einen konkreten Slug. Installation beider Paketarten: ein ZIP-Pfad, ein Panel-Screen, Art aus dem Manifest (`module.json` vs `extension.json`); ein Update löscht nie ein installations-eigenes Paket (Decision 0025). Kein Marketplace — Mechanik gelöscht, nicht deaktiviert (Decision 0006, geändert durch 0031).

**Ehemals:** `.pi/rules/50-core-separation.md` — **geändert:** Drei-Säulen-Vokabular, Core-test, Content-Bündel-Regel, Agent-Boundary (Decision 0031, 2026-12-04).
