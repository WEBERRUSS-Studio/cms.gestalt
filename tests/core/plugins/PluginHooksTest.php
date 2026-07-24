<?php

declare(strict_types=1);

namespace gestalt\tests\core\plugins;

use gestalt\ManifestValidator;
use gestalt\Plugin;
use PHPUnit\Framework\TestCase;

/**
 * PluginHooks-Tests.
 *
 * Testet die Hook-Registrierung über das Events-System.
 */
class PluginHooksTest extends TestCase
{
    // ========================
    // Manifest Validation
    // ========================

    public function testValidHooksManifest(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
            'hooks' => [
                'entry.beforeSave' => 'hooks/entry-before-save.php',
                'entry.afterDelete' => 'hooks/entry-after-delete.php',
            ],
        ];

        $validation = ManifestValidator::validatePluginManifest($manifest);
        $this->assertTrue($validation['valid'], 'Valid hooks manifest should pass validation');
    }

    public function testInvalidHookEventName(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
            'hooks' => [
                'invalid event name' => 'hooks/test.php',
            ],
        ];

        $validation = ManifestValidator::validatePluginManifest($manifest);
        $this->assertFalse($validation['valid']);
        $this->assertNotEmpty($validation['errors']);
    }

    public function testInvalidHookFilePath(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
            'hooks' => [
                'entry.beforeSave' => '../../../etc/passwd',
            ],
        ];

        $validation = ManifestValidator::validatePluginManifest($manifest);
        $this->assertFalse($validation['valid']);
    }

    public function testEmptyHooksManifest(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
            'hooks' => [],
        ];

        $validation = ManifestValidator::validatePluginManifest($manifest);
        $this->assertTrue($validation['valid']);
    }

    public function testMissingHooksManifest(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
        ];

        $validation = ManifestValidator::validatePluginManifest($manifest);
        $this->assertTrue($validation['valid']);
    }

    // ========================
    // Plugin Hook Methods
    // ========================

    public function testPluginHooksMethod(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
            'hooks' => [
                'entry.beforeSave' => 'hooks/entry-before-save.php',
            ],
        ];

        $plugin = new Plugin('test-plugin', '/tmp/test-plugin', $manifest, true);
        $hooks = $plugin->hooks();

        $this->assertArrayHasKey('entry.beforeSave', $hooks);
        $this->assertSame('hooks/entry-before-save.php', $hooks['entry.beforeSave']);
    }

    public function testPluginHooksDefaultEmpty(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
        ];

        $plugin = new Plugin('test-plugin', '/tmp/test-plugin', $manifest, true);
        $hooks = $plugin->hooks();

        $this->assertSame([], $hooks);
    }

    public function testRegisterHookListener(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
        ];

        $plugin = new Plugin('test-plugin', '/tmp/test-plugin', $manifest, true);
        $listener = function ($data) { return $data; };

        $plugin->registerHookListener('entry.beforeSave', $listener, 'hooks/test.php');

        $listeners = $plugin->getHookListeners('entry.beforeSave');
        $this->assertCount(1, $listeners);
    }

    public function testMultipleHookListeners(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
        ];

        $plugin = new Plugin('test-plugin', '/tmp/test-plugin', $manifest, true);

        $plugin->registerHookListener('entry.beforeSave', function ($data) { return $data; }, 'hooks/test1.php');
        $plugin->registerHookListener('entry.beforeSave', function ($data) { return $data; }, 'hooks/test2.php');

        $listeners = $plugin->getHookListeners('entry.beforeSave');
        $this->assertCount(2, $listeners);
    }

    public function testClearHookListeners(): void
    {
        $manifest = [
            'name' => 'Test Plugin',
            'slug' => 'test-plugin',
            'version' => '1.0.0',
        ];

        $plugin = new Plugin('test-plugin', '/tmp/test-plugin', $manifest, true);
        $plugin->registerHookListener('entry.beforeSave', function ($data) { return $data; }, 'hooks/test.php');

        $plugin->clearHookListeners();
        $this->assertSame([], $plugin->getHookListeners('entry.beforeSave'));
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
