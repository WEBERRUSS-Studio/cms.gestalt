<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\YamlParser;
use PHPUnit\Framework\TestCase;

/**
 * YamlParser::dumpConfig() — the writer that pairs with parse().
 *
 * The core invariant for a config file: read it, write it again, read it again,
 * and nothing changed. api/collections/update.php did not use this writer; it
 * emitted the keys it knew about and dropped the rest of the file, which is how
 * a saved collection setting silently switched the trash off (C44).
 */
final class YamlConfigDumpTest extends TestCase
{
    /** A collection config in the shape a project authors it. */
    private function collectionConfig(): array
    {
        return [
            'name' => 'Journal',
            'template' => 'news',
            'entryTemplate' => 'news-item.php',
            'softDeletes' => true,
            'revisions' => false,
            // A key core does not know: a consuming project may declare its own,
            // and the writer has no right to discard it.
            'publishedOnly' => true,
            'maxEntries' => 25,
            'blueprint' => [
                'fields' => [
                    'title' => ['type' => 'text', 'label' => 'Titel', 'required' => true],
                    'status' => [
                        'type' => 'select',
                        'label' => 'Status',
                        'default' => 'published',
                        'options' => ['published' => 'Veröffentlicht', 'draft' => 'Entwurf'],
                    ],
                    'tags' => ['type' => 'tags', 'label' => 'Tags', 'options' => ['a', 'b']],
                ],
            ],
            'fields' => ['title', 'date', 'content'],
        ];
    }

    public function testTheConfigRoundTripsThroughDumpAndParse(): void
    {
        $config = $this->collectionConfig();
        $yaml = YamlParser::dumpConfig($config);

        $this->assertSame(
            $config,
            YamlParser::parse($yaml),
            "dump -> parse must reproduce the config key for key:\n" . $yaml
        );
    }

    /**
     * The keys the C44 defect destroyed, pinned as text too: a reader of the
     * file (a project, a human, git) sees them, they are not only round-tripping
     * through this parser.
     */
    public function testTheTrashFlagStaysAPlainScalarLine(): void
    {
        $yaml = YamlParser::dumpConfig($this->collectionConfig());

        $this->assertStringContainsString("softDeletes: true\n", $yaml);
        $this->assertStringContainsString("revisions: false\n", $yaml);
        $this->assertMatchesRegularExpression('/^blueprint:$/m', $yaml);
        $this->assertStringContainsString("        published: Veröffentlicht\n", $yaml);
    }

    /**
     * The two existing writers are this one with a fixed root key. If they kept
     * their own loops, the round-trip guarantee would hold for one file and not
     * the next.
     */
    public function testTheBlueprintAndFieldsWritersAreTheSameDumper(): void
    {
        $fields = $this->collectionConfig()['blueprint']['fields'];

        $this->assertSame(
            YamlParser::dumpConfig(['blueprint' => ['fields' => $fields]]),
            YamlParser::dumpBlueprint($fields),
        );
        $this->assertSame(
            YamlParser::dumpConfig(['fields' => $fields]),
            YamlParser::dumpFields($fields),
        );
        // The blueprint writer's documented shape (its own test pins the content).
        $this->assertStringStartsWith("blueprint:\n  fields:\n", YamlParser::dumpBlueprint($fields));
    }

    /**
     * The shipped collection configs survive a dump/parse cycle. These files are
     * what real installations hold, so they are the input, not an invented one.
     */
    public function testEveryShippedCollectionConfigRoundTrips(): void
    {
        $files = glob(CONTENT_COLLECTIONS_DIR . '/*/_config.yml') ?: [];
        $this->assertNotCount(0, $files, 'no shipped collection config to check');

        foreach ($files as $file) {
            $config = YamlParser::parse((string) file_get_contents($file));
            $this->assertSame(
                $config,
                YamlParser::parse(YamlParser::dumpConfig($config)),
                'round trip changed ' . $file
            );
        }
    }
}
