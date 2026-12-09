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
    // Core carries the mechanism, not the data (ARCH-03, Decision 0031 § 3)
    // ========================

    public function testTheCoreRegistryCarriesNoBundledTypes(): void
    {
        // The old DEFAULT_TYPES table lived here and made Core declare what a
        // content field is. The bundled set is registered by the content
        // module (modules/content/src/entries/field-types.php); the mechanism
        // must work with ZERO registrations — this is that assertion.
        $this->assertSame([], $this->registry->all(), 'a reset core registry must be empty — bundled types belong to the content module');
        $this->assertFalse($this->registry->has('text'), 'core must not name "text" — the content module registers it');
    }

    public function testTheRegistrySourceCarriesNoTypeTable(): void
    {
        // The file itself, not just runtime state: a re-introduced
        // DEFAULT_TYPES-style table in the core file fails here even if the
        // runtime tests happen to pass. Narrow on purpose (this file is the
        // core seam the row names); a repo-wide grep would false-positive on
        // words like "textarea" in the HTML allow-list.
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/core/entries/field-registry.php');

        $this->assertStringNotContainsString('DEFAULT_TYPES', $source);
        foreach (['multiselect', 'structure', 'blocks', 'markdown'] as $bundledName) {
            $this->assertStringNotContainsString("'" . $bundledName . "'", $source, 'core/entries/field-registry.php must not name the bundled type ' . $bundledName);
        }
    }

    public function testGetUnknownTypeReturnsNull(): void
    {
        $this->assertNull($this->registry->get('nonexistent'));
    }

    public function testAllReturnsRegisteredTypes(): void
    {
        $this->registry->register('alpha', ['default' => '', 'input' => 'alpha']);
        $this->registry->register('beta', ['default' => '', 'input' => 'beta']);

        $all = $this->registry->all();
        $this->assertArrayHasKey('alpha', $all);
        $this->assertArrayHasKey('beta', $all);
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
        $this->registry->register('removable', ['default' => '', 'input' => 'text']);
        $this->assertTrue($this->registry->unregister('removable'));
        $this->assertFalse($this->registry->has('removable'));
    }

    public function testUnregisterNonExistingReturnsFalse(): void
    {
        $this->assertFalse($this->registry->unregister('nonexistent'));
    }

    // ========================
    // Reset
    // ========================

    public function testResetEmptiesTheRegistry(): void
    {
        $this->registry->register('custom', ['default' => 'x', 'input' => 'x']);

        $this->registry->reset();

        // A reset restores the EMPTY mechanism — re-arming the module types is
        // the module's own job at its point of need (FieldTypes::register()).
        $this->assertSame([], $this->registry->all());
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
