<?php

declare(strict_types=1);

namespace gestalt\tests\core\modules;

use gestalt\Collection;
use gestalt\ContentProvider;
use gestalt\Entry;
use gestalt\EntryList;
use gestalt\ModuleRegistry;
use gestalt\Page;
use gestalt\ProviderCollection;
use gestalt\ProviderEntry;
use gestalt\ProviderEntryList;
use gestalt\ProviderGlobalsEntry;
use gestalt\ProviderPage;
use gestalt\Renderer;
use gestalt\Router;
use gestalt\tests\TestCase;

/**
 * The provider contract's SHAPE (review 2026-12-07, finding 2).
 *
 * PILLAR-08 declared the contract with `object` return types and its docblock
 * claimed "PHP enforces covariance, so a wrong implementation is a load-time
 * error". It does not: with `object` the only load-time check is "returns some
 * object", and the methods Core actually calls — exists(), template(),
 * entryTemplate(), getEntries(), published(), sortByDate(), findBySlug(),
 * isPublished(), isGlobals(), ensureSingleton(), slug(), content() — were
 * declared nowhere. No gate caught it either: the repository configures no
 * static analyser (composer.json: PHPUnit only; CI runs php -l, PHPUnit, Jest,
 * Playwright). A third-party provider returning a non-conforming object was
 * therefore not a TypeError at the seam but "Call to undefined method
 * ::exists()" at core/router.php:199 — and index.php catches \Exception only,
 * so the \Error escaped as a half-sent body.
 *
 * Decision 0031 § 2 says Core knows the SHAPE, never the NAME. These pins make
 * that literal: the contract's returns name Core interfaces, Core consumes
 * those interfaces in its signatures, and the module's classes implement them.
 * A wrong implementation is now what the docblock always claimed: a load-time
 * error.
 */
final class ContentProviderShapeTest extends TestCase
{
    private string $run;
    private string $collectionDir = '';
    private string $pageDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->run = substr(md5(uniqid('', true)), 0, 8);
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->collectionDir);
        $this->removeTree($this->pageDir);
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    public function testTheContractReturnsCoreShapesNotBareObjects(): void
    {
        $this->assertSame(
            '?' . ProviderCollection::class,
            $this->returnType(ContentProvider::class, 'collectionByName'),
            'collectionByName() must name the shape Core calls, not object'
        );
        $this->assertSame(
            ProviderPage::class,
            $this->returnType(ContentProvider::class, 'page'),
            'page() must name the shape Core calls'
        );
    }

    public function testCoreConsumesTheShapesInItsOwnSignatures(): void
    {
        $this->assertSame(
            ProviderCollection::class,
            $this->parameterType(Router::class, 'renderCollection', 'collection'),
            'the router takes the declared shape, so a wrong provider fails at the call, not mid-render'
        );
        $this->assertSame(
            ProviderPage::class,
            $this->parameterType(Renderer::class, 'render', 'page'),
            'the renderer page API takes the declared shape'
        );
    }

    public function testTheContentModuleClassesImplementTheShapes(): void
    {
        $this->assertContains(ProviderPage::class, array_values(class_implements(Page::class)));
        $this->assertContains(ProviderCollection::class, array_values(class_implements(Collection::class)));
        $this->assertContains(ProviderEntryList::class, array_values(class_implements(EntryList::class)));
        $this->assertContains(ProviderEntry::class, array_values(class_implements(Entry::class)));
        $this->assertContains(ProviderGlobalsEntry::class, array_values(class_implements(Entry::class)));
    }

    public function testTheShippedProviderActuallySatisfiesTheShapes(): void
    {
        $provider = (new ModuleRegistry())->contentProvider();

        // A scratch collection and a scratch page directory (the
        // RouterEntryGateTest idiom): the shapes must be satisfied by real
        // objects from the shipped module, not asserted against null.
        $this->collectionDir = CONTENT_COLLECTIONS_DIR . '/zz-shape-' . $this->run;
        mkdir($this->collectionDir, 0777, true);
        file_put_contents($this->collectionDir . '/_config.yml', implode("\n", [
            'name: zz-shape-' . $this->run,
            'template: zz-shape-' . $this->run,
            '',
        ]));
        file_put_contents($this->collectionDir . '/one.md', "---\ntitle: Shape Entry\nstatus: published\n---\n");

        $this->pageDir = CONTENT_DIR . '/99.zz-shape-' . $this->run;
        mkdir($this->pageDir, 0777, true);
        file_put_contents($this->pageDir . '/index.md', "---\ntitle: Shape Page\n---\n");

        $collection = $provider->collectionByName('zz-shape-' . $this->run);
        $this->assertInstanceOf(ProviderCollection::class, $collection, 'a real collection satisfies ProviderCollection');

        $list = $collection->getEntries('en');
        $this->assertInstanceOf(ProviderEntryList::class, $list, 'getEntries() answers the declared list shape');
        $this->assertInstanceOf(ProviderEntryList::class, $list->published(), 'published() keeps the list shape');
        $this->assertInstanceOf(ProviderEntry::class, $list->findBySlug('one'), 'findBySlug() answers the declared entry shape');

        $page = $provider->page($this->pageDir, 'zz-shape-' . $this->run, 'en');
        $this->assertInstanceOf(ProviderPage::class, $page, 'a real page satisfies ProviderPage');

        $this->assertFalse($collection->isGlobals(), 'isGlobals() is part of the shape Core calls');
        $this->assertIsString($collection->entryTemplate(), 'entryTemplate() is part of the shape Core calls');
        $this->assertIsString($page->template(), 'the page shape carries the template name the router renders with');
    }

    private function removeTree(string $dir): void
    {
        if ($dir === '' || !is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeTree($path) : unlink($path);
        }
        rmdir($dir);
    }

    private function returnType(string $class, string $method): string
    {
        $type = (new \ReflectionMethod($class, $method))->getReturnType();

        return $type === null ? '<none>' : (string) $type;
    }

    private function parameterType(string $class, string $method, string $parameter): string
    {
        foreach ((new \ReflectionMethod($class, $method))->getParameters() as $param) {
            if ($param->getName() === $parameter) {
                $type = $param->getType();

                return $type === null ? '<none>' : (string) $type;
            }
        }

        return '<absent>';
    }
}
