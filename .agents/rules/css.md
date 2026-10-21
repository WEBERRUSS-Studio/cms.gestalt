# CSS & UI

- **Scoped Styles, kein CSS-Framework, kein Build-Step.**
- Admin-Panel: `panel/css/admin.css`; Frontend: Templates + Styles unter `site/templates/`.
- **4/8-px-Ladder** für Abstände und Radien — keine willkürlichen px-Werte (Audit-Tool: `penpot_snap_spacing` / manuell).
- **Variable vor Literal** (Decision
  [0012](../decisions/0012-spacing-ladder-variables-and-optical-corrections.md)):
  Token → Ladder (`4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 …`) → benannte Variable →
  Literal nur individuell und **mit Messwert-Kommentar**. Eine Abweichung vom
  gemessenen Board-Wert auf einen Ladder-Wert wird im Audit **benannt**, nie still
  umbiegen.
- **Optische Korrekturen sind keine Abstände:** negative Margins aus dem Design
  (`margin-left: -4px`, Icon-Bleed, Glyph-Ausgleich) werden **einzeln** umgesetzt
  (nicht in die `gap`-/Padding-Kette, nicht aufs Raster gebogen); Muster werden zur
  Variablen (`--optical-icon-bleed`), Einzelfälle dürfen Literal bleiben — mit
  Begründung im Audit.
- **Dark/Light** über CSS-Variablen; Toggle in `panel/js/theme.js`.
- Neue UI-Komponenten im Panel als eigene Sektion in `admin.css` (Prefix/Konvention der umliegenden Blöcke beibehalten), Logik in `panel/js/components/`.
- UI-Entscheidungen (Layout, Tonality) sind in `.agents/plans/` und `.agents/features/` dokumentiert — vor Neuimplementieren dort nachschlagen.

**Ehemals:** `.pi/rules/40-css-and-ui.md`
