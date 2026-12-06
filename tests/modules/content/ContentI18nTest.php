<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use gestalt\Content;
use PHPUnit\Framework\TestCase;

/**
 * i18n Phase 3 — Tests für Field-Level Fallback, Hash-Tracking und Completion.
 *
 * Prüft:
 *   1. Content::get() fällt auf Default-Locale zurück
 *   2. Content::generateI18nHashes() erzeugt korrekte Hashes
 *   3. Blueprint::calculateCompletion() gewichtet required > optional
 */
class ContentI18nTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-i18n-test-' . uniqid();
        mkdir($this->testDir, 0777, true);

        // Default locale index.md mit allen Feldern
        file_put_contents($this->testDir . '/index.md',
            "=== ___id\nsrc-123\n=== title\nDefault Title\n=== content\nDefault body text\n=== status\npublished\n"
        );

        // Deutsche Übersetzung — nur title gesetzt, content fehlt
        file_put_contents($this->testDir . '/index.de.md',
            "=== ___id\nsrc-123\n=== source_id\nsrc-123\n=== title\nDeutscher Titel\n=== status\npublished\n"
        );
    }

    protected function tearDown(): void
    {
        $this->rmdir($this->testDir);
    }

    private function rmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->rmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    // ================================================================
    // 1. Fallback: Content::get() fällt auf Default-Locale zurück
    // ================================================================

    public function testFallbackReturnsDefaultLocaleFieldWhenMissing(): void
    {
        $content = new Content($this->testDir, 'de');

        // 'title' ist in de gesetzt → eigener Wert
        $this->assertSame('Deutscher Titel', $content->get('title'));

        // 'content' fehlt in de → Fallback auf default locale
        $this->assertSame('Default body text', $content->get('content'));
    }

    public function testFallbackReturnsDefaultWhenFieldIsEmpty(): void
    {
        // index.de.md hat content mit leerem Wert
        file_put_contents($this->testDir . '/index.de.md',
            "=== ___id\nsrc-123\n=== source_id\nsrc-123\n=== title\nDeutscher Titel\n=== content\n\n=== status\npublished\n"
        );

        $content = new Content($this->testDir, 'de');
        $this->assertSame('Default body text', $content->get('content'));
    }

    public function testNoFallbackWhenAlreadyInDefaultLocale(): void
    {
        $content = new Content($this->testDir, 'en');

        $this->assertSame('Default Title', $content->get('title'));
        $this->assertSame('Default body text', $content->get('content'));
    }

    public function testFallbackReturnsProvidedDefaultWhenNotFoundAnywhere(): void
    {
        $content = new Content($this->testDir, 'de');
        $this->assertSame('custom-fallback', $content->get('nonexistent', 'custom-fallback'));
    }

    // ================================================================
    // 2. Hash-Generierung: generateI18nHashes()
    // ================================================================

    public function testGenerateI18nHashesSkipsInternalFields(): void
    {
        $content = new Content($this->testDir, 'en');
        $hashes = $content->generateI18nHashes();

        // ___id und source_id sind interne Felder → sollten nicht in hashes sein
        $this->assertArrayNotHasKey('___id', $hashes);
        $this->assertArrayNotHasKey('source_id', $hashes);

        // title und content sollten vorhanden sein
        $this->assertArrayHasKey('title', $hashes);
        $this->assertArrayHasKey('content', $hashes);
    }

    public function testGenerateI18nHashesReturnsDeterministicValues(): void
    {
        $content = new Content($this->testDir, 'en');
        $hashes1 = $content->generateI18nHashes();
        $hashes2 = $content->generateI18nHashes();

        $this->assertSame($hashes1, $hashes2);
    }

    public function testHashChangesWhenFieldChanges(): void
    {
        $content = new Content($this->testDir, 'en');
        $before = $content->generateI18nHashes();

        $content->set('title', 'Modified Title');
        $after = $content->generateI18nHashes();

        $this->assertNotSame($before['title'], $after['title']);
        // content sollte unverändert sein
        $this->assertSame($before['content'], $after['content']);
    }

    // ================================================================
    // 3. Blueprint::calculateCompletion() — gewichtete Metrik
    // ================================================================

    public function testCompletionFullRequiredFields(): void
    {
        $bp = new Blueprint([
            'fields' => [
                'title'   => ['type' => 'text', 'required' => true],
                'content' => ['type' => 'markdown', 'required' => true],
            ],
        ]);

        $content = new Content($this->testDir, 'en');
        // Beide required-Felder sind gesetzt → 100%
        $this->assertSame(100, $bp->calculateCompletion($content));
    }

    public function testCompletionMissingRequiredField(): void
    {
        $bp = new Blueprint([
            'fields' => [
                'title'   => ['type' => 'text', 'required' => true],
                'content' => ['type' => 'markdown', 'required' => true],
            ],
        ]);

        // Nur title gesetzt, content fehlt → 50%
        $dir = sys_get_temp_dir() . '/gestalt-completion-test-' . uniqid();
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/index.md',
            "=== ___id\ncpl-001\n=== title\nOnly Title\n=== status\npublished\n"
        );

        $content = new Content($dir, 'en');
        $this->assertSame(50, $bp->calculateCompletion($content));
        $this->rmdir($dir);
    }

    public function testCompletionRequiredWeighsMoreThanOptional(): void
    {
        $bp = new Blueprint([
            'fields' => [
                'title'   => ['type' => 'text', 'required' => true],    // weight 1.0
                'excerpt' => ['type' => 'textarea'],                     // weight 0.5
                'content' => ['type' => 'markdown', 'required' => true], // weight 1.0
            ],
        ]);

        // title + content filled, excerpt empty
        // total weight: 1.0 + 0.5 + 1.0 = 2.5
        // filled: 1.0 + 0.0 + 1.0 = 2.0
        // percent: 2.0 / 2.5 * 100 = 80%
        $dir = sys_get_temp_dir() . '/gestalt-completion-weight-' . uniqid();
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/index.md',
            "=== ___id\ncpl-002\n=== title\nTitle\n=== content\nBody\n=== status\npublished\n"
        );

        $content = new Content($dir, 'en');
        $completion = $bp->calculateCompletion($content);
        $this->assertSame(80, $completion);

        // Optional-field (excerpt) füllen → sollte 100% werden
        $content->set('excerpt', 'Short excerpt');
        $this->assertSame(100, $bp->calculateCompletion($content));

        $this->rmdir($dir);
    }

    public function testCompletionWithNoBlueprintFields(): void
    {
        $bp = new Blueprint();
        $content = new Content($this->testDir, 'en');
        // Keine Blueprint-Felder → 100%
        $this->assertSame(100, $bp->calculateCompletion($content));
    }
}