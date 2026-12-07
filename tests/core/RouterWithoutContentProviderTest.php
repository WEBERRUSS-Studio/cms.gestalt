<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\ModuleRegistry;
use gestalt\Request;
use gestalt\Response;
use gestalt\Router;
use gestalt\tests\TestCase;

/**
 * What a site WITHOUT a content provider answers (review 2026-12-07, finding 3).
 *
 * PILLAR-08 routed every content call site through `?->`, so a missing provider
 * produced no error — it produced the ordinary answer of a healthy site: the
 * homepage fell through to 404, a collection URL to 404, and the log stayed
 * empty. On a half-installed or broken module the operator sees a working
 * server with no content and nothing to start from, and the visitor is told the
 * page does not exist (a browser or CDN may cache that).
 *
 * It is also the honest version of a claim the renderer's docblock used to
 * make — that a page renders "gracefully with a null site". It does not: the
 * shipped components call $site->option() unguarded (site/components/head.php
 * :6,8,9 and header.php:14), so a null site is a fatal, mid-body, after the
 * status line was already sent as 200.
 *
 * A content route with no provider is now a 503 with a named cause, and the
 * registry writes the reason when it discovers no declaration at all.
 */
final class RouterWithoutContentProviderTest extends TestCase
{
    private string $modulesDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        // An empty modules directory: installed modules exist in the real tree,
        // but none of them is visible here, so the registry resolves no
        // provider. This is the seam ModuleRegistry.setInstance() exists for.
        $this->modulesDir = sys_get_temp_dir() . '/gestalt-empty-modules-' . substr(md5(uniqid('', true)), 0, 8);
        mkdir($this->modulesDir, 0755, true);
        ModuleRegistry::setInstance(new ModuleRegistry($this->modulesDir));

        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        ModuleRegistry::setInstance(null);
        @rmdir($this->modulesDir);
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    public function testTheSeamReturnsTheInjectedRegistry(): void
    {
        $registry = ModuleRegistry::instance();

        $this->assertInstanceOf(ModuleRegistry::class, $registry);
        $this->assertNull($registry->contentProvider(), 'the guard of this test is a registry that resolves no provider');
    }

    public function testHomepageAnswers503NotSilentFourOhFour(): void
    {
        $response = $this->route('');

        $this->assertSame(
            503,
            $response->status(),
            'no content provider is a broken installation, not a missing page — 404 tells the visitor the content does not exist and invites caches to keep that answer'
        );
        $this->assertMatchesRegularExpression('/content/i', $response->body(), 'the response names the cause instead of a bare status');
    }

    public function testCollectionUrlAnswers503(): void
    {
        $response = $this->route('news');

        $this->assertSame(503, $response->status(), 'a collection URL must not answer 404 when nothing could resolve it');
    }

    public function testPageUrlAnswers503(): void
    {
        $response = $this->route('about');

        $this->assertSame(503, $response->status());
    }

    private function route(string $path): Response
    {
        $router = new Router(Request::create());
        $method = new \ReflectionMethod($router, 'routeFrontend');

        return $method->invoke($router, $path);
    }
}
