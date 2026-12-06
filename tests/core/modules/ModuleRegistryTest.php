<?php

declare(strict_types=1);

namespace gestalt\tests\core\modules;

use gestalt\ModuleRegistry;
use PHPUnit\Framework\TestCase;

/**
 * The module registry — Core's knowledge of the module SHAPE, never of a
 * named module (PILLAR-02 subtask 1+4, decision 0031 §2).
 *
 * Contract, from the task: a module is discovered by its manifest, its name
 * is validated, a malformed manifest is refused, and two modules cannot
 * claim the same name. On top of that the registry answers the one question
 * the content runtime needs: which collections does a module provide, and
 * where do they live (co-location: `modules/<slug>/content/…`).
 *
 * Red-first: this file was committed before core/modules/module-registry.php
 * existed (PILLAR-02 DoD — the red phase is visible in the commit order).
 */
class ModuleRegistryTest extends TestCase
{
    private string $tmpDir = '';
    private string $modulesDir = '';

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/gestalt-module-registry-' . substr(md5(uniqid('', true)), 0, 8);
        $this->modulesDir = $this->tmpDir . '/modules';
        mkdir($this->modulesDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    // ========================
    // Discovery
    // ========================

    public function testAModuleIsDiscoveredByItsManifest(): void
    {
        $this->writeModule('alpha', self::manifest('Alpha', 'alpha'));

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame(['alpha'], array_keys($registry->all()));
        $module = $registry->get('alpha');
        $this->assertNotNull($module);
        $this->assertSame('Alpha', $module['manifest']['name']);
        $this->assertSame($this->modulesDir . '/alpha', $module['path']);
    }

    public function testADirectoryWithoutAManifestIsNotAModule(): void
    {
        mkdir($this->modulesDir . '/no-manifest', 0777, true);
        file_put_contents($this->modulesDir . '/no-manifest/readme.txt', 'not a module');

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame([], $registry->all());
    }

    public function testTheDefaultDirectoryIsModulesUnderBase(): void
    {
        $registry = new ModuleRegistry();

        $this->assertSame(BASE_PATH . '/modules', $registry->directory());
    }

    // ========================
    // Refusal
    // ========================

    public function testAMalformedManifestIsRefused(): void
    {
        $manifest = self::manifest('Alpha', 'alpha');
        unset($manifest['name']);
        $this->writeModule('alpha', $manifest);

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame([], $registry->all(), 'a malformed manifest refuses the module');
        $this->assertNotEmpty($registry->refused(), 'the refusal is recorded, not silent');
        $this->assertSame('alpha', $registry->refused()[0]['slug']);
    }

    public function testABrokenManifestFileIsRefused(): void
    {
        mkdir($this->modulesDir . '/broken', 0777, true);
        file_put_contents($this->modulesDir . '/broken/module.json', '{not json');

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame([], $registry->all());
        $this->assertCount(1, $registry->refused());
    }

    public function testTheManifestSlugMustMatchTheDirectoryName(): void
    {
        $this->writeModule('alpha', self::manifest('Alpha', 'beta'));

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame([], $registry->all(), 'identity is the directory — a manifest claiming another slug is refused');
        $this->assertCount(1, $registry->refused());
    }

    public function testTwoModulesCannotClaimTheSameName(): void
    {
        $this->writeModule('alpha', self::manifest('Shared Name', 'alpha'));
        $this->writeModule('beta', self::manifest('Shared Name', 'beta'));

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame(['alpha'], array_keys($registry->all()), 'the first claim wins');
        $this->assertCount(1, $registry->refused(), 'the second claim is refused');
        $this->assertSame('beta', $registry->refused()[0]['slug']);
    }

    // ========================
    // The collections a module provides
    // ========================

    public function testCollectionsAreResolvedToAbsoluteModuleDirectories(): void
    {
        $manifest = self::manifest('Alpha', 'alpha');
        $manifest['collections'] = ['products' => 'content', 'team' => 'content/team'];
        $this->writeModule('alpha', $manifest);

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame([
            'products' => $this->modulesDir . '/alpha/content',
            'team' => $this->modulesDir . '/alpha/content/team',
        ], $registry->collections());
    }

    public function testACollectionClaimedByTwoModulesIsRefused(): void
    {
        $alpha = self::manifest('Alpha', 'alpha');
        $alpha['collections'] = ['products' => 'content'];
        $this->writeModule('alpha', $alpha);

        $beta = self::manifest('Beta', 'beta');
        $beta['collections'] = ['products' => 'content'];
        $this->writeModule('beta', $beta);

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame(
            ['products' => $this->modulesDir . '/alpha/content'],
            $registry->collections(),
            'the first module keeps the collection'
        );
        $this->assertNotEmpty($registry->refused(), 'the losing claim is recorded');
    }

    public function testAModuleWithCollectionsButNoManifestFieldsStillWorks(): void
    {
        // The base fields alone are a valid module; collections is optional.
        $this->writeModule('alpha', self::manifest('Alpha', 'alpha'));

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame([], $registry->collections());
        $this->assertArrayHasKey('alpha', $registry->all());
    }

    // ========================
    // The content provider (PILLAR-08 Groups B+C)
    // ========================

    public function testInstanceIsShared(): void
    {
        $this->assertInstanceOf(ModuleRegistry::class, ModuleRegistry::instance());
        $this->assertSame(
            ModuleRegistry::instance(),
            ModuleRegistry::instance(),
            'one shared registry — the router and renderer resolve providers through it'
        );
    }

    public function testTheSharedRegistryResolvesTheContentModuleProvider(): void
    {
        $this->assertInstanceOf(
            \gestalt\ContentProvider::class,
            ModuleRegistry::instance()->contentProvider(),
            'modules/content declares its provider in module.json and the registry resolves it'
        );
    }

    public function testAModuleWhoseProviderClassDoesNotExistIsRefused(): void
    {
        $manifest = self::manifest('Alpha', 'alpha');
        $manifest['content-provider'] = 'gestalt\\NoSuchProvider' . uniqid();
        $this->writeModule('alpha', $manifest);

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertSame([], $registry->all(), 'a declaration naming no class refuses the module');
        $this->assertNotEmpty($registry->refused(), 'the refusal is recorded, not silent');
    }

    public function testContentProviderIsNullWhenNoModuleDeclaresOne(): void
    {
        $this->writeModule('alpha', self::manifest('Alpha', 'alpha'));

        $registry = new ModuleRegistry($this->modulesDir);

        $this->assertNull($registry->contentProvider());
    }

    // ========================
    // Helpers
    // ========================

    /**
     * @param array<string, mixed> $manifest
     */
    private function writeModule(string $dir, array $manifest): void
    {
        $path = $this->modulesDir . '/' . $dir;
        mkdir($path, 0777, true);
        file_put_contents($path . '/module.json', json_encode($manifest, JSON_PRETTY_PRINT));
    }

    /**
     * @return array<string, mixed>
     */
    private static function manifest(string $name, string $slug): array
    {
        return [
            'name' => $name,
            'slug' => $slug,
            'version' => '1.0.0',
        ];
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
