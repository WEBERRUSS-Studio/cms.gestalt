# JavaScript (admin panel)

- **Vanilla JS, no framework, no build step** — status: 0× `var` in `panel/js/`.
- `const` as default, `let` for reuse, **never** `var`.
- Arrow functions for callbacks.
- **`async/await` instead of `.then()/.catch()`** — a linear code flow is more readable.
- Code comments in **English** (binding; the project's own workflow rules say so).
- **Max. 30 lines per function** — otherwise split.

## Panel structure

| File | Responsibility |
| ------- | -------------- |
| `app.js` | routes (`router.register("#/route", …)`) + rendering |
| `api.js` | fetch wrapper — **every path ends in `.php`** |
| `store.js` | state + subscribe pattern |
| `router.js` | hash routing (`#/…`) |
| `components/` | reusable UI (entryEditor, extensions, update_dashboard) |

- UI text only through `t('key')` (`i18n.js`); icons through `icon('name', size)` (`icons.js`, lucide).
- Auth state comes from `panel/index.php` (`window.cms_is_logged_in`, `cms_username`, `cms_role`).

**Formerly:** `.pi/rules/20-javascript.md`
