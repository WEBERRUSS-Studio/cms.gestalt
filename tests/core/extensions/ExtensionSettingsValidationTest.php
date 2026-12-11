<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ExtensionManager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Settings written through the generic subsystem are validated against the
 * declaring package's schema (v1.3 TASK-13).
 *
 * Before the manifest key existed, `updateSettings()` merged whatever JSON
 * a POST body carried into the state file — every extension's settings
 * namespace open for any key and any type, with no schema to check
 * against (measured 2026-12-11: the endpoint that feeds this had no caller
 * and no schema, so the merge was the only contract). Now: a package that
 * DECLARES `settings` gets a gate — unknown keys refused by name, wrong
 * types refused, numeric form strings coerced into the number space; a
 * package that declares nothing keeps the shipped loose merge, because
 * extensions have always kept settings programmatically.
 *
 * Isolation pattern as in ExtensionDeleteTest: reflection-built manager,
 * scratch paths, the repository's state file never touched.
 */
final class ExtensionSettingsValidationTest extends TestCase
{
    private string $instanceDir = '';
    private string $extensionsDir = '';
    private string $settingsFile = '';
    private string $slug = '';

    protected function setUp(): void
    {
        $this->instanceDir = sys_get_temp_dir() . '/gestalt-extsettings-' . uniqid();
        $this->extensionsDir = $this->instanceDir . '/extensions';
        $this->settingsFile = $this->extensionsDir . '/.settings.json';
        $this->slug = 'settings-' . substr(md5(uniqid('', true)), 0, 6);

        $extDir = $this->extensionsDir . '/' . $this->slug;
        mkdir($extDir, 0777, true);
        file_put_contents($extDir . '/extension.json', json_encode([
            'name' => 'Settings Subject',
            'slug' => $this->slug,
            'version' => '1.0.0',
            'settings' => [
                'log_level' => [
                    'type' => 'select',
                    'label' => 'Log level',
                    'default' => 'debug',
                    'options' => ['debug' => 'Debug', 'info' => 'Info'],
                ],
                'max_items' => ['type' => 'number', 'label' => 'Max items', 'default' => 10],
                'keep_html' => ['type' => 'boolean', 'label' => 'Keep HTML'],
                'note' => ['type' => 'text', 'label' => 'Note'],
            ],
        ]));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->instanceDir)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->instanceDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($this->instanceDir);
        }
    }

    private function manager(): ExtensionManager
    {
        $reflection = new ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();
        foreach ([
            'extensionsDir' => $this->extensionsDir,
            'settingsFile' => $this->settingsFile,
            'userStateFile' => $this->instanceDir . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }
        return $manager;
    }

    public function testHonestValuesRoundTrip(): void
    {
        $result = $this->manager()->updateSettings($this->slug, [
            'log_level' => 'info',
            'max_items' => 25,
            'keep_html' => true,
            'note' => 'hello',
        ]);

        $this->assertTrue($result['success'], $result['message']);
        $stored = $this->manager()->getSettingsForExtension($this->slug);
        $this->assertSame('info', $stored['log_level']);
        $this->assertSame(25, $stored['max_items']);
        $this->assertTrue($stored['keep_html']);
    }

    public function testAnUndeclaredKeyIsRefusedByName(): void
    {
        $result = $this->manager()->updateSettings($this->slug, ['evil' => 'x']);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('evil', $result['message'], 'the refusal names the key');
        $this->assertSame([], $this->manager()->getSettingsForExtension($this->slug), 'nothing was stored');
    }

    public function testAValueOutsideTheSelectOptionsIsRefused(): void
    {
        $result = $this->manager()->updateSettings($this->slug, ['log_level' => 'everything']);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('log_level', $result['message']);
    }

    public function testAStringForANumberSettingIsCoercedOnlyWhenNumeric(): void
    {
        // The panel sends typed JSON, but form-shaped clients exist; the
        // number space accepts its string spelling, not arbitrary text.
        $ok = $this->manager()->updateSettings($this->slug, ['max_items' => '42']);
        $this->assertTrue($ok['success'], $ok['message']);
        $this->assertSame(42, $this->manager()->getSettingsForExtension($this->slug)['max_items']);

        $bad = $this->manager()->updateSettings($this->slug, ['max_items' => 'plenty']);
        $this->assertFalse($bad['success']);
    }

    public function testABooleanSettingRefusesNonBoolean(): void
    {
        $result = $this->manager()->updateSettings($this->slug, ['keep_html' => 'maybe']);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('keep_html', $result['message']);
    }

    public function testAPackageWithoutASchemaKeepsTheShippedLooseMerge(): void
    {
        $plain = 'plain-' . substr(md5(uniqid('', true)), 0, 6);
        mkdir($this->extensionsDir . '/' . $plain, 0777, true);
        file_put_contents($this->extensionsDir . '/' . $plain . '/extension.json', json_encode([
            'name' => 'Plain',
            'slug' => $plain,
            'version' => '1.0.0',
        ]));

        $result = $this->manager()->updateSettings($plain, ['anything' => ['nested' => true]]);

        $this->assertTrue($result['success'], 'extensions have always kept settings programmatically');
        $this->assertSame(['nested' => true], $this->manager()->getSettingsForExtension($plain)['anything']);
    }

    public function testTheBundledHelloWorldDeclaresHonestSettings(): void
    {
        // The shipped example must USE the feature it teaches (the TASK-05
        // rule): hello-world demonstrates settings the way it demonstrates
        // hooks. And the shipped manifest must pass the validator that now
        // gates the key.
        $manifest = json_decode((string) file_get_contents(BASE_PATH . '/extensions/hello-world/extension.json'), true);
        $this->assertIsArray($manifest['settings'] ?? null, 'hello-world must declare settings');
        $this->assertArrayHasKey('log_level', $manifest['settings']);

        $errors = \gestalt\ManifestValidator::validateExtensionManifest($manifest);
        $this->assertTrue($errors['valid'], 'errors: ' . implode(' | ', $errors['errors']));
    }
}
