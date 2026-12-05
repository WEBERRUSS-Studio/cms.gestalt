# JavaScript (Admin-Panel)

- **Vanilla JS, kein Framework, kein Build-Step** — Stand: 0× `var` in `panel/js/`.
- `const` als Default, `let` bei Wiederverwendung, **nie** `var`.
- Arrow-Funktionen für Callbacks.
- **`async/await` statt `.then()/.catch()`** — linearer Codefluss ist lesbarer.
- Kommentare im Code auf **Englisch** (verbindlich aus `SYSTEM.md` § Workflow).
- **Max. 30 Zeilen pro Funktion** — sonst aufteilen.

## Panel-Struktur

| Datei | Verantwortung |
| ------- | -------------- |
| `app.js` | Routes (`router.register("#/route", …)`) + Rendering |
| `api.js` | Fetch-Wrapper — **alle Pfade enden auf `.php`** |
| `store.js` | State + Subscribe-Muster |
| `router.js` | Hash-Routing (`#/…`) |
| `components/` | Wiederverwendbare UI (entryEditor, extensions, update_dashboard) |

- UI-Texte nur über `t('key')` (`i18n.js`); Icons über `icon('name', size)` (`icons.js`, lucide).
- Auth-State kommt von `panel/index.php` (`window.cms_is_logged_in`, `cms_username`, `cms_role`).

**Ehemals:** `.pi/rules/20-javascript.md`
