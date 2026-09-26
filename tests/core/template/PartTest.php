<?php

declare(strict_types=1);

namespace gestalt\tests\core\template;

use gestalt\Field;
use gestalt\Renderer;
use PHPUnit\Framework\TestCase;

/**
 * E19 — "parts" vocabulary (Decision 0003): Renderer::part(), the global
 * part() helper and Field::part() resolve parts from site/parts/.
 * The former snippet helper is gone for good — hard rename, no alias.
 */
final class PartTest extends TestCase
{
    public function testGlobalSnippetFunctionIsGone(): void
    {
        $this->assertFalse(function_exists('snippet'), 'the old snippet helper must be gone (hard rename, no alias)');
        $this->assertTrue(function_exists('part'), 'part() helper must exist');
    }

    public function testPartRendersExistingPart(): void
    {
        $json = json_encode([
            ['type' => 'heading', 'level' => 2, 'text' => 'Part-Test'],
        ]);
        $html = part('blocks', ['blocks' => $json]);

        $this->assertIsString($html);
        $this->assertStringContainsString('<h2>Part-Test</h2>', $html);
    }

    public function testPartWithEmptyBlocksRendersNothing(): void
    {
        $this->assertSame('', part('blocks', ['blocks' => '[]']));
    }

    public function testMissingPartReturnsFalse(): void
    {
        $this->assertFalse(part('no-such-part'));
    }

    public function testPathTraversalIsNeutralized(): void
    {
        // basename() must keep traversal sequences out of the parts dir
        $this->assertFalse(part('../config'));
        $this->assertFalse(part('../../etc/passwd'));
    }

    public function testEchoModeEmitsOutputAndReturnsEmptyString(): void
    {
        $json = json_encode([
            ['type' => 'heading', 'level' => 3, 'text' => 'Echo'],
        ]);

        ob_start();
        $result = part('blocks', ['blocks' => $json], false);
        $output = (string) ob_get_clean();

        $this->assertSame('', $result, 'echo mode must return "" (string|false contract)');
        $this->assertStringContainsString('<h3>Echo</h3>', $output);
    }

    public function testRendererPartMethodWorks(): void
    {
        $renderer = new Renderer();

        $this->assertIsString($renderer->part('blocks', ['blocks' => '[]']));
        $this->assertFalse($renderer->part('no-such-part'));
    }

    public function testFieldPartMethodWorks(): void
    {
        $field = new Field('blocks', '[]', 'text');

        $this->assertSame('', $field->part('blocks'));
        $this->assertFalse($field->part('no-such-part'));
    }

    public function testDemoPartsExistForTemplates(): void
    {
        // The demo templates call part('head') & co — the files must exist
        $dir = defined('SITE_PARTS_DIR') ? SITE_PARTS_DIR : dirname(__DIR__, 3) . '/site/parts';

        foreach (['head', 'header', 'footer', 'blocks', 'essay-section-head', 'entry-pagination'] as $name) {
            $this->assertFileExists($dir . '/' . $name . '.php', "missing part: {$name}");
        }
    }
}
