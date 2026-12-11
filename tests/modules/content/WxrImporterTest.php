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
}
