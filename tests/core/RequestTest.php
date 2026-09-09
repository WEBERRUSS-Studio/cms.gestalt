<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Request;
use PHPUnit\Framework\TestCase;

/**
 * Request-Tests.
 *
 * Testet Request::create() mit verschiedenen URL-Szenarien,
 * insbesondere die nginx-Routing-Unterstützung über index.php?route=.
 */
class RequestTest extends TestCase
{
    /**
     * Singleton-Zustand zwischen Tests zurücksetzen.
     */
    private function resetRequestSingleton(): void
    {
        $ref = new \ReflectionClass(Request::class);
        $prop = $ref->getProperty('instance');
        $prop->setValue(null, null);
    }

    private function setServerGlobals(array $globals): void
    {
        foreach ($globals as $key => $value) {
            $_SERVER[$key] = $value;
        }
    }

    private function tearDownGlobals(): void
    {
        unset($_SERVER['REQUEST_URI'], $_SERVER['PHP_SELF'], $_SERVER['SCRIPT_NAME'],
              $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_HOST']);
        unset($_GET['route']);
    }

    // ========================
    // nginx-Routing: index.php?route=about
    // ========================

    public function testRequestWithRouteParameter(): void
    {
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/index.php?route=about',
            'PHP_SELF'    => '/index.php',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'   => 'localhost',
        ]);
        $_GET['route'] = 'about';

        $request = Request::create();
        $this->assertSame('/about', $request->path());
    }

    public function testRequestWithRouteParameterAndSubpath(): void
    {
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/index.php?route=news/2024-06-15',
            'PHP_SELF'    => '/index.php',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'   => 'localhost',
        ]);
        $_GET['route'] = 'news/2024-06-15';

        $request = Request::create();
        $this->assertSame('/news/2024-06-15', $request->path());
    }

    // ========================
    // nginx-Routing: index.php ohne route-Parameter → Home
    // ========================

    public function testRequestWithoutRouteParameter(): void
    {
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/index.php',
            'PHP_SELF'    => '/index.php',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'   => 'localhost',
        ]);
        unset($_GET['route']);

        $request = Request::create();
        $this->assertSame('/', $request->path());
    }

    public function testRequestWithEmptyRouteParameter(): void
    {
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/index.php?route=',
            'PHP_SELF'    => '/index.php',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'   => 'localhost',
        ]);
        $_GET['route'] = '';

        $request = Request::create();
        $this->assertSame('/', $request->path());
    }

    // ========================
    // nginx-Routing: index.php/paths (mod_rewrite style)
    // ========================

    public function testRequestWithIndexPhpSlashPath(): void
    {
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/index.php/about',
            'PHP_SELF'    => '/index.php',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'   => 'localhost',
        ]);
        unset($_GET['route']);

        $request = Request::create();
        $this->assertSame('/about', $request->path());
    }

    // ========================
    // Subdirectory-Basis-Pfad
    // ========================

    public function testRequestWithSubdirectoryBasePath(): void
    {
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/gestalt-dev/index.php?route=about',
            'PHP_SELF'    => '/gestalt-dev/index.php',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'   => 'localhost',
        ]);
        $_GET['route'] = 'about';

        $request = Request::create();
        $this->assertSame('/about', $request->path());
    }

    public function testRequestCollapsesDoubleSlashesInUri(): void
    {
        // nginx/FPM normalisieren PHP_SELF (einfacher Schrägstrich),
        // REQUEST_URI bleibt aber mit Doppelstrich — der Basis-Pfad
        // strippt dann einen leeren Segment-Teil und der Pfad würde
        // zu "//index.php" werden. Mehrere Schrägstriche müssen
        // zu einem zusammengefasst werden.
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/cms.gestalt//index.php',
            'PHP_SELF'    => '/cms.gestalt/index.php',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'   => 'localhost',
        ]);
        unset($_GET['route']);

        $request = Request::create();
        $this->assertSame('/', $request->path());
        $this->tearDownGlobals();
    }

    // ========================
    // Hilfsmethoden-Tests
    // ========================

    public function testRequestMethod(): void
    {
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/index.php',
            'PHP_SELF'    => '/index.php',
            'REQUEST_METHOD' => 'POST',
            'HTTP_HOST'   => 'localhost',
        ]);

        $request = Request::create();
        $this->assertSame('POST', $request->method());
    }

    public function testRequestUri(): void
    {
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/index.php?route=about',
            'PHP_SELF'    => '/index.php',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'   => 'localhost',
        ]);

        $request = Request::create();
        $this->assertSame('/index.php?route=about', $request->uri());
    }

    public function testRequestQueryString(): void
    {
        $this->resetRequestSingleton();
        $this->setServerGlobals([
            'REQUEST_URI' => '/index.php?route=about&foo=bar',
            'PHP_SELF'    => '/index.php',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'   => 'localhost',
        ]);

        $request = Request::create();
        $this->assertSame('route=about&foo=bar', $request->queryString());
    }
}
