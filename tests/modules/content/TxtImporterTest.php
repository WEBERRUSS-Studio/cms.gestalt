<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\ImportRegistry;
use gestalt\TxtImporter;
use PHPUnit\Framework\TestCase;

/**
 * The legacy-TXT importer (v1.3 TASK-16).
 *
 * Format per the row: a source directory whose subdirectories each carry a
 * `txt` file of `key: value` lines (title, content, status). Import rides
 * the shipped creation path (`Collection::create()` — sanitize, blueprint,
 * filename, cache invalidation), never a hand-written .md file: that is
 * the mechanism v1.2 TASK-05 buried a collection with.
 *
 * The safety pin this row must not skip: re-importing must not duplicate
 * or overwrite an operator's edits — an existing slug is reported skipped.
 */
final class TxtImporterTest extends TestCase
{
    private string $source = '';

    private string $slug = '';

    protected function setUp(): void
    {
        ImportRegistry::registerBuiltins();

        $this->source = sys_get_temp_dir() . '/gestalt-txt-src-' . uniqid('', true);
        mkdir($this->source . '/about-us', 0777, true);
        mkdir($this->source . '/team', 0777, true);
        file_put_contents(
            $this->source . '/about-us/txt',
            "title: About Us\ncontent: We build flat-file CMSs.\nstatus: published\n"
        );
        file_put_contents(
            $this->source . '/team/txt',
            "title: The Team\ncontent: Four people, one kanban.\nstatus: draft\n"
        );
        mkdir($this->source . '/no-txt-here', 0777, true);

        $this->slug = 'txt-import-' . substr(md5(uniqid('', true)), 0, 6);
        $collection = new Collection($this->slug);
        $collection->setConfig(['name' => 'Txt Import', 'template' => $this->slug]);
        $this->assertTrue($collection->createDirectory());
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->source));
        exec('rm -rf ' . escapeshellarg(CONTENT_COLLECTIONS_DIR . '/' . $this->slug));
    }

    public function testPagesArriveAsEntriesThroughTheShippedPath(): void
    {
        $importer = new TxtImporter();
        $errors = $importer->validateConfig(['source_dir' => $this->source, 'collection' => $this->slug]);
        $this->assertSame([], $errors);

        $result = $importer->import(['source_dir' => $this->source, 'collection' => $this->slug]);

        $this->assertCount(2, $result);

        $collection = Collection::findByName($this->slug);
        $this->assertNotNull($collection);
        $slugs = array_map(static fn ($entry) => $entry->slug(), $collection->entries()->toArray());
        $this->assertContains('about-us', $slugs);
        $this->assertContains('team', $slugs);

        $about = $collection->find('about-us');
        $this->assertNotNull($about);
        $this->assertSame('About Us', $about->get('title'));
        $this->assertStringContainsString('flat-file', (string) $about->get('content'));
    }

    public function testReImportingSkipsWhatAlreadyExistsInsteadOfOverwriting(): void
    {
        $config = ['source_dir' => $this->source, 'collection' => $this->slug];
        (new TxtImporter())->import($config);

        // The operator edited the imported entry meanwhile — that edit must
        // survive a second import run.
        $collection = Collection::findByName($this->slug);
        $edited = $collection->find('about-us');
        $edited->set('title', 'About Us — edited');
        $edited->save();

        $second = (new TxtImporter())->import($config);

        $skipped = array_values(array_filter($second, static fn ($r) => str_contains((string) $r['status'], 'skip')));
        $this->assertNotEmpty($skipped, 'existing entries are reported as skipped');

        $collection = Collection::findByName($this->slug);
        $this->assertSame('About Us — edited', $collection->find('about-us')->get('title'));
        $this->assertCount(2, $collection->entries()->toArray(), 'no duplicates were created');
    }

    public function testAMissingSourceOrUnknownCollectionIsRefusedByName(): void
    {
        $importer = new TxtImporter();

        $this->assertNotEmpty($importer->validateConfig(['source_dir' => '/nope', 'collection' => $this->slug]));
        $this->assertNotEmpty($importer->validateConfig(['source_dir' => $this->source, 'collection' => 'no-such-collection']));
    }

    public function testOneBrokenPageDoesNotAbandonTheRestOfTheRun(): void
    {
        // Iron Loop at item level: create() refuses an empty title, but the
        // run must report that page and keep importing its neighbors.
        mkdir($this->source . '/broken-page', 0777, true);
        file_put_contents($this->source . '/broken-page/txt', "title: \ncontent: headless.\n");

        $result = (new TxtImporter())->import(['source_dir' => $this->source, 'collection' => $this->slug]);

        $statuses = array_column($result, 'status');
        $this->assertGreaterThan(
            count(array_filter($statuses, static fn ($s) => str_starts_with($s, 'failed'))),
            count(array_filter($statuses, static fn ($s) => $s === 'imported')),
            'the good pages arrived despite the broken one'
        );
        $this->assertNotEmpty(array_filter($statuses, static fn ($s) => str_starts_with($s, 'failed')));
    }
}
