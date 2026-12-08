<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use gestalt\Entry;
use gestalt\Field;
use gestalt\Str;
use PHPUnit\Framework\TestCase;

/**
 * Decision 0035 — a content field is Markdown; it is not an HTML field.
 *
 * The round trip in both directions (QUALITY-14, subtask 1):
 *
 * 1. Storage stores what the editor typed. No content-field path rewrites
 *    input: the `Sanitizer::html()` allowlist sat across the content paths
 *    (the blueprint type switch, the entry fallback, the entries and pages
 *    create/update endpoints — including a name-based heuristic), rewriting
 *    `<img src=x onerror=…>` to `<img src="x">` and deleting `<script>`
 *    outright — a lossy pass-through for markup the renderer escapes anyway.
 * 2. The renderer is the single place that decides what becomes markup, and
 *    it decides by escaping: `Str::markdown()` escapes raw HTML before any
 *    inline rule, so no probe payload reaches the output as live markup.
 *
 * The guard at the end pins the combination decision 0035 forbids:
 * `Field::html()` returns the stored string raw for any type that is not
 * markdown/content, so no type may be stored raw as well.
 */
final class ContentFieldIsMarkdownTest extends TestCase
{
    /** Probe payloads: markup-shaped text an editor might type or paste. */
    private const PROBES = [
        '<img src=x onerror=alert(1)>',
        '<script>alert(1)</script>',
        '[Link](javascript:alert(1))',
        'Absatz mit <strong>fett</strong>',
        '**fett** und _kursiv_',
    ];

    // ========================
    // Direction 1: stored as typed
    // ========================

    public function testMarkdownFieldsStoreWhatTheEditorTyped(): void
    {
        $bp = new Blueprint(['fields' => [
            'content' => ['type' => 'markdown', 'label' => 'Content'],
            'body' => ['type' => 'content', 'label' => 'Body'],
        ]]);

        foreach (self::PROBES as $probe) {
            $data = $bp->sanitizeEntryData(['content' => $probe, 'body' => $probe]);
            $this->assertSame($probe, $data['content'], "markdown field rewrote input: $probe");
            $this->assertSame($probe, $data['body'], "content field rewrote input: $probe");
        }
    }

    public function testFallbackWithoutBlueprintStoresContentAsTyped(): void
    {
        foreach (self::PROBES as $probe) {
            $data = Entry::sanitizeFields(['content' => $probe], null);
            $this->assertSame($probe, $data['content'], "fallback rewrote input: $probe");
        }
    }

    // ========================
    // Direction 2: the renderer decides, by escaping
    // ========================

    public function testNoProbeRendersAsLiveMarkup(): void
    {
        foreach (self::PROBES as $probe) {
            $html = Str::markdown($probe);
            $this->assertStringNotContainsString('<script', $html, "live script from: $probe");
            $this->assertStringNotContainsString('<img', $html, "live img from: $probe");
            $this->assertStringNotContainsString('javascript:', $html, "live scheme from: $probe");
        }
    }

    public function testRoundTripStoresAsTypedAndRendersEscaped(): void
    {
        $probe = '<img src=x onerror=alert(1)> und <strong>fett</strong>';

        $bp = new Blueprint(['fields' => ['content' => ['type' => 'markdown']]]);
        $stored = $bp->sanitizeEntryData(['content' => $probe])['content'];
        $this->assertSame($probe, $stored);

        $html = Str::markdown($stored);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function testFieldHtmlRoutesContentTypesThroughTheRenderer(): void
    {
        $probe = '<strong>fett</strong>';

        $this->assertSame(Str::markdown($probe), (new Field('content', $probe, 'markdown'))->html());
        $this->assertSame(Str::markdown($probe), (new Field('body', $probe, 'content'))->html());
    }

    // ========================
    // DoD guard: no raw-raw combination
    // ========================

    public function testTheHtmlTypeCannotBeDeclaredAndTurnedIntoARawField(): void
    {
        // Decision 0035's DoD guard. Field::html() returns the stored string
        // raw for any type that is not markdown/content (field.php:128), so
        // no type may be stored raw without a decided render path. 'html' is
        // not a registered type, and makeFieldDefinition normalises a
        // declaration of it to 'text' — the raw-HTML arm of the type switch
        // was unreachable dead code. These two pins are the tripwire: if
        // 'html' ever becomes declarable, this test fails, and the type needs
        // its own decision and render path before it stores anything raw.
        $this->assertFalse(Blueprint::registry()->has('html'), "'html' must not be a registered field type");

        $bp = new Blueprint(['fields' => ['x' => ['type' => 'html']]]);
        $this->assertSame(
            'text',
            $bp->fieldType('x'),
            'type: html became declarable — revisit decision 0035 before it stores raw'
        );
    }
}
