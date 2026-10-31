<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Collection;
use gestalt\Request;
use gestalt\Router;
use gestalt\tests\TestCase;

/**
 * A collection route never falls back to the page template (C45).
 *
 * Measured for a collection whose `_config.yml` is missing (that file is what
 * names the template, so the template becomes the directory name and no such
 * file exists): `renderCollection()` walked past the missing template down to
 * `site/templates/default.php`, a PAGE template that reads `$page`. The route
 * answered HTTP 200 with a broken body and the server logged
 *
 *   Warning: Undefined variable $page in site/templates/default.php
 *   Fatal error: Uncaught Error: Call to a member function title() on null
 *
 * A collection with no template is a 404. `collection.php` remains the generic
 * collection template; `default.php` cannot render one in either route.
 */
final class RouterCollectionTemplateTest extends TestCase
{
    private string $name;
    private string $dir;

    protected function setUp(): void
    {
        $this->name = 'c45-route-' . substr(md5(uniqid('', true)), 0, 8);
        $this->dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        mkdir($this->dir, 0777, true);
        file_put_contents(
            $this->dir . '/einem.md',
            "=== title\nErster Eintrag\n=== content\nText\n=== status\npublished\n"
        );
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    public function testCollectionWithoutTemplateFileAnswers404(): void
    {
        $this->assertFileDoesNotExist(SITE_TEMPLATES_DIR . '/' . $this->name . '.php');

        $response = $this->call('renderCollection', [new Collection($this->name)]);

        $this->assertSame(404, $response->status(), 'a missing collection template is a 404, not a half-rendered page');
        $this->assertStringNotContainsString('Erster Eintrag', $response->body());
    }

    public function testEntryWithoutTemplateFileAnswers404(): void
    {
        $collection = new Collection($this->name);
        $this->assertNotNull($collection->getEntries()->findBySlug('einem'), 'the guard behind this test is the template, not a missing entry');

        $response = $this->call('renderEntry', [$collection, 'einem']);

        $this->assertSame(404, $response->status());
    }

    /**
     * @param array<int, mixed> $args
     */
    private function call(string $method, array $args): \gestalt\Response
    {
        $router = new Router(Request::create());
        $reflection = new \ReflectionMethod($router, $method);

        return $reflection->invoke($router, ...$args);
    }
}
