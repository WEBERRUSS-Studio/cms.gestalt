<?php

declare(strict_types=1);

namespace gestalt\tests;

use PHPUnit\Framework\TestCase as PHPUnitTestCase;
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
     * Erstellt eine temporäre site/config.php für Auth-Tests.
     */
    protected function createTestConfig(array $users = []): string
    {
        $configFile = $this->env->getBaseDir() . '/site/config.php';
        @mkdir(dirname($configFile), 0755, true);
        
        $phpContent = "<?php\n\nreturn " . var_export([
            'users' => $users,
            'locale' => ['available_locales' => ['en'], 'default_locale' => 'en'],
        ], true) . ";\n";
        
        file_put_contents($configFile, $phpContent);
        
        return $configFile;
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
