<?php

declare(strict_types=1);

namespace gestalt\tests\core\modules;

use gestalt\ContentDomainProvider;
use gestalt\ContentProvider;
use gestalt\ModuleRegistry;
use gestalt\Page;
use gestalt\Site;
use gestalt\tests\TestCase;

/**
 * PILLAR-08 Groups B+C — the content-provider contract.
 *
 * Core mechanics (Router, Renderer) reach content-domain objects through
 * `gestalt\ContentProvider` without naming them: the module declares its
 * implementation in module.json ("content-provider"), ModuleRegistry resolves
 * it. Owner decision 2026-12-06 picked this shape over dependency injection
 * because CoreBoundaryTest::coreFiles() scans index.php too — a composition
 * root outside a Core registry has no legal home under the boundary rules.
 *
 * The contract these tests pin:
 *  - the interface exists in Core and names no domain class;
 *  - the shipped content module declares a provider and it resolves;
 *  - site()/collectionByName()/hasContentFile()/page() behave as the router
 *    and renderer need (delegation to the module's own classes);
 *  - resolution is cached per registry instance;
 *  - a declaration that is not an existing class refuses the MODULE at
 *    discovery (the established channel — a refusal is never silent);
 *  - a declaration whose class exists but does not implement the interface
 *    resolves to null (logged, never a fatal in the request path);
 *  - a SECOND module declaring a provider is refused at discovery — the site
 *    has one content provider, the first claimant keeps it, exactly like a
 *    collection name (review 2026-12-07: without the refusal, any module whose
 *    directory sorts before `content` silently re-points every content route);
 *  - a module tree without ANY provider declaration is logged, not silent
 *    (the router would answer every content route with nothing).
 */
