<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use gestalt\Collection;
use gestalt\Entry;
use gestalt\utils\ContentReader;
use PHPUnit\Framework\TestCase;

/**
 * Roundtrip of a structure field: form -> API -> entry file -> form (task E32).
 *
 * Measured in the running panel. Saving a filled block reported "Saved" while
 * the value reached the entry as the text "[object Object]" and re-rendered
 * zero blocks. Three separate breaks were measured, each with its own test here:
 *
 *   1. transport  - Api.post() appended the array into FormData, which
 *                   stringifies it: "[object Object]".
 *   2. validation - Blueprint::validateField() had no 'structure' branch, so
 *                   structure fell to validateDefaultType and every real value
 *                   was rejected: "Social Media (Label + Link) must be a string."
 *   3. storage    - Entry::save() wrote arrays with implode(', ', $value),
 *                   which turns a list of blocks into "Array, Array".
 *
 * The tests assert the roundtrip, not just that a payload is accepted.
 */
class StructureFieldRoundtripTest extends TestCase
{
    private string $testDir;

    private const FIELDS = [
        'social_items' => [
            'type' => 'structure',
            'label' => 'Social Media (Label + Link)',
            'fields' => [
                'label' => ['type' => 'text', 'label' => 'Label'],
                'url' => ['type' => 'url', 'label' => 'Link'],
            ],
        ],
    ];

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-structure-test-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->testDir)) {
            foreach (array_diff(scandir($this->testDir), ['.', '..']) as $file) {
                @unlink($this->testDir . DIRECTORY_SEPARATOR . $file);
            }
            @rmdir($this->testDir);
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    private function blueprint(): Blueprint
    {
        $bp = new Blueprint();
        $bp->parse(['fields' => self::FIELDS]);
        return $bp;
    }

    // ── 1. validation: a structure value is a list of blocks ──────────────

    public function testArrayOfBlocksIsValid(): void
    {
        $result = $this->blueprint()->validate([
            'social_items' => [
                ['label' => 'Instagram', 'url' => 'https://instagram.com/weberruss'],
                ['label' => 'Github', 'url' => ''],
            ],
        ]);

        $this->assertTrue($result['valid'], var_export($result['errors'], true));
    }

    public function testScalarIsRejectedAsList(): void
    {
        // The exact shape the old transport produced before it was fixed.
        $result = $this->blueprint()->validate(['social_items' => '[object Object]']);

        $this->assertFalse($result['valid']);
        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('list of blocks', $result['errors'][0]);
        $this->assertStringNotContainsString('must be a string', $result['errors'][0]);
    }

    public function testEmptyStructureIsAllowed(): void
    {
        $result = $this->blueprint()->validate(['social_items' => []]);
        $this->assertTrue($result['valid'], var_export($result['errors'], true));
    }

    public function testRequiredSubFieldIsEnforcedPerBlock(): void
    {
        $bp = new Blueprint();
        $bp->parse(['fields' => [
            'nav_items' => [
                'type' => 'structure',
                'label' => 'Nav',
                'fields' => [
                    'label' => ['type' => 'text', 'label' => 'Label', 'required' => true],
                ],
            ],
        ]]);

        $result = $bp->validate(['nav_items' => [['label' => 'Impressum'], ['label' => '']]]);

        $this->assertFalse($result['valid']);
        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('block 2', $result['errors'][0]);
        $this->assertStringContainsString('Label is required', $result['errors'][0]);
    }

    // ── 2. storage: written as JSON, read back as a list ──────────────────

    public function testSaveStoresBlocksAsJsonAndReadsThemBack(): void
    {
        $collection = Collection::fromConfig('contact', [
            'type' => 'globals',
            'blueprint' => ['fields' => self::FIELDS],
        ]);

        $entry = new Entry($this->testDir, 'globals.md', $collection);
        $result = $entry->save([
            'title' => 'contact',
            'social_items' => [
                ['label' => 'Instagram', 'url' => 'https://instagram.com/weberruss'],
                ['label' => 'Github', 'url' => 'https://github.com/weberruss'],
            ],
        ], true);

        $this->assertTrue($result !== false, 'save failed');

        $raw = file_get_contents($this->testDir . '/globals.md');
        $this->assertIsString($raw);

        // Not "Array, Array" and not "[object Object]" - a real JSON list.
        $this->assertStringNotContainsString('Array, Array', $raw);
        $this->assertStringNotContainsString('[object Object]', $raw);

        $section = $this->fieldSection($raw, 'social_items');
        $decoded = json_decode($section, true);
        $this->assertIsArray($decoded, 'stored section is not a JSON list: ' . $section);
        $this->assertSame('Instagram', $decoded[0]['label']);
        $this->assertSame('https://github.com/weberruss', $decoded[1]['url']);

        // And the API view of the entry hands the editor a list, not a string.
        $fresh = new Entry($this->testDir, 'globals.md', $collection);
        $fields = $fresh->toArray()['fields'] ?? [];
        $this->assertIsArray($fields['social_items']);
        $this->assertSame(
            [['label' => 'Instagram', 'url' => 'https://instagram.com/weberruss'],
             ['label' => 'Github', 'url' => 'https://github.com/weberruss']],
            $fields['social_items']
        );
    }

    public function testFlatScalarListIsStillStoredCommaJoined(): void
    {
        // Regression guard: tags and similar flat lists keep their old format.
        $collection = Collection::fromConfig('news', [
            'blueprint' => ['fields' => ['tags' => ['type' => 'tags', 'label' => 'Tags']]],
        ]);

        $entry = new Entry($this->testDir, '2024-06-15.post.md', $collection);
        $entry->save(['title' => 'Post', 'tags' => ['a', 'b', 'c']], true);

        $raw = (string) file_get_contents($this->testDir . '/2024-06-15.post.md');
        $this->assertStringContainsString('a, b, c', $raw);
        $this->assertStringNotContainsString('["a","b","c"]', $raw);
    }

    /**
     * Read one field's stored value out of an entry file — through the
     * unified reader, the way every consumer reads it (FORMAT-01/02).
     */
    private function fieldSection(string $raw, string $field): string
    {
        $fields = ContentReader::read($raw);
        if (!array_key_exists($field, $fields)) {
            $this->fail("field '{$field}' not found in:\n" . $raw);
        }
        return (string) $fields[$field];
    }
}
