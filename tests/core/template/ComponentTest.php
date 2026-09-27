<?php

declare(strict_types=1);

namespace gestalt\tests\core\template;

use gestalt\Field;
use gestalt\Renderer;
use PHPUnit\Framework\TestCase;

/**
 * Decision 0003 (Fassung 3) — "components" vocabulary: Renderer::component(),
 * the global component() helper and Field::component() resolve components from
 * site/components/. The former snippet and part helpers are gone for good
 * — hard rename, no alias.
 */
final class ComponentTest extends TestCase
{
    public function testLegacyFunctionsAreGone(): void
    {
        $this->assertFalse(function_exists('snippet'), 'the old snippet helper must be gone (hard rename, no alias)');
        $this->assertFalse(function_exists('part'), 'the old part helper must be gone (hard rename, no alias)');
        $this->assertTrue(function_exists('component'), 'component() helper must exist');
    }

    public function testComponentRendersExistingComponent(): void
    {
        $json = json_encode([
            ['type' => 'heading', 'level' => 2, 'text' => 'Component-Test'],
        ]);
        $html = component('blocks', ['blocks' => $json]);

        $this->assertIsString($html);
        $this->assertStringContainsString('<h2>Component-Test</h2>', $html);
    }

    public function testComponentWithEmptyBlocksRendersNothing(): void
    {
        $this->assertSame('', component('blocks', ['blocks' => '[]']));
    }

    public function testMissingComponentReturnsFalse(): void
    {
        $this->assertFalse(component('no-such-component'));
    }

    public function testPathTraversalIsNeutralized(): void
    {
        // basename() must keep traversal sequences out of the components dir
        $this->assertFalse(component('../config'));
        $this->assertFalse(component('../../etc/passwd'));
    }

    public function testEchoModeEmitsOutputAndReturnsEmptyString(): void
    {
        $json = json_encode([
            ['type' => 'heading', 'level' => 3, 'text' => 'Echo'],
        ]);

        ob_start();
        $result = component('blocks', ['blocks' => $json], false);
        $output = (string) ob_get_clean();

        $this->assertSame('', $result, 'echo mode must return "" (string|false contract)');
        $this->assertStringContainsString('<h3>Echo</h3>', $output);
    }

    public function testRendererComponentMethodWorks(): void
    {
        $renderer = new Renderer();

        $this->assertIsString($renderer->component('blocks', ['blocks' => '[]']));
        $this->assertFalse($renderer->component('no-such-component'));
    }

    public function testFieldComponentMethodWorks(): void
    {
        $field = new Field('blocks', '[]', 'text');

        $this->assertSame('', $field->component('blocks'));
        $this->assertFalse($field->component('no-such-component'));
    }

    public function testDemoComponentsExistForTemplates(): void
    {
        // The demo templates call component('head') & co — the files must exist
        $dir = defined('SITE_COMPONENTS_DIR') ? SITE_COMPONENTS_DIR : dirname(__DIR__, 3) . '/site/components';

        foreach (['head', 'header', 'footer', 'blocks', 'essay-section-head', 'entry-pagination'] as $name) {
            $this->assertFileExists($dir . '/' . $name . '.php', "demo component $name must exist");
        }
    }
}
