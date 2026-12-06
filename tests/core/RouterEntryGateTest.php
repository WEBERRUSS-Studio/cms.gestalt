<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Collection;
use gestalt\Request;
use gestalt\Router;
use gestalt\tests\TestCase;

/**
 * PILLAR-08 Group B characterization — the frontend gates the router applies
 * before it renders anything.
 *
 * Pinned while Core still names Page/Site/Collection/Entry directly; after
 * the provider delegation the SAME behaviour must hold (the allow-list
 * entries for core/router.php are removed in the same commit as the fix, so
 * these pins are what prove the delegation moved nothing).
 *
 * Gates pinned:
 *  - renderEntry: published entry with a template → 200; draft → 404
 *    (the isPublished/preview closure — its type hint relaxes to ?object);
 *    unknown slug → 404.
 *  - renderCollection: listing renders 200 and shows published entries only.
 *  - routeFrontend: a collection segment resolves through the collection
 *    lookup; a page segment resolves through the content-file check and
 *    renders through the page's template.
 *
 * Fixture notes: scratch collection/page dirs and scratch templates named
 * after this run (the RouterCollectionTemplateTest pattern), cache flushed
 * around every test — the router caches the content-directory listing.
 */
final class RouterEntryGateTest extends TestCase
{
    private string $run;
    private string $collectionName;
    private string $collectionDir;
    private string $pageDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->run = substr(md5(uniqid('', true)), 0, 8);
        $this->collectionName = 'zz-gate-' . $this->run;
        $this->collectionDir = CONTENT_COLLECTIONS_DIR . '/' . $this->collectionName;

        mkdir($this->collectionDir, 0777, true);
        file_put_contents($this->collectionDir . '/_config.yml', implode("\n", [
            'name: ' . $this->collectionName,
            'template: zz-gate-' . $this->run,
            'entryTemplate: zz-gate-entry-' . $this->run,
            '',
        ]));
        file_put_contents($this->collectionDir . '/pub.md', "=== title\nGate Pub\n=== content\nGate body pub\n=== status\npublished\n");
        file_put_contents($this->collectionDir . '/draft.md', "=== title\nGate Draft\n=== content\nGate body draft\n=== status\ndraft\n");

        // Collection listing template: marks the render and iterates the entries.
        $this->writeTemplate('zz-gate-' . $this->run, "<?php echo 'GATE-COLL:'; foreach (\$entries as \$e) { echo \$e->slug() . ','; }");
        // Entry template: marks the render with the entry identity.
        $this->writeTemplate('zz-gate-entry-' . $this->run, "<?php echo 'GATE-ENTRY:' . \$entry->slug() . ':' . \$entry->title();");
        // Page template for the routeFrontend pin.
        $this->writeTemplate('zz-home-' . $this->run, "<?php echo 'GATE-PAGE:' . \$page->slug();");

        // A page directory the content-file check must accept.
        $this->pageDir = CONTENT_DIR . '/99.zz-home-' . $this->run;
        mkdir($this->pageDir, 0777, true);
        file_put_contents($this->pageDir . '/index.md', "=== title\nGate Home\n=== template\nzz-home-" . $this->run . "\n");

        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->collectionDir);
        $this->removeTree($this->pageDir);
        foreach ([
            SITE_TEMPLATES_DIR . '/zz-gate-' . $this->run . '.php',
            SITE_TEMPLATES_DIR . '/zz-gate-entry-' . $this->run . '.php',
            SITE_TEMPLATES_DIR . '/zz-home-' . $this->run . '.php',
        ] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    public function testPublishedEntryWithTemplateRenders(): void
    {
        $response = $this->call('renderEntry', [new Collection($this->collectionName), 'pub']);

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('GATE-ENTRY:pub:Gate Pub', $response->body());
    }

    public function testDraftEntryIs404(): void
    {
        $response = $this->call('renderEntry', [new Collection($this->collectionName), 'draft']);

        $this->assertSame(404, $response->status(), 'the published/preview gate holds — its closure type hint relaxing to ?object must not move it');
        $this->assertStringNotContainsString('Gate body draft', $response->body());
    }

    public function testUnknownSlugIs404(): void
    {
        $response = $this->call('renderEntry', [new Collection($this->collectionName), 'nope-' . $this->run]);

        $this->assertSame(404, $response->status());
    }

    public function testCollectionListingRendersPublishedEntriesOnly(): void
    {
        $response = $this->call('renderCollection', [new Collection($this->collectionName)]);

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('GATE-COLL:', $response->body());
        $this->assertStringContainsString('pub,', $response->body());
        $this->assertStringNotContainsString('draft,', $response->body(), 'the listing filters unpublished entries');
    }

    public function testCollectionRouteResolvesThroughTheCollectionLookup(): void
    {
        $response = $this->call('routeFrontend', [$this->collectionName, true]);

        $this->assertSame(200, $response->status(), 'the URL segment resolves to the fixture collection and renders it');
        $this->assertStringContainsString('GATE-COLL:', $response->body());
    }

    public function testPageRouteResolvesThroughTheContentFileCheck(): void
    {
        $response = $this->call('routeFrontend', ['zz-home-' . $this->run, true]);

        $this->assertSame(200, $response->status(), 'the slug matches the 99.-directory and its content file');
        $this->assertStringContainsString('GATE-PAGE:zz-home-' . $this->run, $response->body());
    }

    private function writeTemplate(string $name, string $code): void
    {
        file_put_contents(SITE_TEMPLATES_DIR . '/' . $name . '.php', $code . "\n");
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

    private function removeTree(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($dir)) {
            rmdir($dir);
        }
    }
}