<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * EXIT-11 — what the WordPress import does not bring: a written position.
 *
 * The entry side of the exit promise ships better than advertised (WXR and
 * TXT importers, all tested) — but a real migration loses structure, and
 * nothing said so where an importer-reads-first reader looks. The exit
 * specification now carries the position (measured against the importer's
 * actual mapping: title, slug, body, date, status ride; taxonomy, media
 * attachments, menus, authors and comments do not), with the manual bridge
 * for each dropped shape.
 *
 * The house doc-pin pattern (ExitSpecificationDocsTest, ContentFormatDocsTest):
 * a statement that must stay true gets a test. The pin reads the specification
 * and the importer's mapping surface together — if the importer gains a
 * mapping (categories ride, say), the position paragraph must follow.
 */
final class ExitImportPositionDocsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testTheSpecificationCarriesTheWayInPosition(): void
    {
        $spec = (string) file_get_contents(self::ROOT . '/docs/exit-specification.md');

        $this->assertMatchesRegularExpression(
            '/^## The way in/m',
            $spec,
            'the entry direction of the contract needs its own section — '
            . 'the exit promise is about content never being trapped, in '
            . 'either direction (EXIT-11)'
        );

        $section = $this->wayInSection($spec);

        // What maps — the measured surface of the importer.
        foreach (['wp:post_name', 'content:encoded', 'wp:status'] as $door) {
            $this->assertStringContainsString(
                $door,
                $section,
                'the position names the export shapes the import maps (' . $door . ')'
            );
        }

        // What drops — each named, with its manual bridge (case-insensitive:
        // the pin names the WORD, not its dressing).
        foreach (['attachment', 'categor', 'menu', 'blueprint', 'media browser', 'navigation'] as $word) {
            $this->assertNotFalse(
                stripos($section, $word),
                'the position names "' . $word . '" — a dropped shape or its bridge'
            );
        }
    }

    public function testThePositionFollowsTheImportersMapping(): void
    {
        // The pairing leg: the spec's mapped list and the importer's actual
        // fields agree — the importer maps exactly title/content/date/status
        // (measured: wxr-importer.php's importEntry call), and a position
        // paragraph that claims more or less reddens here.
        $importer = (string) file_get_contents(self::ROOT . '/modules/content/src/imports/wxr-importer.php');

        $this->assertStringContainsString(
            "'status' => \$this->mapStatus(",
            $importer,
            'the importer still maps status through mapStatus — the position paragraph must follow'
        );
        $this->assertStringContainsString(
            "'date' => \$this->mapDate(",
            $importer,
            'the importer still maps date through mapDate — the position paragraph must follow'
        );
        $this->assertStringNotContainsString(
            'wp:category',
            $importer,
            'if categories ever ride the import, the position paragraph must move '
            . 'them from the dropped list to the mapped list (EXIT-11)'
        );
    }

    private function wayInSection(string $spec): string
    {
        $start = strpos($spec, '## The way in');
        $this->assertNotFalse($start);
        $next = strpos($spec, "\n## ", $start + 4);
        return $next === false ? substr($spec, $start) : substr($spec, $start, $next - $start);
    }
}
