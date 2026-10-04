# Audit — E31 Globals-Interface, Bewertungsrunde + Iteration (2026-10-04)

Zweite Bewertungsrunde nach E20/E23. **Repo:** Core-first in `cms.gestalt`
(`panel/**` ist Core, Decision 0002) → Forward-Sync in den Snapshot.

Rolle: Senior UX Engineer (Panel) + Backend Engineer (Core).

## Harness (gemessen, nicht angenommen)

Lokale `php -S`-Instanz des Core-Worktrees, Fixture-Collection `contact`
(`type: globals`, 16 Felder, 4 Sektionen, 2 structure-Felder) aus dem Snapshot,
vier Rollen (admin/redakteur/autor/mitarbeiter). `site/config.php` und die
Fixture sind git-ignoriert, nie committet.

**Harness-Falle, benannt:** der erste Lauf lief mit `router.php`. Das sucht
`index.php` im Anfragepfad und trifft `api/collections/index.php` — jede
`show.php` wurde also durch die Liste ersetzt. Folge: leeres Formular, rohe
i18n-Keys (`globals.no_entry`, `page.globals`) als sichtbarer Text. Das war ein
**Harness-Artefakt, kein Panel-Defekt** — ohne Router liefen die Endpunkte
richtig, und die Keys existieren in `panel/translations/{en,de}.json`. Messung
ohne Router wiederholt; die drei "Befunde" sind zurückgenommen.

## Severity-Liste (gemessen, admin, 1440 × 900, hell)

| # | Befund | Messung | Severity |
|---|---|---|---|
| **S1** | **structure-Felder sind im Globals-Formular nicht bearbeitbar** | beide structure-Felder: `data-structure-fields="[]"`, **0 Blocks**, nur „+ Add Block". Wurzel im Kern gemessen: `makeFieldDefinition()` führt keinen `fields`-Schlüssel, `formSchema()` hat keinen `structure`-Zweig — die im Blueprint deklarierten Unterfelder (`label`, `url`) erreichen kein Formular | **hoch** |
| **S2** | **Save eines structure-Blocks schlägt fehl** | Block angelegt, gefüllt, Save → Status **„Validation failed."** (`globals-save-status err`). Der Save sammelt Controls über `control.name`; structure-Controls heißen `social_items[0].label` → ein flacher Schlüssel statt Array | **hoch** |
| **S3** | **Labels stehen außerhalb der Typo-Leiter** | `.form-field label` hat keine eigene Größe und erbt 16 px: **Label 16/300 > Sektionstitel 15/500 > Wert 14/300**. Das lauteste Element eines Feldes ist seine Metadaten-Zeile. Panel-weit gemessen, nicht nur Globals (Seiten-Editor `#/pages/home`: 12 Labels 16/300 bei Inputs 14/300) | mittel |
| **S4** | **Components-Tabelle schiebt die Seite bei 390 px quer** | `docScrollWidth 451` bei 390 → **61 px Quer-Overflow**; Tabelle 435 px (Min-Content der File-Spalte) | mittel |
| — | zurückgenommen (Harness-Artefakt) | „field help wird nicht gerendert" — nach sauberem Neuladen: **5 `.help-text`** im Formular, `aria-describedby` gesetzt. Mein erster Zähler lief auf einem stale DOM | — |
| — | zurückgenommen | „Required-Marker ohne Auszeichnung" — gemessen: `span.required` **16/700 #c0392b**, deutlich abgesetzt | — |

## Umsetzung (Core)

1. **`core/entries/blueprint.php`** — `makeFieldDefinition()` behält `fields`;
   `formSchema()` bekommt einen `structure`-Zweig, der die Unterfelder über
   dasselbe Feldwerkzeug normalisiert und als **JSON-Liste** ausgibt
   (`name/type/label/fieldType/required/default`, `options` bei select).
   Liste ist Pflicht: das Panel iteriert `structureFields.forEach()` — ein
   assoziatives Array kodiert als Objekt und die Schleife läuft nie.
2. **`panel/js/app.js`** — `collectGlobalsFormData()`: klappt
   `field[index].sub`-Namen zu Arrays von Objekten zurück und verwirft Blöcke,
   deren Werte alle leer sind (eine leere Zeile ist kein Inhalt).
3. **`panel/css/admin.css`** — `.form-field label` auf die Leiter:
   `--font-size-base` (13 px) + 500. Panel-weit, weil der Defekt panel-weit
   gemessen ist; eine Globals-only-Regel hätte zwei Label-Größen in ein Panel
   gesetzt.
4. **`panel/css/admin.css`** — `.components-table { table-layout: fixed }` +
   `overflow-wrap: break-word` in den Zellen.

## Abnahme, gemessen

| Prüfpunkt | vorher | nachher |
|---|---|---|
| structure-Unterfelder im Formular | `[]`, 0 Blocks | **2 Unterfelder** (`label`, `url`); Add Block rendert `input[name="social_items[0].label"]` (text) und `…[0].url` (url), je 35 px |
| Save eines Blocks | „Validation failed." | **„Saved"**, Klasse `ok` |
| Leiter 1440 | 18 / 15 / **16/300** / 14 / 13 | 18/500 · 15/500 · **13/500** · 14/300 · 13/300 |
| Quer-Overflow 390 | **61 px** (docScrollWidth 451) | **0 px** (docScrollWidth 390), Tabelle 358 px |
| Feld-Grid | 537 + 537 @1440 | 537 + 537 @1440, **1 Spalte 316 px @390** |
| help-Texte | 5 | 5 (unverändert, war nie kaputt) |
| Konsole | — | **0 JS-Fehler** (1440 hell/dunkel, 390 hell/dunkel) |
| Suite (Core) | 1302 / 3107 / 0 | **1310 / 3146 / 0** (neu: `BlueprintStructureSchemaTest`, 8 Tests / 39 Assertions) |

## Neuer Befund aus der Abnahme — **nicht gefixt, als Folgetask benannt**

Der Save speichert jetzt, aber der Wert kommt falsch zurück:

```
storedType: "string"   storedJSON: "\"[object Object]\""   renderedBlocks: []
```

Der structure-Wert liegt als **String** `"[object Object]"` in der Entry und
rendert beim Wiederöffnen **0 Blocks**. Ein direkter API-POST mit
`social_items: [{label, url}]` läuft ebenfalls durch und hinterlässe denselben
String — die **Speicherung von Array-Feldwerten** ist also Kern-seitig kaputt,
für jede Collection und jedes structure-Feld, nicht nur Globals. Das ist ein
eigener Core-Task (Datenformat der Feldwerte) mit eigenen Tests; hier halfway
zu reparieren wäre ein ungemessener Flächenumbau in einem PR, der für Labels
und Formular-Payload steht.

## Evidenz

| Datei | Inhalt |
|---|---|
| `01-globals-1440-light.png` | Ist (Labels 16 px, structure-Felder leer) |
| `02-globals-1440-dark.png` | Ist, Dark Mode |
| `03-globals-390-dark.png`, `04-globals-390-light.png` | Ist Mobile (Quer-Overflow sichtbar) |
| `05-globals-1440-light-after.png` | Nachher (Leiter 13/500, Blöcke mit Unterfeldern) |
