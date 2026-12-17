<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\ImportRegistry;
use gestalt\WxrImporter;
use PHPUnit\Framework\TestCase;

/**
 * The WordPress WXR importer (v1.3 TASK-16).
 *
 * Parsed from the real export shape, not the sketch's shortcuts: the slug
 * lives in `wp:post_name` (the sketch read `$item->slug`, which is empty
 * in a WXR file), the body in `content:encoded`, and the state in
 * `wp:status` — `publish` becomes our `published`, `draft` stays a draft
 * instead of the sketch's hard-coded "everything published". Attachments
 * are skipped (uploads belong to the media pipeline, not to entries).
 */
final class WxrImporterTest extends TestCase
{
    private string $xml = '';

    private string $slug = '';

    protected function setUp(): void
    {
        ImportRegistry::registerBuiltins();

        $dir = sys_get_temp_dir() . '/gestalt-wxr-' . uniqid('', true);
        mkdir($dir, 0777, true);
        $this->xml = $dir . '/export.xml';
        file_put_contents($this->xml, $this->wxrFixture());

        $this->slug = 'wxr-import-' . substr(md5(uniqid('', true)), 0, 6);
        $collection = new Collection($this->slug);
        $collection->setConfig(['name' => 'WXR Import', 'template' => $this->slug]);
        $this->assertTrue($collection->createDirectory());
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg(dirname($this->xml)));
        exec('rm -rf ' . escapeshellarg(CONTENT_COLLECTIONS_DIR . '/' . $this->slug));
    }

    private function wxrFixture(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0"
                 xmlns:content="http://purl.org/rss/1.0/modules/content/"
                 xmlns:wp="http://wordpress.org/export/1.2/">
              <channel>
                <title>Old Site</title>
                <item>
                  <title>Hello from WordPress</title>
                  <link>https://old.example/hello-world/</link>
                  <pubDate>Tue, 03 Jan 2023 10:00:00 +0000</pubDate>
                  <content:encoded><![CDATA[The <strong>old</strong> body.]]></content:encoded>
                  <wp:post_name>hello-world</wp:post_name>
                  <wp:status>publish</wp:status>
                  <wp:post_type>post</wp:post_type>
                </item>
                <item>
                  <title>Unfinished Draft</title>
                  <pubDate>Mon, 12 Jun 2023 08:00:00 +0000</pubDate>
                  <content:encoded>Work in progress</content:encoded>
                  <wp:post_name>unfinished</wp:post_name>
                  <wp:status>draft</wp:status>
                  <wp:post_type>post</wp:post_type>
                </item>
                <item>
                  <title>image.png</title>
                  <wp:post_name>12</wp:post_name>
                  <wp:status>inherit</wp:status>
                  <wp:post_type>attachment</wp:post_type>
                </item>
              </channel>
            </rss>
            XML;
    }

    public function testPostsArriveWithSlugsDatesAndMappedStatus(): void
    {
        $importer = new WxrImporter();
        $this->assertSame([], $importer->validateConfig(['xml_file' => $this->xml, 'collection' => $this->slug]));

        $result = $importer->import(['xml_file' => $this->xml, 'collection' => $this->slug]);

        // The attachment is skipped — two posts, not three entries.
        $this->assertCount(2, $result);

        $collection = Collection::findByName($this->slug);
        $this->assertNotNull($collection);

        $hello = $collection->find('hello-world');
        $this->assertNotNull($hello, 'wp:post_name is the slug');
        $this->assertSame('Hello from WordPress', $hello->get('title'));
        $this->assertSame('2023-01-03', $hello->get('date'), 'pubDate keeps the entry date');
        $this->assertStringContainsString('old', (string) $hello->get('content'));

        $draft = $collection->find('unfinished');
        $this->assertNotNull($draft);
        $this->assertSame('draft', (string) $draft->get('status'), 'wp:status maps, it does not flatten');
    }

    public function testAFileThatIsNotXMLIsRefusedNotHalfImported(): void
    {
        $broken = dirname($this->xml) . '/broken.xml';
        file_put_contents($broken, 'this is not xml at all');

        $importer = new WxrImporter();
        $this->expectException(\InvalidArgumentException::class);
        $importer->import(['xml_file' => $broken, 'collection' => $this->slug]);
    }

    public function testAMissingFileIsReportedByValidateConfig(): void
    {
        $importer = new WxrImporter();
        $this->assertNotEmpty($importer->validateConfig(['xml_file' => '/nope.xml', 'collection' => $this->slug]));
    }

    /**
     * EXIT-12 (issue #556): an unparseable pubDate silently became TODAY and
     * wp:post_date — sitting in the same item — was never consulted. The
     * decision at the row: post_date fallback, and every substitution NAMED
     * in the run line (the EXIT-11 honesty family: the loss is named where
     * the operator stands — the synchronous run output is the alarm channel).
     */
    private function writeDateFixture(string $items): string
    {
        $file = dirname($this->xml) . '/dates-' . substr(md5(uniqid('', true)), 0, 6) . '.xml';
        file_put_contents($file, <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0"
                 xmlns:content="http://purl.org/rss/1.0/modules/content/"
                 xmlns:wp="http://wordpress.org/export/1.2/">
              <channel>
                <title>Old Site</title>
                {$items}
              </channel>
            </rss>
            XML);
        return $file;
    }

    public function testACorruptPubDateFallsBackToPostDateAndNamesTheSubstitution(): void
    {
        // Red first on main: shipped answers 2026-today in silence and the
        // report line says only 'imported'.
        $file = $this->writeDateFixture(<<<ITEM
            <item>
              <title>Mangled Date Post</title>
              <pubDate>not a date at all</pubDate>
              <content:encoded>Body.</content:encoded>
              <wp:post_name>mangled</wp:post_name>
              <wp:status>publish</wp:status>
              <wp:post_type>post</wp:post_type>
              <wp:post_date>2021-05-17 09:00:00</wp:post_date>
            </item>
            ITEM);

        $importer = new WxrImporter();
        $report = $importer->import(['xml_file' => $file, 'collection' => $this->slug]);

        $collection = Collection::findByName($this->slug);
        $this->assertNotNull($collection);
        $entry = $collection->find('mangled');
        $this->assertNotNull($entry);
        $this->assertSame(
            '2021-05-17',
            (string) $entry->get('date'),
            'wp:post_date is the fallback — shipped imported today in silence'
        );
        $this->assertStringContainsString('date from wp:post_date', $report[0]['status'], 'the substitution is named in the run line');
    }

    public function testBothDatesUnparseableStillImportsButNamesTheSubstitution(): void
    {
        // Today stands as the LAST resort — the silent default is what dies.
        $file = $this->writeDateFixture(<<<ITEM
            <item>
              <title>No Usable Date</title>
              <pubDate>garbage pubdate</pubDate>
              <content:encoded>Body.</content:encoded>
              <wp:post_name>dateless</wp:post_name>
              <wp:status>publish</wp:status>
              <wp:post_type>post</wp:post_type>
              <wp:post_date>also garbage</wp:post_date>
            </item>
            ITEM);

        $importer = new WxrImporter();
        $report = $importer->import(['xml_file' => $file, 'collection' => $this->slug]);

        $collection = Collection::findByName($this->slug);
        $this->assertNotNull($collection);
        $entry = $collection->find('dateless');
        $this->assertNotNull($entry, 'the item is not discarded over one corrupt date field');
        $this->assertSame(date('Y-m-d'), (string) $entry->get('date'), 'today stands as the last resort');
        $this->assertStringContainsString(
            'neither pubDate nor wp:post_date parsed',
            $report[0]['status'],
            'the substitution is named — shipped the line said only imported'
        );
    }

    public function testAWellFormedPubDateStaysUnannotated(): void
    {
        // The clean path keeps the bare 'imported' line — the arm does not
        // newly chatter over well-formed exports (the existing date pin rides).
        $importer = new WxrImporter();
        $report = $importer->import(['xml_file' => $this->xml, 'collection' => $this->slug]);

        foreach ($report as $line) {
            $this->assertSame('imported', $line['status'], 'no note without a substitution');
        }
    }
}
