# Naming & file structure

## Naming

| What | Rule | Example |
| ----- | ------- | ---------- |
| PHP file | lowercase kebab-case | `core/utils/arr.php` |
| PHP class | StudlyCaps, namespace `gestalt\` | `gestalt\Arr` |
| JS file | lowercase kebab-case | `panel/js/api.js` |
| test | `<ClassName>Test.php` | `tests/core/utils/ArrTest.php` |
| method | camelCase | `requirePermission()` |
| comment | sentence start, **why** before what | `// Atomic write: temp file + rename` |

Abbreviations only established ones (id, url, api).

Class names in packages: module classes live in `gestalt\` like Core — a module's identity
is its directory and the registry's class-name refusal, never its namespace, and
`ModuleRegistry` refuses a colliding basename (Decision [0040](../decisions/0040-module-identity-is-physical-not-namespaced.md)); extension packages may carry their own
vendor namespace (`PasswordGate`) because they are standalone. No private per-module
namespaces.

## Structure

- **One class per file** (PHP).
- **Tests mirror core:** `core/<dir>/<name>.php` → `tests/core/<dir>/<Name>Test.php`.
- **API endpoints:** one file per action in `api/<resource>/` (`index.php`, `show.php`, `create.php`, `update.php`, `delete.php`, …).
- An endpoint always begins with `require_once __DIR__ . '/../bootstrap.php';` (class aliases instead of `use`).

## Verification

`find core -name '*.php'` — as of 2026-09-09: 100% lowercase-kebab.

**Formerly:** `.pi/rules/10-naming-and-style.md` + `.pi/rules/10-file-structure.md`
