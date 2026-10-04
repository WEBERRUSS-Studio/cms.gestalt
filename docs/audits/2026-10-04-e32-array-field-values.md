# Audit — E32 Array-Feldwerte gehen beim Speichern verloren (2026-10-04)

Aus E31. Befund dort: der Save meldet „Saved", der Wert kommt als String
`"[object Object]"` zurück und rendert 0 Blocks.

Rolle: Backend Engineer (Core). Repo: `cms.gestalt` (Core-first) → Forward-Sync.

## Der Rundlauf, gemessen — es waren drei Brüche, nicht einer

Gemessen in einer `php -S`-Instanz des Core-Worktrees mit der
Globals-Collection `contact` (2 structure-Felder) und echtem Panel-Login.

| # | Bruch | Messung |
|---|---|---|
| **1** | **Transport** | `Api.post()` baut `FormData` und macht `formData.append(key, data[key])`. FormData kann nur Strings: ein Array von Blocks wird beim Anhängen stringifiziert → **`"[object Object]"`**. `postJson()` (JSON body) existiert, wird von `updateEntry()` aber nicht benutzt |
| **2** | **Validierung** | `Blueprint::validateField()` hat Zweige für `tags`, `blocks`, `markdown` — aber **keinen für `structure`**. Der `default`-Zweig ist `validateDefaultType` → „must be a string". Gemessene API-Antwort auf einen gefüllten Block: `400` mit `social_items: Social Media (Label + Link) must be a string.`, `legal_items: Rechtsseiten (Label + Link) must be a string.` — ein gefüllter Block konnte also **nie** gespeichert werden |
| **3** | **Speicher** | `Entry::save()` schrieb Feldwerte mit `implode(', ', $value)`. Für eine Liste von Arrays ergibt das **„Array, Array"** (plus PHP-Notice) — Inhalt verloren, Save meldet Erfolg |

Dazu die Leseseite: `toArray()` gab structure-Felder als Rohtext zurück →
Panel rendert **0 Blocks** aus einem tatsächlich gefüllten Feld.

## Umsetzung

1. **`panel/js/api.js`** — `post()` serialisiert Nicht-Scalar-Werte als JSON.
   FormData kann sonst nur das `String()` eines Objekts senden.
2. **`api/entries/update.php`** — ein structure-Feld wird array-valued
   deklariert; kommt es als JSON-String, wird es zurück in eine Liste decoded.
   Kaputtes JSON → `400`, nicht „speichern was da ist".
3. **`core/entries/blueprint.php`** — `validateStructureType()`: eine Liste von
   Blocks, jeder Block eine Objektliste der deklarierten Unterfelder,
   `required` pro Unterfeld geprüft. `structure` hängt nicht mehr im
   `default`-Zweig.
4. **`core/entries/entry.php`** — `encodeFieldValue()`: flache Skalar-Listen
   (tags) bleiben kommagetrennt wie bisher; verschachtelte Werte gehen als JSON
   ins Entry-File. `toArray()` decoded structure-Text zurück zur Liste
   (analog dem bestehenden `tags`-Zweig).

## Abnahme, gemessen

| Prüfpunkt | vorher | nachher |
|---|---|---|
| API-Antwort auf gefüllten Block | **400** `must be a string` | **`Saved`**, Status-Klasse `ok` |
| Stored im Entry-File | `"[object Object]"` / „Array, Array" | `[{"label":"Instagram","url":"https://instagram.com/weberruss"}, …]` |
| Blocks nach Reload im Panel | **0** | **3**, Wert des editierten Blocks erhalten (`url=https://instagram.com/weberruss`) |
| API-Lesesicht | `typeof "string"` | `Array` mit 3 Objekten |
| Flat-Liste (tags) | `a, b, c` | `a, b, c` (Regessionsschutz im Test) |
| Suite (Core) | 1310 / 3146 / 0 | **1316 / 3167 / 0** (neu `StructureFieldRoundtripTest`, 6 Tests / 21 Assertions) |

## Non-Vakuität

Der neuen Tests ist nicht vakuous: vor dem Fix lief dieselbe Eingabe durch
`validateDefaultType` und produzierte `must be a string` — der Test assert
ausdrücklich `assertStringNotContainsString('must be a string', …)` und
`list of blocks`. Ohne den `structure`-Zweig fällt er.

## Harness-Fallen, benannt

* `auth.php:170` erzwingt Passwortwechsel, wenn der User keinen
  `password_changed_at` hat — ohne dieses Feld blockiert **jede** Schreib-API
  mit „A password change is required…". Das sah aus wie ein Defekt der
  Entry-API, ist aber die Security-Regel.
* Die Panel-Route `#/change-password` wirft einen zurück, solange der Zwang
  steht; CSRF-Token rotieren pro Request, ein von Hand gebauter Fetch verliert
  ihn — die Panel-Formular-Route ist der belastbare Weg.
* Passwort-Policy verlangt Großbuchstaben; der erste Wechsel scheiterte daran.
