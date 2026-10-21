# Content Format & i18n

## Content (Flat-File)

- **Pages:** Markdown in `content/<slug>/` (z. B. `content/02.about/page.md`).
- **Entries:** Markdown + YAML-Frontmatter in `content/collections/<collection>/<slug>.md`.
- **Blueprint** pro Collection: `_config.yml` (Felder, Typen, Defaults, Optionen) — Format: AGENTS.md §"Blueprint format".
- **Revisions:** `content/revisions/`; **Media:** `content/media/`; **Uploads:** `uploads/`.
- Frontmatter ist YAML, 2-SPACE-Indentation; Datumsfelder `YYYY-MM-DD`.

## i18n

- **Locale-Varianten:** `<slug>.<locale>.md` (z. B. `2024-01-15.news.en.md`); Default-Locale ohne Suffix.
- Site-Locales + Fallback: `site/config.php`; Erkennung/Rendering: `core/i18n/`.
- **Panel-Translation:** UI-Texte nur über `t('key')` (`panel/js/i18n.js`), Locale-Dateien in `site/translations/`.
- Frontend-Snippets nutzen dasselbe `t()` — keine hartkodierten UI-Strings in Templates.
- Neue Übersetzungstaste = in **allen** aktiven Locales ergänzt (sonst Fallback-Lücke).

**Ehemals:** `.pi/rules/40-content-format.md` + `.pi/rules/20-i18n.md`
