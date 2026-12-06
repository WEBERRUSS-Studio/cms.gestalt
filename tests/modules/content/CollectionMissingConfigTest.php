<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use PHPUnit\Framework\TestCase;

/**
 * A collection directory whose `_config.yml` is missing (C45).
 *
 * Measured on the E2E stack after deleting `news/_config.yml` and keeping its
 * entries: the collection is still listed and editable, but the contract that
 * file carries is replaced by defaults without any signal — blueprint 12 fields
 * -> 4 (values in the other fields stop being returned by the API and vanish
 * from the entry editor although the file keeps them), `type: globals` ->
 * "collection", `softDeletes: true` -> false (a delete unlinks the file instead
 * of moving it to content/trash/), entryTemplate `news-item.php` -> `news.php`,
 * and the panel's own form can no longer create an entry there: 400 with
 * {"date": ["The date format is invalid."]}.
 *
 * The decision this test holds: the collection STAYS a collection (its content
 * must remain reachable), and the state is NAMED — `hasMissingConfig()` /
 * `configMissing` — so a caller can act on it instead of reading the fallback
 * values as declarations.
 */
class CollectionMissingConfigTest extends TestCase
{
    private string $name;
    private string $dir;

    protected function setUp(): void
    {
        $this->name = 'c45-phantom-' . substr(md5(uniqid('', true)), 0, 8);
        $this->dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        mkdir($this->dir, 0777, true);
        file_put_contents($this->dir . '/einem.md', "=== title\nErster Eintrag\n=== content\nText\n");
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    public function testDirectoryWithoutConfigIsStillListedSoItsEntriesStayReachable(): void
    {
        $collection = new Collection($this->name);

        $this->assertTrue($collection->exists(), 'the directory is there — the content exists');
        $this->assertTrue($collection->hasMissingConfig());
        $this->assertContains(
            $this->name,
            array_map(static fn (Collection $c): string => $c->slug(), Collection::all()),
            'dropping it from all() would make existing content unreachable in panel and frontend',
        );
        $this->assertSame(1, $collection->entries()->count(), 'its entries stay readable');
    }

    public function testTheApiCarriesTheStateSoTheFallbackIsNotReadAsADeclaration(): void
    {
        $array = (new Collection($this->name))->toArray();

        $this->assertTrue($array['configMissing']);
        // The values below are the fallback, not declarations — this is exactly
        // what looks like a configured collection without the flag above.
        $this->assertSame(['title', 'date', 'excerpt', 'content'], $array['fields']);
        $this->assertFalse((new Collection($this->name))->softDeletesEnabled());
        $this->assertSame('collection', (new Collection($this->name))->type());

        file_put_contents($this->dir . '/_config.yml', "name: Real\nsoftDeletes: true\n");
        $configured = new Collection($this->name);
        $this->assertFalse($configured->hasMissingConfig());
        $this->assertFalse($configured->toArray()['configMissing']);
        $this->assertTrue($configured->softDeletesEnabled());
    }

    public function testCreatingTheCollectionCompletesItInsteadOfRefusingIt(): void
    {
        // api/collections/create.php guards on exists(); the half-installed case
        // must fall through to createDirectory(), which writes the missing file.
        $collection = new Collection($this->name);
        $collection->setConfig(['name' => ucfirst($this->name), 'fields' => ['title', 'content']]);

        $this->assertTrue($collection->createDirectory());
        $this->assertFileExists($this->dir . '/_config.yml');
        $this->assertFalse((new Collection($this->name))->hasMissingConfig());
    }

    public function testACollectionDeclaredWithoutADirectoryIsNotReportedAsMissingItsConfig(): void
    {
        // site config can declare a collection that has no directory yet. That is
        // a different state — the flag must not cry wolf on it.
        $collection = Collection::fromConfig('c45-site-only-' . substr(md5(uniqid('', true)), 0, 8), ['name' => 'Site only']);

        $this->assertFalse($collection->exists());
        $this->assertFalse($collection->hasMissingConfig());
        $this->assertFalse($collection->toArray()['configMissing']);
    }
}
