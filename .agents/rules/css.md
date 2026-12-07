# CSS & UI

- **Scoped styles, no CSS framework, no build step.**
- Admin panel: `panel/css/admin.css`; frontend: templates + styles under `site/templates/`.
- **4/8-px ladder** for spacing and radii — no arbitrary px values (audit tool: `penpot_snap_spacing`, or by hand).
- **Variable before literal** (Decision
  [0012](../decisions/0012-spacing-ladder-variables-and-optical-corrections.md)):
  token → ladder (`4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 …`) → named variable →
  literal only for an individual case and **with a measured-value comment**. A
  deviation from the measured board value to a ladder value is **named** in the
  audit; never bend it silently.
- **Optical corrections are not spacing:** negative margins from the design
  (`margin-left: -4px`, icon bleed, glyph compensation) are implemented
  **individually** (not into the `gap`/padding chain, not bent onto the grid);
  a pattern becomes a variable (`--optical-icon-bleed`), a single case may stay a
  literal — with the reason stated in the audit.
- **Dark/light** through CSS variables; the toggle lives in `panel/js/theme.js`.
- New panel UI components as their own section in `admin.css` (keep the prefix/convention of the surrounding blocks), logic in `panel/js/components/`.
- UI decisions (layout, tonality) are documented in `.agents/plans/` and `.agents/features/` — look there before re-implementing (those areas are workshop records, not shipped here).

**Formerly:** `.pi/rules/40-css-and-ui.md`
