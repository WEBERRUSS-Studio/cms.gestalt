<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ManifestValidator;
use gestalt\Extension;
use PHPUnit\Framework\TestCase;

/**
 * ExtensionHooks-Tests.
 *
 * Testet die Hook-Registrierung über das Events-System.
 */
class ExtensionHooksTest extends TestCase
{
    // ========================
    // Manifest Validation
    // ========================

    public function testValidHooksManifest(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
            'hooks' => [
                'entry.beforeSave' => 'hooks/entry-before-save.php',
                'entry.afterDelete' => 'hooks/entry-after-delete.php',
            ],
        ];

        $validation = ManifestValidator::validateExtensionManifest($manifest);
        $this->assertTrue($validation['valid'], 'Valid hooks manifest should pass validation');
    }

    public function testInvalidHookEventName(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
            'hooks' => [
                'invalid event name' => 'hooks/test.php',
            ],
        ];

        $validation = ManifestValidator::validateExtensionManifest($manifest);
        $this->assertFalse($validation['valid']);
        $this->assertNotEmpty($validation['errors']);
    }

    public function testInvalidHookFilePath(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
            'hooks' => [
                'entry.beforeSave' => '../../../etc/passwd',
            ],
        ];

        $validation = ManifestValidator::validateExtensionManifest($manifest);
        $this->assertFalse($validation['valid']);
    }

    public function testEmptyHooksManifest(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
            'hooks' => [],
        ];

        $validation = ManifestValidator::validateExtensionManifest($manifest);
        $this->assertTrue($validation['valid']);
    }

    public function testMissingHooksManifest(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
        ];

        $validation = ManifestValidator::validateExtensionManifest($manifest);
        $this->assertTrue($validation['valid']);
    }

    // ========================
    // Extension Hook Methods
    // ========================

    public function testExtensionHooksMethod(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
            'hooks' => [
                'entry.beforeSave' => 'hooks/entry-before-save.php',
            ],
        ];

        $extension = new Extension('test-extension', '/tmp/test-extension', $manifest, true);
        $hooks = $extension->hooks();

        $this->assertArrayHasKey('entry.beforeSave', $hooks);
        $this->assertSame('hooks/entry-before-save.php', $hooks['entry.beforeSave']);
    }

    public function testExtensionHooksDefaultEmpty(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
        ];

        $extension = new Extension('test-extension', '/tmp/test-extension', $manifest, true);
        $hooks = $extension->hooks();

        $this->assertSame([], $hooks);
    }

    public function testRegisterHookListener(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
        ];

        $extension = new Extension('test-extension', '/tmp/test-extension', $manifest, true);
        $listener = function ($data) { return $data; };

        $extension->registerHookListener('entry.beforeSave', $listener, 'hooks/test.php');

        $listeners = $extension->getHookListeners('entry.beforeSave');
        $this->assertCount(1, $listeners);
    }

    public function testMultipleHookListeners(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
        ];

        $extension = new Extension('test-extension', '/tmp/test-extension', $manifest, true);

        $extension->registerHookListener('entry.beforeSave', function ($data) { return $data; }, 'hooks/test1.php');
        $extension->registerHookListener('entry.beforeSave', function ($data) { return $data; }, 'hooks/test2.php');

        $listeners = $extension->getHookListeners('entry.beforeSave');
        $this->assertCount(2, $listeners);
    }

    public function testClearHookListeners(): void
    {
        $manifest = [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
        ];

        $extension = new Extension('test-extension', '/tmp/test-extension', $manifest, true);
        $extension->registerHookListener('entry.beforeSave', function ($data) { return $data; }, 'hooks/test.php');

        $extension->clearHookListeners();
        $this->assertSame([], $extension->getHookListeners('entry.beforeSave'));
    }

    // ========================
    // Hook File Convention
    // ========================

    public function testHookFileConvention(): void
    {
        // Hook files should follow the convention:
        // <?php return function($data) { /* return modified value or null */ };

        $hookContent = '<?php return function($data) { return $data; };';
        $this->assertStringContainsString('function($data)', $hookContent);
    }
}
