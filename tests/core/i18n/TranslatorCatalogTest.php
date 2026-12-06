<?php

declare(strict_types=1);

namespace gestalt\tests\core\i18n;

use gestalt\Translator;
use PHPUnit\Framework\TestCase;

/**
 * Translator catalog reads (PILLAR-07 wave 2).
 *
 * readCatalogsIn() generalises the both-catalogs reader the diff endpoint used
 * (the hardcoded SITE_DIR/PANEL_DIR became parameters so fixtures can point at
 * them), and catalogWithFallback() is the panel-catalog fallback chain that
 * api/locales/ui.php carried itself — the classification note put the chain in
 * the Translator. Fixtures live under tests/tmp (decisions 0014/0016).
 */
final class TranslatorCatalogTest extends TestCase
{
    /** @var list<string> */
    private array $tmpDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->tmpDirs = [];
        parent::tearDown();
    }

    public function testReadCatalogsInMergesDirectoriesInOrder(): void
    {
        $first = $this->fixtureDir(['en' => ['a' => 'first', 'only-first' => 'x']]);
        $second = $this->fixtureDir(['en' => ['a' => 'second', 'only-second' => 'y']]);

        $merged = Translator::readCatalogsIn([$first . '/translations/', $second . '/translations/'], 'en');

        $this->assertSame('second', $merged['a'], 'the later directory wins a collision');
        $this->assertSame('x', $merged['only-first']);
        $this->assertSame('y', $merged['only-second']);
    }

    public function testReadCatalogsInIgnoresAMissingDirectoryOrFile(): void
    {
        $dir = $this->fixtureDir(['en' => ['k' => 'v']]);

        $merged = Translator::readCatalogsIn([
            $dir . '/translations/',
            '/nonexistent-' . uniqid() . '/translations/',
        ], 'en');

        $this->assertSame(['k' => 'v'], $merged);
    }

    public function testCatalogWithFallbackFillsMissingKeysAndReportsThem(): void
    {
        $dir = $this->fixtureDir([
            'de' => ['a' => 'A_de'],
            'en' => ['a' => 'A_en', 'b' => 'B_en'],
        ]);

        $result = Translator::catalogWithFallback($dir . '/translations/', 'de', 'en');

        $this->assertSame(['a' => 'A_de', 'b' => 'B_en'], $result['catalog']);
        $this->assertSame(['a' => 'A_en', 'b' => 'B_en'], $result['fallback']);
        $this->assertSame(['b'], $result['from_fallback']);
    }

    public function testCatalogWithFallbackKeepsRequestedValuesOnACollision(): void
    {
        $dir = $this->fixtureDir([
            'de' => ['a' => 'A_de'],
            'en' => ['a' => 'A_en'],
        ]);

        $result = Translator::catalogWithFallback($dir . '/translations/', 'de', 'en');

        $this->assertSame('A_de', $result['catalog']['a'], 'the requested locale wins its own key');
        $this->assertSame([], $result['from_fallback']);
    }

    public function testCatalogWithFallbackForTheSameLocaleIsANoOp(): void
    {
        $dir = $this->fixtureDir(['de' => ['a' => 'A_de']]);

        $result = Translator::catalogWithFallback($dir . '/translations/', 'de', 'de');

        $this->assertSame(['a' => 'A_de'], $result['catalog']);
        $this->assertSame([], $result['fallback']);
        $this->assertSame([], $result['from_fallback']);
    }

    public function testCatalogWithFallbackToleratesAMissingCatalogFile(): void
    {
        $dir = $this->fixtureDir(['en' => ['a' => 'A_en']]);

        $result = Translator::catalogWithFallback($dir . '/translations/', 'de', 'en');

        $this->assertSame(['a' => 'A_en'], $result['catalog'], 'every key of the fallback fills the empty catalog');
        $this->assertSame(['a'], $result['from_fallback']);
    }

    // ── helpers ─────────────────────────────────────────────

    /**
     * Write {locale}.json fixtures under tests/tmp and answer the root directory.
     *
     * @param array<string, array<string, string>> $catalogs
     */
    private function fixtureDir(array $catalogs): string
    {
        $root = TESTS_DIR . '/tmp/i18n-catalog-' . uniqid('', true);
        $this->tmpDirs[] = $root;

        $dir = $root . '/translations';
        mkdir($dir, 0755, true);
        foreach ($catalogs as $locale => $strings) {
            file_put_contents($dir . '/' . $locale . '.json', json_encode($strings));
        }

        return $root;
    }

    private function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
