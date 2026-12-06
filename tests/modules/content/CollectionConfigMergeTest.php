<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\CollectionConfig;
use PHPUnit\Framework\TestCase;

/**
 * CollectionConfig::merge() — the carry-over rules of a collection save (C44).
 *
 * PILLAR-07 wave 3 moved these rules out of api/collections/update.php; the
 * endpoint's wire contract is pinned by tests/api/ContentBundleEndpointsTest.
 * What the HTTP test cannot isolate is the shape of the resulting config —
 * which keys survive a save that does not mention them. That is the whole of
 * C44: a save that rebuilt the file from the keys it knew dropped
 * `softDeletes: true`, and with it the recoverability of every later delete.
 *
 * Fixtures live in the content scratch tree (tests/tmp/content, rebuilt every
 * run — decision 0016) under a unique slug, like CollectionFileConfigTest.
 */
final class CollectionConfigMergeTest extends TestCase
{
    private string $name = '';

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->name = 'w3-merge-' . substr(md5(uniqid('', true)), 0, 8);
        $this->dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        mkdir($this->dir, 0755, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    public function testKeysTheRequestDoesNotCarrySurviveTheMerge(): void
    {
        $this->writeConfig(implode("\n", [
            'name: News',
            'template: news',
            'softDeletes: true',
            'revisions: false',
            'blueprint:',
            '  fields:',
            '    title:',
            '      type: text',
            '      label: Title',
            '']));

        $config = CollectionConfig::merge($this->collection(), [
            'name' => '',
            'template' => '',
            'entryTemplate' => '',
            'fields' => null,
            'blueprint' => null,
        ]);

        $this->assertSame('News', $config['name'], 'an empty title falls back to the stored name');
        $this->assertSame('news', $config['template']);
        $this->assertTrue($config['softDeletes']);
        $this->assertFalse($config['revisions'], 'a flag the request never mentions is kept, not defaulted');
        $this->assertSame(
            ['title' => ['type' => 'text', 'label' => 'Title']],
            $config['blueprint']['fields']
        );
    }

    public function testAnAbsentSoftDeletesFlagIsNotReadAsFalse(): void
    {
        $this->writeConfig("name: News\nsoftDeletes: true\n");

        $config = CollectionConfig::merge($this->collection(), [
            'name' => 'News',
            'template' => '',
            'entryTemplate' => '',
        ]);

        $this->assertTrue($config['softDeletes']);
    }

    public function testADeclaredSoftDeletesFlagIsWrittenAsABoolean(): void
    {
        $this->writeConfig("name: News\nsoftDeletes: true\n");

        $config = CollectionConfig::merge($this->collection(), [
            'name' => 'News',
            'template' => '',
            'entryTemplate' => '',
            'softDeletes' => 'false',
        ]);

        $this->assertFalse($config['softDeletes'], 'the form sends the string "false"');
    }

    public function testAFieldsListArrivesAsANameArray(): void
    {
        $this->writeConfig("name: News\nfields:\n  - title\n");

        $config = CollectionConfig::merge($this->collection(), [
            'name' => 'News',
            'template' => '',
            'entryTemplate' => '',
            'fields' => 'title, date , excerpt',
        ]);

        $this->assertSame(['title', 'date', 'excerpt'], $config['fields']);

        $arrayShape = CollectionConfig::merge($this->collection(), [
            'name' => 'News',
            'template' => '',
            'entryTemplate' => '',
            'fields' => ['title' => ['type' => 'text']],
        ]);
        $this->assertSame(['title' => ['type' => 'text']], $arrayShape['fields']);
    }

    public function testABlueprintJsonReplacesTheStoredSchema(): void
    {
        $this->writeConfig("name: News\nblueprint:\n  fields:\n    title:\n      type: text\n");

        $config = CollectionConfig::merge($this->collection(), [
            'name' => 'News',
            'template' => '',
            'entryTemplate' => '',
            'blueprint' => json_encode(['fields' => ['lead' => ['type' => 'textarea']]]),
        ]);

        $this->assertSame(['lead' => ['type' => 'textarea']], $config['blueprint']['fields']);

        // Broken JSON leaves the stored schema alone — the endpoint reports no
        // error for it, so the safe behavior is to change nothing.
        $untouched = CollectionConfig::merge($this->collection(), [
            'name' => 'News',
            'template' => '',
            'entryTemplate' => '',
            'blueprint' => '{not json',
        ]);
        $this->assertSame(['title' => ['type' => 'text']], $untouched['blueprint']['fields']);
    }

    public function testAGlobalsCollectionStaysGlobals(): void
    {
        $this->writeConfig("name: Footer\ntype: globals\n");

        $config = CollectionConfig::merge($this->collection(), [
            'name' => 'Footer',
            'template' => '',
            'entryTemplate' => '',
        ]);

        $this->assertSame('globals', $config['type'], 'the flag is what makes it the singleton');
    }

    private function collection(): Collection
    {
        $collection = Collection::findByName($this->name);
        $this->assertNotNull($collection, 'the scratch collection must be discoverable');

        return $collection;
    }

    private function writeConfig(string $yaml): void
    {
        file_put_contents($this->dir . '/_config.yml', $yaml);
    }
}