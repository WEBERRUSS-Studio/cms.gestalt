<?php

declare(strict_types=1);

namespace gestalt\tests\core\template;

use gestalt\Field;
use gestalt\Renderer;
use PHPUnit\Framework\TestCase;

/**
 * The components vocabulary, third revision — Renderer::component(),
 * the global component() helper and Field::component() resolve components
 * through the ONE chain (Decision 0067 R1: site/ override → active design
 * extensions — DES-06 moved the starter components into the default-design
 * package). The former snippet and part helpers are gone for good — hard
 * rename, no alias.
 *
 * The tests render the real starter components, so they pin the
 * fresh-install trust shape for this class: an earlier test's config write
 * can leave the process without the trust list, and an untrusted default
 * is inert — the same rule the package obeys.
 */
final class ComponentTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private ?array $savedConfig = null;

    protected function setUp(): void
    {
        $property = new \ReflectionProperty(\gestalt\Application::class, 'config');
        $this->savedConfig = (array) $property->getValue(app());
        $config = $this->savedConfig;
        $config['extensions']['verified'] = ['default-design'];
        $property->setValue(app(), $config);

        // Activation is resolved at discover() time — re-read the tree so
        // the package's state follows this class's config.
        \gestalt\ExtensionManager::instance()->discover();
    }

    protected function tearDown(): void
    {
        if ($this->savedConfig !== null) {
            (new \ReflectionProperty(\gestalt\Application::class, 'config'))->setValue(app(), $this->savedConfig);
            \gestalt\ExtensionManager::instance()->discover();
        }
    }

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

    public function testTheVideoBlockIframeCarriesTheCaptionAsItsName(): void
    {
        // DES-16 (issue #540): screen readers announce named frames. The
        // caption the block already carries names the embed — the shipped
        // iframe carries no title at all, so this reddens against it.
        $json = json_encode([
            ['type' => 'video', 'url' => 'https://www.youtube.com/watch?v=abc123DEF45', 'caption' => 'Quarterly review'],
        ]);
        $html = component('blocks', ['blocks' => $json]);

        $this->assertStringContainsString('<iframe', $html, 'the embed renders');
        $this->assertStringContainsString('title="Quarterly review"', $html, 'the caption names the frame');
    }

    public function testTheVideoBlockIframeFallsBackToTheTranslatedName(): void
    {
        // The acceptance's other arm: no caption, the translated default
        // names the frame (both catalogs carry the key — exact en value
        // pins the catalog, not just the fallback shape).
        $json = json_encode([
            ['type' => 'video', 'url' => 'https://vimeo.com/123456789'],
        ]);
        $html = component('blocks', ['blocks' => $json]);

        $this->assertStringContainsString('<iframe', $html, 'the embed renders');
        $this->assertStringContainsString('title="Video embed"', $html, 'the translated default names the frame');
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

    public function testDesignComponentsExistForTemplates(): void
    {
        // The starter templates call component('head') & co — since DES-06
        // these files live in the default-design package, resolved through
        // the R1 chain, not in site/components any more.
        $dir = dirname(__DIR__, 3) . '/extensions/default-design/components';

        foreach (['head', 'header', 'footer', 'blocks', 'essay-section-head', 'entry-pagination'] as $name) {
            $this->assertFileExists($dir . '/' . $name . '.php', "design component $name must exist");
        }
    }
}
