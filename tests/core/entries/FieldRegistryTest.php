<?php

declare(strict_types=1);

namespace gestalt\tests\core\entries;

use gestalt\FieldRegistry;
use PHPUnit\Framework\TestCase;

/**
 * FieldRegistry-Tests.
 *
 * Testet register(), get(), has(), all(), unregister(), reset()
 * und die Integration mit Blueprint::hasFieldType().
 */
class FieldRegistryTest extends TestCase
{
    private FieldRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = FieldRegistry::instance();
        $this->registry->reset();
    }

    // ========================
    // Singleton
    // ========================

    public function testSingletonReturnsSameInstance(): void
    {
        $a = FieldRegistry::instance();
        $b = FieldRegistry::instance();
        $this->assertSame($a, $b);
    }

    // ========================
    // Default Types
    // ========================

    public function testHasBuiltInTypes(): void
    {
        $this->assertTrue($this->registry->has('text'));
        $this->assertTrue($this->registry->has('textarea'));
        $this->assertTrue($this->registry->has('number'));
        $this->assertTrue($this->registry->has('markdown'));
        $this->assertTrue($this->registry->has('blocks'));
        $this->assertTrue($this->registry->has('section'));
    }

    public function testGetBuiltInType(): void
    {
        $config = $this->registry->get('text');
        $this->assertIsArray($config);
        $this->assertSame('', $config['default']);
        $this->assertSame('text', $config['input']);
    }

    public function testGetUnknownTypeReturnsNull(): void
    {
        $this->assertNull($this->registry->get('nonexistent'));
    }

    public function testAllReturnsAllTypes(): void
    {
        $all = $this->registry->all();
        $this->assertArrayHasKey('text', $all);
        $this->assertArrayHasKey('markdown', $all);
        $this->assertIsArray($all);
    }

    // ========================
    // Register
    // ========================

    public function testRegisterCustomType(): void
    {
        $this->registry->register('wysiwyg', [
            'default' => '',
            'input'   => 'wysiwyg',
            'class'   => 'WysiwygField',
        ]);

        $this->assertTrue($this->registry->has('wysiwyg'));
        $config = $this->registry->get('wysiwyg');
        $this->assertSame('wysiwyg', $config['input']);
        $this->assertSame('WysiwygField', $config['class']);
    }

    public function testRegisterOverridesExisting(): void
    {
        $this->registry->register('text', [
            'default' => 'default value',
            'input'   => 'custom-input',
        ]);

        $config = $this->registry->get('text');
        $this->assertSame('default value', $config['default']);
        $this->assertSame('custom-input', $config['input']);
    }

    // ========================
    // Unregister
    // ========================

    public function testUnregisterExistingType(): void
    {
        $this->assertTrue($this->registry->unregister('text'));
        $this->assertFalse($this->registry->has('text'));
    }

    public function testUnregisterNonExistingReturnsFalse(): void
    {
        $this->assertFalse($this->registry->unregister('nonexistent'));
    }

    // ========================
    // Reset
    // ========================

    public function testResetRestoresDefaults(): void
    {
        $this->registry->register('custom', ['default' => 'x', 'input' => 'x']);
        $this->registry->unregister('text');

        $this->registry->reset();

        $this->assertTrue($this->registry->has('text'));
        $this->assertFalse($this->registry->has('custom'));
    }

    // ========================
    // Blueprint Integration
    // ========================

    public function testBlueprintHasFieldType(): void
    {
        $this->assertTrue(\gestalt\Blueprint::hasFieldType('text'));
        $this->assertFalse(\gestalt\Blueprint::hasFieldType('nonexistent'));
    }

    public function testBlueprintFieldTypeConfig(): void
    {
        $config = \gestalt\Blueprint::fieldTypeConfig('number');
        $this->assertIsArray($config);
        $this->assertSame(0, $config['default']);
    }

    public function testBlueprintUsesRegisteredType(): void
    {
        // Register a custom type
        FieldRegistry::instance()->register('color', [
            'default' => '#ffffff',
            'input'   => 'color',
        ]);

        $bp = new \gestalt\Blueprint([
            'fields' => [
                'accent' => ['type' => 'color'],
            ],
        ]);

        $schema = $bp->formSchema();
        $this->assertSame('color', $schema['accent']['type']);
    }

    public function testBlueprintFallbackForUnknownType(): void
    {
        $bp = new \gestalt\Blueprint([
            'fields' => [
                'unknown' => ['type' => 'nonexistent-type'],
            ],
        ]);

        $schema = $bp->formSchema();
        // Should fall back to text
        $this->assertSame('text', $schema['unknown']['type']);
    }
}
