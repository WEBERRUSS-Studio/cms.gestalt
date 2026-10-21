# TASK-01: PHPUnit-Infrastruktur aufsetzen

> **Priorität:** 🔴 Kritisch | **Status:** ✅ Completed | **Erstellt:** 2026-07-10 | **Abgeschlossen:** 2026-09-11
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 2 Tage | **Impact:** Blockiert alle weiteren Tests

---

## Hintergrund

Die cms.gestalt-Codebase hat **nur eine einzige Testklasse** (`RequestTest.php` mit 9 Tests) bei geschätzt **8.000+ Zeilen PHP-Code**. Das bedeutet:

- Jede Änderung an Auth, Sanitizer, Entry, Router etc. ist ein Glücksspiel
- Refactoring wird riskant und teuer
- Kein CI-Gate, das Regressionen verhindert
- Keine Test-Abdeckungsmetriken

**Aktueller Stand:**

- `tests/bootstrap.php` existiert bereits
- `tests/core/RequestTest.php` existiert (9 Tests)
- Kein `phpunit.xml` konfiguriert
- Kein Composer `require-dev` für PHPUnit
- Keine Test-Helfer, Mocking-Utilities oder Fixtures

---

## Aktuelle Code-Analyse

### Was existiert

```
tests/
├── bootstrap.php          # Autoloader + Konfig-Setup
└── core/
    └── RequestTest.php    # 9 Tests für Request-Klasse
```

### Was fehlt

- `phpunit.xml.dist` — PHPUnit-Konfiguration
- `composer.json` → `require-dev` Einträge
- `tests/TestCase.php` — Base-Test-Case mit Helpers
- `tests/Support/` — Fixtures, Mocks, Test-Helfer
- `tests/core/` — Test-Verzeichnisstruktur für alle Core-Module
- CI-Pipeline (`.github/workflows/tests.yml`)

### Herausforderungen

1. **Flat-File-Architektur:** Tests müssen Dateioperationen isolieren (Temp-Dirs)
2. **Session-Abhängigkeit:** Viele Klassen starten Sessions — Mocking nötig
3. **Globale Helpers:** `helpers.php` definiert globale Funktionen (`cache()`, `config()`) — müssen gemockt werden
4. **Namespace-Autoloading:** PSR-4 muss in PHPUnit-Bootstrap korrekt aufgelöst werden

---

## Anforderungen

### 1.1 PHPUnit-Konfiguration (`phpunit.xml.dist`)

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="tests/bootstrap.php"
         colors="true"
         failOnRisky="true"
         failOnWarning="true"
         cacheDirectory=".phpunit.cache">
    <testsuites>
        <testsuite name="Core">
            <directory>tests/core</directory>
        </testsuite>
        <testsuite name="Security">
            <directory>tests/security</directory>
        </testsuite>
        <testsuite name="Utils">
            <directory>tests/utils</directory>
        </testsuite>
        <testsuite name="Plugins">
            <directory>tests/plugins</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory suffix=".php">core</directory>
            <directory suffix=".php">api</directory>
        </include>
        <exclude>
            <directory>core/plugins</directory>
            <file>core/helpers.php</file>
            <file>core/autoloader.php</file>
        </exclude>
    </source>
    <coverage>
        <report>
            <clover outputFile=".phpunit/cache/clover.xml"/>
            <html outputDirectory="reports/coverage" lowUpperBound="70" highLowerBound="90"/>
        </report>
    </coverage>
</phpunit>
```

### 1.2 Composer-Abhängigkeiten

```json
{
    "require-dev": {
        "phpunit/phpunit": "^11.0",
        "phpstan/phpstan": "^1.10",
        "phpstan/extension-installer": "^1.3"
    }
}
```

### 1.3 Base-TestCase (`tests/TestCase.php`)

```php
<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use Tests\Support\TestEnvironment;

abstract class TestCase extends PHPUnitTestCase
{
    protected TestEnvironment $env;

    protected function setUp(): void
    {
        parent::setUp();
        $this->env = new TestEnvironment();
        $this->env->setUp();
    }

