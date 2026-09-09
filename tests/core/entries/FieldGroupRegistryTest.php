<?php

declare(strict_types=1);

namespace gestalt\tests\core\entries;

use gestalt\FieldGroupRegistry;
use gestalt\Blueprint;
use PHPUnit\Framework\TestCase;

/**
 * FieldGroupRegistry-Tests.
 *
 * Testet load(), get(), register(), all(), expand()
 * und die Integration mit Blueprint.
 */
class FieldGroupRegistryTest extends TestCase
{
    private FieldGroupRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = FieldGroupRegistry::instance();
        $this->registry->reset();
    }

    // ========================
    // Singleton
    // ========================

    public function testSingletonReturnsSameInstance(): void
    {
        $a = FieldGroupRegistry::instance();
        $b = FieldGroupRegistry::instance();
        $this->assertSame($a, $b);
    }

    // ========================
    // Programmatic Registration
    // ========================

    public function testRegisterGroup(): void
    {
        $this->registry->register('seo-fields', [
            'meta_title' => ['type' => 'text', 'label' => 'Meta Title'],
            'meta_desc'  => ['type' => 'textarea', 'label' => 'Meta Description'],
        ]);

        $this->assertTrue($this->registry->has('seo-fields'));
        $group = $this->registry->get('seo-fields');
        $this->assertArrayHasKey('fields', $group);
        $this->assertArrayHasKey('meta_title', $group['fields']);
    }

    public function testGetNonExistentGroupReturnsNull(): void
    {
        $this->assertNull($this->registry->get('nonexistent'));
    }

    public function testAllReturnsAllGroups(): void
    {
        $this->registry->register('group-a', ['field1' => ['type' => 'text']]);
        $this->registry->register('group-b', ['field2' => ['type' => 'text']]);

        $all = $this->registry->all();
        $this->assertArrayHasKey('group-a', $all);
        $this->assertArrayHasKey('group-b', $all);
    }

    // ========================
    // Unregister
    // ========================

    public function testUnregisterExistingGroup(): void
    {
        $this->registry->register('to-remove', ['f' => ['type' => 'text']]);
        $this->assertTrue($this->registry->unregister('to-remove'));
        $this->assertFalse($this->registry->has('to-remove'));
    }

    public function testUnregisterNonExistingReturnsFalse(): void
    {
        $this->assertFalse($this->registry->unregister('nonexistent'));
    }

    // ========================
    // Expand
    // ========================

    public function testExpandMergesGroups(): void
    {
        $this->registry->register('group-a', [
            'field_a' => ['type' => 'text', 'label' => 'Field A'],
        ]);
        $this->registry->register('group-b', [
            'field_b' => ['type' => 'textarea', 'label' => 'Field B'],
        ]);

        $config = [
            'extends' => ['group-a', 'group-b'],
            'fields'  => [
                'inline' => ['type' => 'text', 'label' => 'Inline'],
            ],
        ];

        $result = $this->registry->expand($config);

        $this->assertArrayNotHasKey('extends', $result);
        $this->assertArrayHasKey('field_a', $result['fields']);
        $this->assertArrayHasKey('field_b', $result['fields']);
        $this->assertArrayHasKey('inline', $result['fields']);
    }

    public function testExpandInlineOverridesGroup(): void
    {
        $this->registry->register('base', [
            'title' => ['type' => 'text', 'label' => 'Base Title'],
        ]);

        $config = [
            'extends' => ['base'],
            'fields'  => [
                'title' => ['type' => 'text', 'label' => 'Override Title'],
            ],
        ];

        $result = $this->registry->expand($config);
        $this->assertSame('Override Title', $result['fields']['title']['label']);
    }

    public function testExpandLaterGroupOverridesEarlier(): void
    {
        $this->registry->register('first', [
            'shared' => ['type' => 'text', 'label' => 'First'],
        ]);
        $this->registry->register('second', [
            'shared' => ['type' => 'textarea', 'label' => 'Second'],
        ]);

        $config = [
            'extends' => ['first', 'second'],
            'fields'  => [],
        ];

        $result = $this->registry->expand($config);
        $this->assertSame('textarea', $result['fields']['shared']['type']);
        $this->assertSame('Second', $result['fields']['shared']['label']);
    }

    public function testExpandNoExtendsReturnsUnmodified(): void
    {
        $config = [
            'fields' => ['f' => ['type' => 'text']],
        ];

        $result = $this->registry->expand($config);
        $this->assertArrayHasKey('fields', $result);
        $this->assertArrayHasKey('f', $result['fields']);
    }

    public function testExpandNonExistentGroupSilentlySkipped(): void
    {
        $config = [
            'extends' => ['nonexistent'],
            'fields'  => ['f' => ['type' => 'text']],
        ];

        $result = $this->registry->expand($config);
        $this->assertArrayHasKey('f', $result['fields']);
    }

    // ========================
    // Reset
    // ========================

    public function testResetClearsAllGroups(): void
    {
        $this->registry->register('temp', ['f' => ['type' => 'text']]);
        $this->registry->reset();
        $this->assertFalse($this->registry->has('temp'));
    }

    // ========================
    // Blueprint Integration
    // ========================

    public function testBlueprintWithExtends(): void
    {
        $this->registry->register('seo-fields', [
            'meta_title' => ['type' => 'text', 'label' => 'Meta Title'],
        ]);

        $bp = new Blueprint([
            'extends' => ['seo-fields'],
            'fields'  => [
                'body' => ['type' => 'markdown'],
            ],
        ]);

        $schema = $bp->formSchema();
        $this->assertArrayHasKey('meta_title', $schema);
        $this->assertArrayHasKey('body', $schema);
        $this->assertSame('Meta Title', $schema['meta_title']['label']);
    }

    public function testBlueprintWithoutExtendsUnchanged(): void
    {
        // Existing blueprints without 'extends' should parse identically
        $bp = new Blueprint([
            'fields' => [
                'title' => ['type' => 'text'],
                'body'  => ['type' => 'markdown'],
            ],
        ]);

        $schema = $bp->formSchema();
        $this->assertArrayHasKey('title', $schema);
        $this->assertArrayHasKey('body', $schema);
        $this->assertArrayNotHasKey('extends', $schema);
    }

    public function testBlueprintMultipleExtends(): void
    {
        $this->registry->register('seo-fields', [
            'meta_title' => ['type' => 'text', 'label' => 'Meta Title'],
        ]);
        $this->registry->register('author-fields', [
            'author_name' => ['type' => 'text', 'label' => 'Author'],
        ]);

        $bp = new Blueprint([
            'extends' => ['seo-fields', 'author-fields'],
            'fields'  => [
                'body' => ['type' => 'markdown'],
            ],
        ]);

        $schema = $bp->formSchema();
        $this->assertArrayHasKey('meta_title', $schema);
        $this->assertArrayHasKey('author_name', $schema);
        $this->assertArrayHasKey('body', $schema);
    }
}
