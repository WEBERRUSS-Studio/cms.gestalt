# PHP Standards

- **PHP ≥ 8.1** (Host & Container laufen mit 8.2). `declare(strict_types=1);` in **jeder** Datei — Stand: 58/58.
- **PSR-12.** Autoloading: PSR-4 `gestalt\` → `core/` (`composer.json`) + Custom-Fallback `core/autoloader.php` (lowercase-Datei-Unterstützung).
- **Max. 50 Zeilen pro Methode** — längere zerlegen.
- Verschachtelung flach halten (Ziel ≤ 3 Ebenen unter der Signatur).
- Utility-Klassen (`Arr`, `Str`, `Html`, `YamlParser`, …) **statisch**; stateful Services über Helper-Funktionen (`core/helpers.php`).
- **Keine Frameworks** (kein Laravel/Symfony) — reines PHP, nur Composer für Dev-Tooling.
- API-Antworten: `Response::json([...])`; Auth: `Auth::require()`/`requirePermission()`; Mutationen: `Csrf::validate()`.
- Kommentare und Docblocks auf **Englisch** (verbindlich aus `SYSTEM.md` § Workflow).

## Tests (TDD)

- PHPUnit 10.5 — `php vendor/bin/phpunit` aus dem Projekt-Root.
- **Test-first:** erst der fehlende Test, dann die Implementierung, dann Grün.
- `assertSame`/`assertTrue`/`assertFalse`; Methoden `testMethodDescribesScenario()`.
- Container ohne mbstring: Polyfills gehören in `tests/bootstrap.php` (siehe AGENTS.md).
- **Ein Testlauf schreibt nie in versionierten Content:** `CONTENT_DIR` zeigt in Tests auf eine Kratzbaum-Kopie unter `tests/tmp/content/` (Decision 0014). Produktionscode darf keinen Content-Pfad aus `BASE_PATH` bauen — nur die Entry-Points, die `CONTENT_DIR` definieren; `ContentIsolationTest` erzwingt das.

**Ehemals:** `.pi/rules/10-php.md`
