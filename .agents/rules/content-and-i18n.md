# Content format & i18n

## Content (flat file)

- **Pages:** frontmatter files in `content/<slug>/` (`index.md`; locale variants `index.<locale>.md`).
- **Entries:** frontmatter files in `content/collections/<collection>/<slug>.md` — fields in the `---` fence at byte 0, the Markdown body after the closing fence is the `content` field.
- **Blueprint** per collection: `_config.yml` (fields, types, defaults, options) — format: the project's agent instruction file, § "Blueprint format".
- **Revisions:** `content/revisions/`; **media:** `content/media/`; **uploads:** `uploads/`.
- Frontmatter is YAML, 2-space indentation; date fields `YYYY-MM-DD`.

## i18n

- **Locale variants:** `<slug>.<locale>.md` (e.g. `2024-01-15.news.en.md`); the default locale carries no suffix.
- Site locales + fallback: `site/config.php`; detection/rendering: `core/i18n/`.
- **Panel translation:** UI text only through `t('key')` (`panel/js/i18n.js`), locale files in `site/translations/`.
- Frontend snippets use the same `t()` — no hard-coded UI strings in templates.
- A new translation key is added in **all** active locales (otherwise: a fallback gap).

**Formerly:** `.pi/rules/40-content-format.md` + `.pi/rules/20-i18n.md`
