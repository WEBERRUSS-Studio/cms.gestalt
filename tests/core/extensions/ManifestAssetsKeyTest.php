<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ExtensionManager;
use PHPUnit\Framework\TestCase;

/**
 * DES-05 — the manifest `assets` key: a design package DECLARES the roots
 * its export must carry (Decision 0067 R3: packages declare, the verifier
 * collects — no second list in Core or the content module).
 *
 * The mapping sentence (also pinned into docs/exit-specification.md): a
 * package asset exports at the same root-relative path it serves online —
 * `extensions/<slug>/<root>/…` — so the slug is the namespace and two
 * packages declaring the same relative root cannot overwrite each other.
 *
 * Fixture mechanics are ExtensionTemplateOverrideTest's: own temp tree, the
 * repository extensions/ never touched.
 */
final class ManifestAssetsKeyTest extends TestCase
{
    private string $instanceDir = '';

    private string $extensionsDir = '';

    private string $slug = '';

    protected function setUp(): void
    {
        $uniq = substr(md5(uniqid('', true)), 0, 8);

        $this->instanceDir = sys_get_temp_dir() . '/gestalt-assets-' . $uniq;
        $this->extensionsDir = $this->instanceDir . '/extensions';
        $this->slug = 'designprobe' . $uniq;

        mkdir($this->extensionsDir . '/' . $this->slug . '/css', 0777, true);
        file_put_contents($this->extensionsDir . '/' . $this->slug . '/css/skin.css', 'body{}');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->instanceDir));
    }

    /** @param array<string,mixed> $manifest */
    private function writeManifest(array $manifest): void
    {
        file_put_contents(
            $this->extensionsDir . '/' . $this->slug . '/extension.json',
            json_encode(array_merge([
                'name' => 'Design Probe',
                'slug' => $this->slug,
                'version' => '1.0.0',
                'gestalt_min_version' => '0.1.0',
            ], $manifest), JSON_PRETTY_PRINT)
        );
    }

    private function manager(): ExtensionManager
    {
        $reflection = new \ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'extensionsDir' => $this->extensionsDir,
            'settingsFile' => $this->extensionsDir . '/.settings.json',
            'userStateFile' => $this->instanceDir . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    public function testTheManifestGateAcceptsAListOfPackageRelativeRoots(): void
    {
        $this->writeManifest(['assets' => ['css', 'site/js']]);

        $manifest = json_decode((string) file_get_contents($this->extensionsDir . '/' . $this->slug . '/extension.json'), true);
        $errors = \gestalt\ManifestValidator::validateExtensionManifest($manifest);

        $this->assertTrue($errors['valid'], implode('; ', $errors['errors']));
    }

    public function testTheManifestGateRefusesMalformedAssetDeclarations(): void
    {
        $rejected = [
            'not a list' => ['assets' => 'css'],
            'empty entry' => ['assets' => ['']],
            'traversal' => ['assets' => ['../outside']],
            'absolute' => ['assets' => ['/etc']],
            'non-string entry' => ['assets' => [42]],
        ];

        foreach ($rejected as $label => $manifest) {
            $result = \gestalt\ManifestValidator::validateExtensionManifest(array_merge([
                'name' => 'Design Probe',
                'slug' => 'p',
                'version' => '1.0.0',
            ], $manifest));
            $this->assertFalse($result['valid'], 'the gate must refuse: ' . $label);
        }
    }

    public function testTheAccessorNamesExistDeclaringRootsInstallRelative(): void
    {
        $this->writeManifest(['assets' => ['css', 'ghost']]);
        file_put_contents($this->extensionsDir . '/.settings.json', json_encode([$this->slug => ['activated' => true]]));

        $extension = $this->manager()->discover()[$this->slug];

        $this->assertSame(
            ['extensions/' . $this->slug . '/css'],
            $extension->assetRoots(),
            'a declared root that does not exist on disk is inert (templatesDir\'s rule), the rest answer install-relative'
        );
    }

    public function testAManifestPointingOutsideThePackageIsInert(): void
    {
        // The declared root is a symlink to another tree — containment is
        // re-derived per lookup, the C23 rule again.
        $evil = $this->instanceDir . '/evil-css';
        mkdir($evil, 0777, true);
        $dir = $this->extensionsDir . '/' . $this->slug;
        @unlink($dir . '/css/skin.css');
        @rmdir($dir . '/css');
        $this->assertTrue(symlink($evil, $dir . '/css'), 'the escape is a symlinked asset root');
        $this->writeManifest(['assets' => ['css']]);
        file_put_contents($this->extensionsDir . '/.settings.json', json_encode([$this->slug => ['activated' => true]]));

        $extension = $this->manager()->discover()[$this->slug];

        $this->assertSame([], $extension->assetRoots(), 'the resolved root never leaves the package');
    }

    public function testTheShippedDesignDeclaresItsAssetRoot(): void
    {
        // Dogfood: the reference design ships css and declares it.
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/extensions/demo-design/extension.json'), true);

        $this->assertIsArray($manifest['assets'] ?? null, 'demo-design must declare its asset roots (DES-05)');
        $this->assertContains('css', $manifest['assets']);
        $this->assertDirectoryExists(dirname(__DIR__, 3) . '/extensions/demo-design/css');
    }

    public function testTheExitSpecificationCarriesTheMappingSentence(): void
    {
        $doc = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/exit-specification.md');

        $this->assertStringContainsString(
            'extensions/<slug>/<root>',
            $doc,
            'the exit spec must state the package-asset mapping sentence (DES-05 acceptance)'
        );
    }
}
