<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Content;
use gestalt\Entry;
use gestalt\utils\ContentReader;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-25 / FORMAT-02: the content-file write grammar has ONE writer.
 *
 * QUALITY-25 (merged, PR #103) ended the era of two writers that disagreed
 * about arrays — `renderBlockFields()` in core/helpers.php is the seam, called
 * by `Entry::renderFields()` and `Content::renderFields()`, and neither class
 * may keep an inline rule. FORMAT-02 (Decision 0050) changed what the seam
 * emits: classic YAML frontmatter — the fields into the `---` fence, the
 * `content` field out into the body — and deleted the `===` writer here, not
 * kept it in parallel (Zero-Debt; the frozen old reader for the migration
 * lives in FORMAT-03's converter).
 *
 * The claims this file pins, across the whole tree and at byte level:
 * - one writer: the fence grammar is built in exactly one file, and both
 *   classes' render methods go through the shared seam;
 * - nested data is stored as JSON — the rule that round-trips a structure
 *   field (E32) — with no array-to-string conversion warning on the way;
 * - what the writer emits, the unified reader reads back (the round trip is
 *   pinned value-shape by value-shape in FrontmatterWriterTest; here it is
 *   pinned on the field set the two old writers disagreed about).
 */
final class BlockFieldWriterTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-block-writer-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->testDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->testDir);
    }

    /** The field set the two old writers disagreed about. */
    private function fields(): array
    {
        return [
            'title' => 'Proof',
            'tags' => ['a', 'b'],
            'blocks' => [['id' => 'hero'], ['id' => 'cta']],
        ];
    }

    public function testTheSharedWriterRoundTripsEveryValueShape(): void
    {
        $rendered = renderBlockFields($this->fields());

        $this->assertStringStartsWith("---\ntitle: Proof\ntags: a, b\n", $rendered);
        $this->assertStringContainsString(
            '[{"id":"hero"},{"id":"cta"}]',
            $rendered,
            'nested data is stored as JSON — as a literal block scalar, raw and unescaped'
        );
        $this->assertStringNotContainsString('=== ', $rendered, 'the === writer is deleted, not kept in parallel');

        $readBack = ContentReader::read($rendered);
        $this->assertSame('Proof', $readBack['title']);
        $this->assertSame('a, b', $readBack['tags']);
        $this->assertSame('[{"id":"hero"},{"id":"cta"}]', $readBack['blocks']);
        $this->assertStringNotContainsString('Array', $readBack['blocks']);
    }

    public function testWritingNestedDataRaisesNoConversionWarning(): void
    {
        $warnings = [];
        set_error_handler(static function (int $number, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            renderBlockFields(['blocks' => [['id' => 'hero']]]);
        } finally {
            restore_error_handler();
        }

        $this->assertSame(
            [],
            $warnings,
            'the old Content writer emitted "Array to string conversion" for exactly this input'
        );
    }

    public function testEntryAndContentProduceIdenticalBytes(): void
    {
        // Reflection because the point is the two classes' OUTPUT, not their
        // constructors: neither may keep its own encoding rule.
        file_put_contents($this->testDir . '/index.md', "---\ntitle: Proof\n---\n");

        $content = new Content($this->testDir);
        $property = new \ReflectionProperty(Content::class, 'fields');
        $property->setValue($content, $this->fields());
        $fromContent = (new \ReflectionMethod(Content::class, 'renderFields'))->invoke($content);

        $entry = (new \ReflectionClass(Entry::class))->newInstanceWithoutConstructor();
        $fromEntry = (new \ReflectionMethod(Entry::class, 'renderFields'))->invoke($entry, $this->fields());

        $this->assertSame($fromContent, $fromEntry, 'one grammar, one set of bytes');
        $this->assertStringContainsString('[{"id":"hero"},{"id":"cta"}]', $fromContent);
    }

    public function testAPageSaveStoresNestedFieldDataAsJson(): void
    {
        // The end-to-end half: this is the path a real page save takes, so the
        // claim is about bytes on disk, not about a helper in isolation.
        file_put_contents($this->testDir . '/index.md', "---\ntitle: Proof\n---\n");

        $content = new Content($this->testDir);
        $content->set('blocks', [['id' => 'hero'], ['id' => 'cta']]);
        $this->assertTrue($content->save());

        $bytes = (string) file_get_contents($this->testDir . '/index.md');
        $this->assertStringStartsWith("---\n", $bytes, 'the save writes the fence shape from FORMAT-02 on');
        $this->assertStringContainsString('[{"id":"hero"},{"id":"cta"}]', $bytes);
        $this->assertStringNotContainsString('Array, Array', $bytes);
    }

    public function testTheFrontmatterGrammarIsWrittenInOnePlace(): void
    {
        // The anti-dodge companion: a class that calls the seam AND keeps its
        // own inline rule would pass every test above. The claim is measured
        // across the whole tree: the fence builder exists in exactly one file
        // (core/utils/frontmatter-writer.php), the === builder in none, and
        // both classes' render methods go through the shared seam.
        $fenceBuilders = [];
        $blockBuilders = [];
        foreach (['core', 'modules', 'api', 'site'] as $root) {
            $rii = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(BASE_PATH . '/' . $root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($rii as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace(BASE_PATH . '/', '', $file->getPathname());
                $source = (string) file_get_contents($file->getPathname());
                if (str_contains($source, "'---\\n'") || str_contains($source, "\"---\\n\"")) {
                    $fenceBuilders[] = $path;
                }
                if (str_contains($source, "'=== ' .")) {
                    $blockBuilders[] = $path;
                }
            }
        }

        $this->assertSame(
            ['core/utils/frontmatter-writer.php'],
            $fenceBuilders,
            "the fence grammar is built in more than one file — it belongs in\n"
                . "FrontmatterWriter (Decision 0050, FORMAT-02). Add the field to\n"
                . "renderBlockFields(), do not build fences at the call site."
        );
        $this->assertSame(
            [],
            $blockBuilders,
            "the === writer is deleted (FORMAT-02) — an inline block builder is a\n"
                . "regression to the two-writers era (QUALITY-25)."
        );

        foreach ([[Entry::class, true], [Content::class, false]] as [$class, $takesFields]) {
            $method = new \ReflectionMethod($class, 'renderFields');
            $body = implode("\n", array_slice(
                file($method->getFileName(), FILE_IGNORE_NEW_LINES),
                $method->getStartLine() - 1,
                $method->getEndLine() - $method->getStartLine() + 1
            ));

            $this->assertStringContainsString(
                'renderBlockFields(',
                $body,
                "{$class}::renderFields() must write through the shared grammar"
            );
            $this->assertStringNotContainsString('implode(', $body);
        }

        $this->assertFalse(
            method_exists(Entry::class, 'encodeFieldValue'),
            'Entry kept its own encoder next to the shared one'
        );
    }

    public function testTheArrayTakingSetterThatWasOneCallFromDataLossIsGone(): void
    {
        // `Content::setI18nHashes(array)` took an array and handed it to a writer
        // that could not render one. Measured uncalled, so it is deleted rather
        // than papered over (AGENTS.md: Zero-Debt). The live path stays: callers
        // pass `json_encode(generateI18nHashes())`.
        $this->assertFalse(
            method_exists(Content::class, 'setI18nHashes'),
            'the uncalled array setter is back; if it is wanted, it must encode like every other writer'
        );

        $content = new Content($this->writeFile());
        $this->assertIsArray($content->generateI18nHashes());
    }

    private function writeFile(): string
    {
        file_put_contents($this->testDir . '/index.md', "---\ntitle: Proof\n---\n");

        return $this->testDir;
    }
}
