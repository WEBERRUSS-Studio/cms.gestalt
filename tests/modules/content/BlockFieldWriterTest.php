<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Content;
use gestalt\Entry;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-25: the `=== field` block format had TWO writers, and they disagreed.
 *
 * `Entry::renderFields()` encoded a nested array as JSON; `Content::renderFields()`
 * imploded every array. Measured before the fix, same field set, both classes:
 *
 *   ['blocks' => [['id' => 'hero'], ['id' => 'cta']]]
 *     Entry    === blocks\n[{"id":"hero"},{"id":"cta"}]\n\n
 *     Content  PHP Warning: Array to string conversion (twice), then
 *              === blocks\nArray, Array\n\n
 *
 * Reading `Array, Array` back gives that string — the structure is gone. Nothing in
 * the shipped tree hit it because every live caller pre-encodes (`json_encode` at
 * `content.php:247`/`:472`, the page endpoints keep `structure`/`blocks` as JSON
 * strings), which is exactly why no test could see it: the suites never put an array
 * into `Content`. So the grammar gets one home — `renderBlockFields()` next to the
 * `parseBlockFields()` that already unified the READ side — and this file refuses any
 * drift back, including the byte-level difference the two copies used to produce.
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

    /** The field set the two copies disagreed about. */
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

        $this->assertStringContainsString("=== title\nProof\n", $rendered);
        $this->assertStringContainsString("=== tags\na, b\n", $rendered);
        $this->assertStringContainsString(
            '=== blocks' . "\n" . '[{"id":"hero"},{"id":"cta"}]' . "\n",
            $rendered,
            'nested data is stored as JSON — the rule that round-trips'
        );

        $readBack = parseBlockFields($rendered);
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
        file_put_contents($this->testDir . '/index.md', "=== title\nProof\n\n");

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
        file_put_contents($this->testDir . '/index.md', "=== title\nProof\n\n");

        $content = new Content($this->testDir);
        $content->set('blocks', [['id' => 'hero'], ['id' => 'cta']]);
        $this->assertTrue($content->save());

        $bytes = (string) file_get_contents($this->testDir . '/index.md');
        $this->assertStringContainsString('[{"id":"hero"},{"id":"cta"}]', $bytes);
        $this->assertStringNotContainsString('Array, Array', $bytes);
    }

    public function testTheBlockGrammarIsWrittenInOnePlace(): void
    {
        // The anti-dodge companion: a class that calls the helper AND keeps its own
        // inline rule would pass every test above. The claim is measured across the
        // whole tree, not about the two classes: the `=== ` block builder exists in
        // exactly one file (core/helpers.php), and both classes' render methods go
        // through the shared writer.
        $builders = [];
        $rii = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(BASE_PATH . '/core', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($rii as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            if (str_contains((string) file_get_contents($path), "'=== ' .")) {
                $builders[] = str_replace(BASE_PATH . '/', '', $path);
            }
        }
        foreach (['modules', 'api', 'site'] as $root) {
            $rii = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(BASE_PATH . '/' . $root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($rii as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = $file->getPathname();
                if (str_contains((string) file_get_contents($path), "'=== ' .")) {
                    $builders[] = str_replace(BASE_PATH . '/', '', $path);
                }
            }
        }

        $this->assertSame(
            ['core/helpers.php'],
            $builders,
            "the block grammar is written in more than one file — that is how two\n"
                . "writers came to disagree about arrays (QUALITY-25). Add the field to\n"
                . "renderBlockFields(), do not build '=== ' blocks at the call site."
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
        file_put_contents($this->testDir . '/index.md', "=== title\nProof\n\n");

        return $this->testDir;
    }
}
