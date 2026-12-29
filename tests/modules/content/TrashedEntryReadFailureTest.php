<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\TrashedEntry;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-124 — a trash read must not turn broken metadata into an empty or
 * missing result. The orphan arm is deliberately different: valid metadata
 * whose content file is gone remains an intentional skip.
 */
final class TrashedEntryReadFailureTest extends TestCase
{
    private string $collection;

    private string $trashDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->collection = 'q124-' . bin2hex(random_bytes(6));
        $this->trashDir = CONTENT_TRASH_DIR . '/' . $this->collection;
        mkdir($this->trashDir, 0755, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->trashDir)) {
            foreach (scandir($this->trashDir) ?: [] as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                $path = $this->trashDir . '/' . $file;
                is_link($path) || is_file($path) ? @unlink($path) : @rmdir($path);
            }
            @rmdir($this->trashDir);
        }
        @rmdir(CONTENT_TRASH_DIR);
        parent::tearDown();
    }

    public function testUnreadableMetadataFailsTheListingAndLookup(): void
    {
        $metadata = $this->trashDir . '/unreadable.md.trash.json';
        $this->assertTrue(symlink('missing-target', $metadata));

        $this->assertMetadataFailure(
            fn (): array => TrashedEntry::getAllTrashed($this->collection),
            'unreadable.md.trash.json'
        );
        $this->assertMetadataFailure(
            fn (): ?TrashedEntry => TrashedEntry::find($this->collection, 'unreadable.md'),
            'unreadable.md.trash.json'
        );
    }

    public function testInvalidJsonFailsTheListingAndLookup(): void
    {
        $this->writeMetadata('broken.md', '{not valid json');
        $this->writeContent('broken.md');

        $this->assertMetadataFailure(
            fn (): array => TrashedEntry::getAllTrashed($this->collection),
            'broken.md.trash.json'
        );
        $this->assertMetadataFailure(
            fn (): ?TrashedEntry => TrashedEntry::find($this->collection, 'broken.md'),
            'broken.md.trash.json'
        );
    }

    public function testMissingFilenameFailsTheListingAndLookup(): void
    {
        $this->writeMetadata('missing-filename.md', json_encode([
            'collectionName' => $this->collection,
            'deletedBy' => 'tester',
            'deletedAt' => time(),
        ], JSON_THROW_ON_ERROR));
        $this->writeContent('missing-filename.md');

        $this->assertMetadataFailure(
            fn (): array => TrashedEntry::getAllTrashed($this->collection),
            'missing-filename.md.trash.json'
        );
        $this->assertMetadataFailure(
            fn (): ?TrashedEntry => TrashedEntry::find($this->collection, 'missing-filename.md'),
            'missing-filename.md.trash.json'
        );
    }

    public function testValidMetadataWithoutContentRemainsAnIntentionalOrphanSkip(): void
    {
        $this->writeMetadata('orphan.md', json_encode([
            'collectionName' => $this->collection,
            'filename' => 'orphan.md',
            'deletedBy' => 'tester',
            'deletedAt' => time(),
        ], JSON_THROW_ON_ERROR));

        $this->assertSame([], TrashedEntry::getAllTrashed($this->collection));
        $this->assertNull((new Collection($this->collection))->findTrashed('orphan'));
        $this->assertFileExists($this->trashDir . '/orphan.md.trash.json');
    }

    private function writeMetadata(string $filename, string $contents): void
    {
        file_put_contents($this->trashDir . '/' . $filename . '.trash.json', $contents);
    }

    private function writeContent(string $filename): void
    {
        file_put_contents($this->trashDir . '/' . $filename, "---\ntitle: Trashed\n---\n");
    }

    private function assertMetadataFailure(callable $read, string $metadataName): void
    {
        $error = null;
        try {
            $read();
        } catch (\RuntimeException $caught) {
            $error = $caught;
        }

        $this->assertInstanceOf(
            \RuntimeException::class,
            $error,
            'broken trash metadata must fail the read instead of returning an empty/missing result'
        );
        $this->assertStringContainsString($metadataName, $error->getMessage());
    }
}