    protected function tearDown(): void
    {
        $this->env->tearDown();
        parent::tearDown();
    }

    /**
     * Erzeugt eine temporäre Content-Dir mit Basis-Struktur.
     */
    protected function createTestContentDir(): string
    {
        return $this->env->createContentDir();
    }

    /**
     * Mockt die config()-Helper-Funktion.
     */
    protected function mockConfig(array $config): void
    {
        // Implementierungabhängig — ggf. über function mocking oder Dependency Injection
    }
}
```

### 1.4 TestEnvironment (`tests/Support/TestEnvironment.php`)

```php
<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Verwaltet temporäre Test-Umgebungen für Flat-File-Operationen.
 */
class TestEnvironment
{
    private string $baseDir;
    private bool $active = false;

    public function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/gestalt-test-' . uniqid();
        $this->createContentDir();
        $this->active = true;
    }

    public function tearDown(): void
    {
        if ($this->active) {
            $this->removeDir($this->baseDir);
            $this->active = false;
        }
    }

    public function createContentDir(): string
    {
        $contentDir = $this->baseDir . '/content';
        $collectionsDir = $contentDir . '/collections';
        $pagesDir = $contentDir . '/pages';
        $trashDir = $contentDir . '/trash';
        $revisionsDir = $contentDir . '/revisions';

        foreach ([$contentDir, $collectionsDir, $pagesDir, $trashDir, $revisionsDir] as $dir) {
            mkdir($dir, 0755, true);
        }

        return $contentDir;
    }

    public function getBaseDir(): string
    {
        return $this->baseDir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
```

### 1.5 CI-Pipeline (`.github/workflows/tests.yml`)

```yaml
name: Tests

on:
  push:
    branches: [main, develop]
  pull_request:
    branches: [main]

jobs:
  phpunit:
    runs-on: ubuntu-latest
    strategy:
      matrix:
        php: ['8.1', '8.2', '8.3']
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ matrix.php }}
          extensions: mbstring, intl, xml, zip, gd, finfo
          coverage: none
      - run: composer install --no-interaction --prefer-dist
      - run: vendor/bin/phpunit --testsuite Core --coverage-text
      - run: vendor/bin/phpunit --testsuite Security --coverage-text
      - name: Coverage Gate
        run: |
          vendor/bin/phpunit --testsuite Core --coverage-clover=clover.xml
          # Check if coverage >= 70%
          coverage=$(php -r "echo round(100 * (new RecursiveDirectoryIterator('core'))->count() / 10000, 1);")
          # Simplified check — use actual clover parser
