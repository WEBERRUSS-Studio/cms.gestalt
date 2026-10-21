# 0012 — Zahlenwerte: Variable vor Literal, Ladder-Raster, optische Korrekturen einzeln

- **Status:** Accepted
- **Date:** 2026-10-01
- **Deciders:** user (Mandat) + agent

## Context

Bei der Übersetzung von Penpot-Boards in Templates entstehen zwei Fehler, die beide
als „Design-Parität" getarnt sind:

1. **Literal-Satz.** Gemessene Werte werden einzeln ins CSS geschrieben (`gap: 23px`,
   `margin: 7px`, `padding: 13px`). Das ist kurzfristig board-treu, langfristig
   unpflegbar: dieselbe Beziehung steht dann als zwölf Literale im Stylesheet, und
   eine Änderung der Beziehung erfordert zwölf Suchtreffer.
2. **Optische Korrektur wird als Abstand gelesen.** Penpot-Objekte sind teils mit
   negativem Margin definiert (`margin-left: -4px`, ein Icon ragt 2 px in seine
   Linie, ein Kreis steht bündig zur Textkante). Das ist **kein Abstand**, sondern
   ein Ausgleich von Glyph-Vorschub, Outline-Stärke oder Icon-Optik. Wer solche
   Werte in die Abstands-Kette einfügt (oder sie auf das Raster umbiegt), zerstört
   genau die Kalibrierung, die das Board zeigt.

Gleichzeitig gilt bereits `.agents/rules/css.md` (4/8-px-Ladder, keine willkürlichen
px-Werte) und die SOT-Regel (Werte werden gemessen, nicht geschätzt). Dieses
Decision Record verbindet beides zu einer entscheidbaren Reihenfolge.

## Decision

1. **Entscheidungsreihenfolge für jeden Zahlenwert** (bindend, in dieser Reihenfolge):

   | Stufe | Regel |
   | --- | --- |
   | 1 | **Token** — existiert ein passender Design-Token (`--gutter`, `--media-inset`, `--t-*`, `--f-*`), wird er verwendet. Kein Parallel-Wert zum Token. |
   | 2 | **Ladder** — kein passender Token, dann Rasterwert: `4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 · 40 · 48 …` (4/8-Grundrast, 6 und 12 als Feinrast für Dichte und Typo-Abstände). |
   | 3 | **Benannte Variable** — tritt ein Wert mehrfach auf (dieselbe Beziehung an mehreren Stellen), wird er zur Variable (Token oder Scope-Variable, z. B. `--meta-gap`, `$quoteGap`), definiert an **einer** Stelle. |
   | 4 | **Literal** — nur im individuellen Fall, **immer** mit Belegkommentar aus der Messung (`/* SOT: meta end 428 -> author 451 = 23 */`). Variable bleibt die erste Wahl. |

2. **Vom Board abweichende Ladder-Werte sind erlaubt, aber nicht still.** Ein
   gemessener 23-px-Abstand darf auf 24 px gesetzt werden — die Abweichung wird im
   Audit benannt (Board-Messwert, gewählter Wert, Begründung). Ebenso ist eine
   krumme Board-Zahl übernehmbar, wenn sie eine echte Beziehung ist. **Silent
   Umbiegen in beide Richtungen ist verboten.**

3. **Optische Korrekturen (negative Margins im Board) sind eine eigene Klasse:**
   - Sie werden **nicht** Teil der `gap`-/Padding-Kette und nicht auf das Raster
     gebracht (ein `-4px` ist kein „Abstand in die andere Richtung").
   - Sie werden **individuell** umgesetzt, bezogen auf das Korrigierte: Rand-Margin
     am betroffenen Element, `transform` am Glyph, einseitiger Padding-Abzug.
   - **Muster → Variable:** tritt dieselbe Korrektur mehrfach auf, wird sie benannt
     (`--optical-icon-bleed: -4px`) und zentral definiert.
   - **Sonderfall → Literal:** eine Korrektur, die nur an einem Element Sinn hat,
     darf hart kodiert bleiben — mit Messwert-Kommentar. Variable bleibt trotzdem
     die erste Wahl.
   - Sie erscheinen im Audit als **eigene Zeilen** (Element, Board-Wert, Korrektur,
     Begründung). Ein negativer Margin ohne Begründung im CSS gilt als Indiz dafür,
     dass er für einen echten Abstand gehalten wurde.

4. **Content ist davon unabhängig und bleibt streng:** kein harter Content im
   Markup, keine erfundenen Zahlen für Sensor-/Live-Werte (Platzhalter statt
   Schätzung). Diese Regel handelt **Design-Zahlen**, nicht Inhalte.

## Consequences

- `penpot-to-gestalt` § Spacing-Ladder und `gestalt-template` § 2.7 operationalisieren
  die Reihenfolge; `.agents/rules/css.md` verweist darauf.
- Audits bekommen zwei Pflichtzeilen: **Ladder-Abweichungen** (Board-Wert →
  gewählter Wert) und **optische Korrekturen** (Element → Korrektur → Grund).
- Wo ein Ladder-Wert wiederkehrt, entsteht ein neuer Token — das Token-Set wächst
  bewusst, statt dass Literale verdauen.
- Verifikation: `penpot_snap_spacing` (Audit-Tool) bleibt nützlich, ist aber keine
  Freigabe — eine Abweichung muss weiterhin benannt sein.

## Alternatives (briefly)

- **Alle gemessenen Werte als Literal** — verworfen: board-treu für einen Tag,
  unpflegbar danach; Beziehungen sind nicht änderbar, ohne das Stylesheet neu zu
  lesen.
- **Alles zwanghaft auf 4/8** — verworfen: zerstört optische Kalibrierung
  (Icon-Bleed, Letter-spacing, Zeilenhöhen sind per Definition nicht rasterförmig).
- **Negative Margins wie Abstände behandeln** — verworfen: verschiebt die ganze
  Kette und erzeugt Diff-Artefakte, die dann als „Rasterizer-Problem" missdeutet
  werden (siehe Geometrie-Beweis in `penpot-to-gestalt`).