final class ContentProviderContractTest extends TestCase
{
    private string $run;
    /** @var array<int, string> */
    private array $scratchDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->run = substr(md5(uniqid('', true)), 0, 8);
    }

    protected function tearDown(): void
    {
        foreach ($this->scratchDirs as $dir) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($dir)) {
                @rmdir($dir);
            }
        }
        // The module fixtures live in a parent dir of their own.
        foreach (glob(sys_get_temp_dir() . '/gestalt-provider-fixture-' . $this->run . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    public function testContentProviderInterfaceExistsInCore(): void
    {
        $this->assertTrue(
            interface_exists(ContentProvider::class),
            'core/modules/content-provider.php must declare gestalt\ContentProvider'
        );
    }

    public function testTheContentModuleDeclaresItsProviderAndItResolves(): void
    {
        $provider = (new ModuleRegistry())->contentProvider();

        $this->assertInstanceOf(ContentProvider::class, $provider, 'modules/content/module.json declares the provider the registry resolves');
        $this->assertInstanceOf(Site::class, $provider->site(), 'site() returns the site config the templates get');
    }

    public function testProviderIsResolvedOncePerRegistry(): void
    {
        $registry = new ModuleRegistry();

        $this->assertSame($registry->contentProvider(), $registry->contentProvider(), 'resolution is cached — the router asks on every frontend request');
    }

    public function testCollectionByNameIsNullForUnknownNames(): void
    {
        $provider = (new ModuleRegistry())->contentProvider();

        $this->assertNull($provider->collectionByName('zz-no-such-' . $this->run));
    }

    public function testHasContentFileAndPageFactory(): void
    {
        $provider = (new ModuleRegistry())->contentProvider();

        $dir = CONTENT_DIR . '/99.zz-provider-' . $this->run;
        mkdir($dir, 0777, true);
        $this->scratchDirs[] = $dir;
        file_put_contents($dir . '/index.md', "---\ntitle: Provider Pin\n---\n");

        $this->assertTrue($provider->hasContentFile($dir), 'index.md is a content file (Page::hasContentFile)');
        $this->assertFalse($provider->hasContentFile(sys_get_temp_dir()), 'a directory without index.md is not');

        $page = $provider->page($dir, 'zz-provider-' . $this->run, 'en');
        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame('zz-provider-' . $this->run, $page->slug());
    }

    public function testRegistryWithoutModulesYieldsNullProvider(): void
    {
        $emptyDir = $this->fixtureDir('empty');

        $this->assertNull((new ModuleRegistry($emptyDir))->contentProvider(), 'no module declares a provider — the request path degrades to null, not a fatal');
    }

    public function testProviderDeclarationThatIsNotAClassRefusesTheModuleAtDiscovery(): void
    {
        $modulesDir = $this->fixtureDir('bad-provider');
        mkdir($modulesDir . '/badprovider', 0777, true);
        $this->writeFixtureManifest($modulesDir . '/badprovider', 'Bad Provider', 'badprovider', 'gestalt\\ThisClassDoesNotExist' . $this->run);

        $registry = new ModuleRegistry($modulesDir);

        $this->assertNull($registry->contentProvider());
        $this->assertNotEmpty($registry->refused(), 'a broken provider declaration refuses the module — never silent');
    }

    public function testSecondContentProviderDeclarationIsRefusedAtDiscovery(): void
    {
        $modulesDir = $this->fixtureDir('two-providers');
        mkdir($modulesDir . '/aaa-first', 0777, true);
        mkdir($modulesDir . '/zzz-second', 0777, true);
        $this->writeFixtureManifest($modulesDir . '/aaa-first', 'First Provider', 'aaa-first', ContentDomainProvider::class);
        $this->writeFixtureManifest($modulesDir . '/zzz-second', 'Second Provider', 'zzz-second', ContentDomainProvider::class);

        $registry = new ModuleRegistry($modulesDir);
        $messages = implode("\n", array_map(
            static fn (array $refusal): string => implode(' ', $refusal['errors']),
            $registry->refused()
        ));

        $this->assertNotNull($registry->get('aaa-first'), 'the first claimant is accepted');
        $this->assertNull(
            $registry->get('zzz-second'),
            'a second module cannot claim the site-wide content provider — the first keeps it, the way a collection name does'
        );
        $this->assertMatchesRegularExpression(
            '/content provider/i',
            $messages,
            'the refusal is recorded, never silent — the class header promises exactly that'
        );
    }

    public function testModuleTreeWithoutAnyProviderDeclarationIsLogged(): void
    {
        $modulesDir = $this->fixtureDir('no-provider-declaration');
        mkdir($modulesDir . '/quiet', 0777, true);
        file_put_contents($modulesDir . '/quiet/module.json', json_encode([
            'name' => 'Quiet Module',
            'slug' => 'quiet',
            'version' => '1.0.0',
            'license' => 'MIT',
            'description' => 'Test fixture: a module that declares no content provider.',
        ]));

        $logDir = sys_get_temp_dir() . '/gestalt-provider-log-' . $this->run;
        mkdir($logDir, 0755, true);
        TestableProviderLog::pointAt($logDir);

        try {
            $registry = new ModuleRegistry($modulesDir);
            $this->assertNull($registry->contentProvider());

            $logFile = $logDir . '/' . date('Y-m') . '.log';
            $this->assertFileExists(
                $logFile,
                'a module tree with no content provider is written down — every content route would otherwise answer with nothing'
            );
            $this->assertMatchesRegularExpression('/content provider/i', (string) file_get_contents($logFile));
        } finally {
            TestableProviderLog::pointAt(null);
            @unlink($logDir . '/' . date('Y-m') . '.log');
            @rmdir($logDir);
        }
    }

    public function testEmptyModuleTreeIsLoggedToo(): void
    {
        // The most common broken install is not "a module forgot the field" —
        // it is an unzipped deploy that never put the directory there.
        $modulesDir = $this->fixtureDir('empty-modules');

        $logDir = sys_get_temp_dir() . '/gestalt-empty-log-' . $this->run;
        mkdir($logDir, 0755, true);
        TestableProviderLog::pointAt($logDir);

        try {
            $this->assertNull((new ModuleRegistry($modulesDir))->contentProvider());
            $this->assertMatchesRegularExpression(
                '/no installed module declares a content provider/i',
                (string) file_get_contents($logDir . '/' . date('Y-m') . '.log')
            );
        } finally {
            TestableProviderLog::pointAt(null);
            @unlink($logDir . '/' . date('Y-m') . '.log');
            @rmdir($logDir);
        }
    }

    public function testProviderClassThatDoesNotImplementTheInterfaceResolvesToNull(): void
    {
        $modulesDir = $this->fixtureDir('wrong-iface');
        mkdir($modulesDir . '/wrongiface', 0777, true);
        // NotAContentProvider exists (defined at the bottom of this file) but
        // does not implement ContentProvider — discovery accepts the module,
        // resolution logs and yields null.
        $this->writeFixtureManifest($modulesDir . '/wrongiface', 'Wrong Interface', 'wrongiface', NotAContentProvider::class);

        $registry = new ModuleRegistry($modulesDir);

        $this->assertNull($registry->contentProvider());
    }

    private function fixtureDir(string $what): string
    {
        $dir = sys_get_temp_dir() . '/gestalt-provider-fixture-' . $this->run . '-' . $what;
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $this->scratchDirs[] = $dir;
        return $dir;
    }

    private function writeFixtureManifest(string $dir, string $name, string $slug, string $provider): void
    {
        file_put_contents($dir . '/module.json', json_encode([
            'name' => $name,
            'slug' => $slug,
            'version' => '1.0.0',
            'license' => 'MIT',
            'description' => 'Test fixture for the content-provider contract.',
            'content-provider' => $provider,
        ]));
    }
}

/**
 * A class that exists but does not implement gestalt\ContentProvider — the
 * fixture for testProviderClassThatDoesNotImplementTheInterfaceResolvesToNull.
 */
class NotAContentProvider
{
}

/**
 * Redirects Log's writes into a scratch directory for one test (the pattern
 * tests/core/log/LogWriteTest.php established) so a refusal can be proven
 * written, not merely claimed.
 */
class TestableProviderLog extends \gestalt\Log
{
    public static function pointAt(?string $dir): void
    {
        self::$logDir = $dir;
    }
}