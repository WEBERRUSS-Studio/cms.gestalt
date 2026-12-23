<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Content;
use gestalt\utils\ContentReader;
use gestalt\utils\FieldVersion;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-118: a legacy page without ___id gets its identity only inside the
 * existing write lock, after the loaded claim has been resolved. Read-time
 * normalization and general identity migration are deliberately not part of
 * this contract.
 */
final class LegacyPageIdentityTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = TESTS_DIR . '/tmp/legacy-page-identity-' . uniqid('', true);
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($this->dir);
        }
        parent::tearDown();
    }

    public function testLegacyContentSaveInitializesIdentityWithoutFalseConflict(): void
    {
        $this->write("---\ntitle: Legacy title\nsubtitle: Original subtitle\n---\n");
        $content = new Content($this->dir);
        $declared = FieldVersion::declaredForPage(['subtitle']);
        $claim = FieldVersion::compute($content->storedFields(), $declared);

        $content->set('title', 'Updated legacy title');
        $result = $content->save(
            ['token' => $claim['token'], 'fields' => $claim['fields']],
            $declared
        );

        $this->assertSame(true, $result, 'the missing legacy identity must not become a conflict: ' . json_encode($result));
        $stored = ContentReader::read((string) file_get_contents($this->dir . '/index.md'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $stored['___id'] ?? '');
        $this->assertSame($stored['___id'], $content->get('___id'));

        $fresh = FieldVersion::compute($content->toArray(), $declared);
        $diskClaim = FieldVersion::compute($content->storedFields(), $declared);
        $this->assertSame($fresh['token'], $diskClaim['token'], 'the loaded claim and disk state agree after initialization');
        $this->assertSame($fresh['fields'], $diskClaim['fields']);
    }

    public function testConcurrentTitleEditConflictDoesNotMintIdentity(): void
    {
        $this->write("---\ntitle: Original title\nsubtitle: Original subtitle\n---\n");
        $content = new Content($this->dir);
        $declared = FieldVersion::declaredForPage(['subtitle']);
        $claim = FieldVersion::compute($content->storedFields(), $declared);

        $writerB = "---\ntitle: Writer B\nsubtitle: Original subtitle\n---\n";
        file_put_contents($this->dir . '/index.md', $writerB);
        $content->set('title', 'Writer A');
        $result = $content->save(
            ['token' => $claim['token'], 'fields' => $claim['fields']],
            $declared
        );

        $this->assertIsArray($result);
        $this->assertSame(['title'], $result['conflict']['fields'] ?? null, 'only the real user-field conflict is reported');
        $this->assertSame($writerB, file_get_contents($this->dir . '/index.md'), 'a conflict writes neither the title nor an identity');
        $this->assertFalse($content->has('___id'), 'a refused write does not initialize state');
    }

    public function testFreshIdentityControlKeepsItsIdentity(): void
    {
        $this->write("---\ntitle: Fresh title\nsubtitle: Original subtitle\n___id: stable-page-id\n---\n");
        $content = new Content($this->dir);
        $declared = FieldVersion::declaredForPage(['subtitle']);
        $claim = FieldVersion::compute($content->storedFields(), $declared);

        $content->set('title', 'Fresh title updated');
        $result = $content->save(
            ['token' => $claim['token'], 'fields' => $claim['fields']],
            $declared
        );

        $this->assertSame(true, $result);
        $this->assertSame('stable-page-id', $content->get('___id'));
        $this->assertSame('stable-page-id', ContentReader::read((string) file_get_contents($this->dir . '/index.md'))['___id'] ?? null);
    }

    private function write(string $bytes): void
    {
        file_put_contents($this->dir . '/index.md', $bytes);
    }
}