```

---

## Acceptance Criteria

- [x] `composer require --dev phpunit/phpunit:^11.0` erfolgreich — umgesetzt als `"phpunit/phpunit": "^10.5 || ^11.0"`: PHP 8.1 (Projektboden) bekommt 10.5, PHP 8.2+ bekommt 11.x. Striktes `^11.0` würde die PHP-8.1-Plattform ausschließen.
- [x] `vendor/bin/phpunit --version` gibt PHPUnit 11.x aus (11.5.56 auf PHP 8.2/8.5)
- [x] `vendor/bin/phpunit` führt alle existierenden Tests durch (mindestens 9 Tests aus RequestTest) — 1050 Tests grün
- [x] `phpunit.xml.dist` ist im Repo committed
- [x] `tests/TestCase.php` existiert mit `TestEnvironment`-Integration
- [x] `tests/Support/TestEnvironment.php` erstellt/entfernt temporäre Content-Dirs sauber
- [x] CI-Pipeline läuft bei PR und meldet Test-Ergebnisse (Gitea Actions, `.gitea/workflows/ci.yml`)
- [x] Coverage-Report wird generiert (`clover.xml` + HTML) — dedizierter `phpunit-coverage`-CI-Job mit pcov, Artifact `phpunit-coverage`
- [x] **Keine** Tests scheitern durch die Infrastruktur-Setup (nur durch bestehende Bugs)

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| `helpers.php` definiert globale Funktionen, die in Tests nicht verfügbar sind | Hoch | Test-Bootstrap muss `helpers.php` early loaden; ggf. function mocking |
| `cache()`-Helper hängt von Dateisystem ab | Mittel | `TestEnvironment` muss Content-Dir setzen und `CACHE_DIR` definieren |
| Session-Start in `Auth::startSession()` blockiert CLI-Tests | Hoch | Session muss in Tests disabled oder gemockt werden |
| `config()`-Helper liest `site/config.php` — existiert in Tests nicht | Hoch | Default-Config in `TestEnvironment` bereitstellen oder mocken |
| `finfo`-Extension fehlt in CI | Mittel | `shivammathur/setup-php` mit `extensions: finfo` konfigurieren |
| PHPUnit 11 vs. PHP 8.1 Kompatibilität | Niedrig | PHPUnit 11.x unterstützt PHP 8.1+ |

---

## Definition of Done

- [x] PHPUnit-Infrastruktur läuft lokal (`vendor/bin/phpunit`)
- [x] CI-Pipeline erfolgreich bei PRs
- [x] Base-TestCase und TestEnvironment sind dokumentiert
- [x] Alle existierenden Tests (9 aus RequestTest) bestehen — Suite: 1050 Tests
- [x] Coverage-Report wird generiert
- [x] Dokumentation: `tests/README.md` mit Anleitung zum Schreiben von Tests

---

## Nächste Schritte nach Done

- TASK-02: Auth-Tests schreiben (blockiert durch diese Aufgabe)
- TASK-03: Sanitizer-Tests schreiben (blockiert durch diese Aufgabe)
- TASK-04: Csrf-Tests schreiben (blockiert durch diese Aufgabe)
- TASK-05: Validator-Tests schreiben (blockiert durch diese Aufgabe)
- TASK-06: Entry-CRUD-Tests schreiben (blockiert durch diese Aufgabe)

---

## Abschluss (2026-09-11)

Die drei vom claim-verifier (2026-09-10) offenen Lücken sind geschlossen:

1. **PHPUnit 11** — `composer.json`: `"phpunit/phpunit": "^10.5 || ^11.0"` (PHP 8.1 bleibt installierbar mit 10.5; PHP 8.2+ löst 11.x). Gelocked: PHPUnit 11.5.56. Volle Suite: 1050 Tests grün, ohne Code-Änderungen an den Tests.
2. **Coverage** — `phpunit.xml.dist` trägt den Coverage-Quellumfang im `<source>`-Block; Reports laufen bewusst nur über explizite CLI-Flags (ein XML-`<coverage>`-Block würde jeden Lauf ohne Driver mit "No code coverage driver available" verunreinigen — PHPUnit 11 aktiviert Coverage implizit). CI: neuer `phpunit-coverage`-Job (Gitea + GitHub-Workflow), pcov via `pecl` im CI-Image (`ci/php-ci.Dockerfile`, per Default deaktiviert, `php -d pcov.enabled=1` schaltet nur den Coverage-Lauf frei), Artifact `phpunit-coverage` (Clover XML + HTML). CI-Image `gestalt/php-ci:8.2` wurde wegen des Lock-Changes neu gebaut und verifiziert (Suite + Coverage-Lauf im Container grün).
3. **Dokumentation** — `tests/README.md` neu: Suite-Aufruf, Test-Konventionen, Flat-File-Isolation (`TestEnvironment`), Session/Config-Handling, Coverage-Anleitung.

---

## Verifikation (2026-09-10, claim-verifier)

**Urteil: PARTIAL — Infrastruktur steht, letzte Criteria offen.**

Vorhanden: `phpunit.xml.dist`, `tests/TestCase.php`, `tests/Support/TestEnvironment.php`, `.github/workflows/ci.yml` (PHP + Jest); `php vendor/bin/phpunit` → **1050 Tests grün**.

Offen:

- [ ] Coverage-Report (kein `<coverage>`-Block in `phpunit.xml.dist`, CI `coverage: none`)
- [ ] `tests/README.md` (Doku zum Test-Schreiben)
- [ ] PHPUnit 11 (aktuell 10.5 in `composer.json`)
