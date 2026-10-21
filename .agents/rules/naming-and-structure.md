# Naming & File Structure

## Benennung

| Was | Regel | Beispiel |
| ----- | ------- | ---------- |
| PHP-Datei | lowercase kebab-case | `core/utils/arr.php` |
| PHP-Klasse | StudlyCaps, Namespace `gestalt\` | `gestalt\Arr` |
| JS-Datei | lowercase kebab-case | `panel/js/api.js` |
| Test | `<ClassName>Test.php` | `tests/core/utils/ArrTest.php` |
| Methode | camelCase | `requirePermission()` |
| Comment | Satzanfang, **Warum** vor Was | `// Atomic write: temp file + rename` |

Abkürzungen nur etablierte (id, url, api).

## Struktur

- **One class per file** (PHP).
- **Tests spiegeln core:** `core/<dir>/<name>.php` → `tests/core/<dir>/<Name>Test.php`.
- **API-Endpunkte:** eine Datei pro Aktion in `api/<resource>/` (`index.php`, `show.php`, `create.php`, `update.php`, `delete.php`, …).
- Ein Endpunkt beginnt immer mit `require_once __DIR__ . '/../bootstrap.php';` (Class-Aliase statt `use`).

## Verifikation

`find core -name '*.php'` — Stand 2026-09-09: 100% lowercase-kebab.

**Ehemals:** `.pi/rules/10-naming-and-style.md` + `.pi/rules/10-file-structure.md`
