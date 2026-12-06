<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Collection::fileConfig() — the config of the collection's own `_config.yml`.
 *
 * A writer that updates a collection config needs the file's own keys as its
 * base. api/collections/update.php used the six keys its code knew instead, so a
 * saved setting rewrote the file and everything the collection declared beyond
 * those six disappeared — `softDeletes` among them, which made every later
 * delete unrecoverable (C44). The application view (config()/fields()) is the
 * wrong base for that write: it carries the site-config overrides, the
 * `_fields.yml` blueprint and the injected defaults, and writing those into
 * `_config.yml` would bake another layer's decision into this file.
 */
final class CollectionFileConfigTest extends TestCase
{
    private string $name = '';
    private string $dir = '';

    private function makeDirWith(string $configYaml, ?string $fieldsYaml = null): Collection
    {
        $this->name = 'c44-fileconfig-' . substr(md5(uniqid('', true)), 0, 8);
        $this->dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        mkdir($this->dir, 0755, true);
        file_put_contents($this->dir . '/_config.yml', $configYaml);
        if ($fieldsYaml !== null) {
            file_put_contents($this->dir . '/_fields.yml', $fieldsYaml);
        }
        return new Collection($this->name);
    }

    protected function tearDown(): void
    {
        if ($this->dir === '' || !is_dir($this->dir)) {
            return;
        }
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testItHoldsEveryKeyTheFileDeclaresIncludingTheTrashFlag(): void
    {
        $collection = $this->makeDirWith(implode("\n", [
            'name: Journal',
            'template: news',
            'entryTemplate: news-item.php',
            'softDeletes: true',
            'revisions: false',
            'blueprint:',
            '  fields:',
            '    title:',
            '      type: text',
            '      label: Titel',
            '',
        ]));

        $file = $collection->fileConfig();

        foreach (['name', 'template', 'entryTemplate', 'softDeletes', 'revisions', 'blueprint'] as $key) {
            $this->assertArrayHasKey($key, $file, "the file's own '$key' must be reachable for a writer");
        }
        $this->assertTrue($file['softDeletes']);
        $this->assertFalse($file['revisions'], 'a deliberate false survives as a false, not as absent');
        $this->assertSame(
            ['type' => 'text', 'label' => 'Titel'],
            $file['blueprint']['fields']['title'],
        );
    }

    public function testItIsNotTheApplicationView(): void
    {
        // The file declares neither `fields` nor a blueprint. fields() then answers
        // with the injected defaults, and _fields.yml would add a blueprint on top
        // of the config. Neither belongs in a rewrite of _config.yml.
        $collection = $this->makeDirWith(
            implode("\n", ['name: Team', 'template: team', ''])
            ,
            implode("\n", ['fields:', '  email:', '    type: text', ''])
        );

        $this->assertSame(['name' => 'Team', 'template' => 'team'], $collection->fileConfig());
        $this->assertSame(
            ['title', 'date', 'excerpt', 'content'],
            $collection->get('fields'),
            'the app view carries the injected defaults the file never declared'
        );
        $this->assertContains('email', $collection->fields(), 'and the _fields.yml blueprint');
        $this->assertArrayNotHasKey('blueprint', $collection->fileConfig(), 'which the file itself does not');
    }

    /**
     * The reader half of the same file: softDeletesEnabled() answers from
     * _config.yml, so a writer that keeps the key keeps the behavior — and one
     * that drops it switches the trash off, which is what C44 measured.
     */
    public function testTheFlagItCarriesIsTheFlagTheReaderUses(): void
    {
        $collection = $this->makeDirWith(
            implode("\n", ['name: Journal', 'template: news', 'softDeletes: true', ''])
        );

        $this->assertTrue($collection->softDeletesEnabled());
        $this->assertTrue($collection->fileConfig()['softDeletes']);
    }
}
