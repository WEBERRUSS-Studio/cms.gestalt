<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use PHPUnit\Framework\TestCase;

/**
 * A collection created through api/collections/create.php must keep the trash
 * behavior it declares (C31).
 *
 * The E2E fixture seeds its own collections, because a project checkout carries
 * the project's content and not the demo content. The trash specs delete an
 * entry and look for it in the trash again — recoverable only in a collection
 * declaring `softDeletes`. The fixture could declare name, template and fields
 * through the endpoint, but softDeletes never reached _config.yml, so every
 * collection the API created deleted entries beyond recovery and the two trash
 * specs failed for a reason that was not the panel's.
 */
class CollectionSoftDeletesTest extends TestCase
{
    private string $name;
    private string $dir;

    protected function setUp(): void
    {
        $this->name = 'c31-softdeletes-' . substr(md5(uniqid('', true)), 0, 8);
        $this->dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->dir)) {
            return;
        }
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testCreateDirectoryWritesTheDeclaredSoftDeletes(): void
    {
        $collection = Collection::fromConfig($this->name, [
            'name'    => 'Journal',
            'template' => 'news',
            'fields'  => ['title', 'date', 'content'],
            'softDeletes' => true,
        ]);

        $this->assertTrue($collection->createDirectory(), 'the collection directory was created');
        $this->assertStringContainsString(
            "softDeletes: true\n",
            (string) file_get_contents($this->dir . '/_config.yml'),
            'the writer keeps the declared key'
        );

        // The reader half: a fresh instance must answer from the file the writer
        // produced, because that file — not the caller's array — is the contract.
        $this->assertTrue((new Collection($this->name))->softDeletesEnabled());
    }

    public function testACollectionThatDoesNotDeclareItStillDeletesOutright(): void
    {
        $collection = Collection::fromConfig($this->name, [
            'name'    => 'Team',
            'template' => 'team',
            'fields'  => ['title', 'content'],
        ]);

        $this->assertTrue($collection->createDirectory());
        $this->assertStringNotContainsString(
            'softDeletes',
            (string) file_get_contents($this->dir . '/_config.yml'),
            'nothing is invented for a collection that did not ask for it'
        );
        $this->assertFalse((new Collection($this->name))->softDeletesEnabled());
    }
}
