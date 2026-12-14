# PHP standards

- **PHP ≥ 8.3** (the floor, raised 2026-12-11 — QUALITY-45; the agent container runs 8.5.13, the CI matrix executes 8.3 + 8.4). `declare(strict_types=1);` in **every** file — status: 58/58.
- **PSR-12.** Autoloading: PSR-4 `gestalt\` → `core/` (`composer.json`) plus the custom fallback `core/autoloader.php` (lowercase-file support).
- **Max. 50 lines per method** — split the longer ones. The gate (`tests/core/CodeLengthRuleTest.php`) counts named bodies only: anonymous callbacks are not measured. The hole is kept deliberately and was measured 2026-12-14 (QUALITY-65): 2 closures over the limit in `core/` and `modules/` (largest 78 lines), a hidden mass of 134 lines — all call-site arguments, not units someone navigates to. If logic ever moves INTO closures, the exception sentence and these numbers are the place the choice gets reopened.
- Keep nesting flat (target ≤ 3 levels below the signature).
- Utility classes (`Arr`, `Str`, `Html`, `YamlParser`, …) are **static**; stateful services go through helper functions (`core/helpers.php`).
- **No frameworks** (no Laravel/Symfony) — plain PHP, Composer only for dev tooling.
- API responses: `Response::json([...])`; auth: `Auth::require()`/`requirePermission()`; mutations: `Csrf::validate()`.
- Comments and docblocks in **English** (binding; the project's own workflow rules say so — that instruction file is a workshop record, not shipped here).

## Tests (TDD)

- PHPUnit 10.5 — `php vendor/bin/phpunit` from the project root.
- **Test-first:** the failing test first, then the implementation, then green.
- `assertSame`/`assertTrue`/`assertFalse`; methods `testMethodDescribesScenario()`.
- Container without mbstring: the polyfills belong in `tests/bootstrap.php`.
- **One test run never writes into versioned content:** in tests `CONTENT_DIR` points at a scratch copy under `tests/tmp/content/` (Decision [0014](../decisions/0014-test-suite-never-writes-versioned-content.md)). Production code may not build a content path out of `BASE_PATH` — only the entry points that define `CONTENT_DIR`; `ContentIsolationTest` enforces it.

**Formerly:** `.pi/rules/10-php.md`
