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

    // ========================
    // File loading (ARCH-01 finding 2)
    // ========================

    public function testLoadReadsGroupFilesFromDisk(): void
    {
        // The shipped tree carries no example groups (the v1.3 board's
        // note), so this path had never run in a test: a group file on
        // disk reached YamlParser::parse() spelled as a class that does
        // not exist in that namespace — a runtime fatal waiting for the
        // first admin who adds a group. The instance is built around a
        // scratch directory instead of site/fields/, so no run ever
        // writes versioned state (decisions 0014/0016).
        $dir = BASE_PATH . '/tests/tmp/field-group-load-' . uniqid() . '/fields';
        mkdir($dir, 0o777, true);
        file_put_contents(
            $dir . '/test-group.yml',
            "title: Test Group\nfields:\n  test_field:\n    type: text\n    label: Test\n"
        );

        try {
            $ref = new \ReflectionClass(FieldGroupRegistry::class);
            $registry = $ref->newInstanceWithoutConstructor();
            $ref->getProperty('groupsDir')->setValue($registry, $dir);
            $ref->getProperty('loaded')->setValue($registry, false);

            $result = $registry->load();

            $group = $result->get('test-group');
            $this->assertIsArray($group, 'the group file must be registered under its slug');
            $this->assertArrayHasKey('fields', $group);
            $this->assertArrayHasKey('test_field', $group['fields']);
            $this->assertSame('text', $group['fields']['test_field']['type']);
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
            rmdir(dirname($dir));
        }
    }
}
