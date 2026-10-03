<?php

declare(strict_types=1);

namespace gestalt\tests;

use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use gestalt\tests\Support\SiteConfigFixture;
use gestalt\tests\Support\TestEnvironment;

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
     * Setzt BASE_PATH auf das Test-Verzeichnis.
     */
    protected function setTestBasePath(string $path): void
    {
        define('BASE_PATH', $path);
    }

    /**
     * Erstellt die site/config.php, gegen die der Lauf testet.
     *
     * SITE_CONFIG_FILE zeigt in den Kratzbaum der Suite (tests/bootstrap.php) —
     * die Datei mit den echten Login-Daten ist kein Testziel (Decision 0016).
     */
    protected function createTestConfig(array $users = []): string
    {
        return SiteConfigFixture::write(SITE_CONFIG_FILE, $users);
    }

    /**
     * Startet eine saubere Session für Tests.
     */
    protected function startTestSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    /**
     * Löscht alle Session-Daten.
     */
    protected function clearSession(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
