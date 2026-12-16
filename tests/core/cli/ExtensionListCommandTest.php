<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\ExtensionListCommand;

require_once __DIR__ . '/ExtensionCommandTestBase.php';

/**
 * ext:list — the read door (EXTUX-02/03, Decision 0059).
 *
 * The JSON shape is the agent interface: stable keys, booleans as booleans,
 * the compatibility reason present whenever compatible=false. The human
 * table answers the same questions in columns.
 */
final class ExtensionListCommandTest extends ExtensionCommandTestBase
{
    public function testTheEmptyTreeListsNothing(): void
    {
        [$exit, $out] = $this->runCli(new ExtensionListCommand($this->manager()), 'ext:list');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('No extensions installed', $out);
    }

    public function testTheHumanTableShowsStateAndCompatibility(): void
    {
        $this->writeExtension('alpha');
        $this->writeExtension('beta', ['gestalt_min_version' => '99.0.0']);

        [$exit, $out] = $this->runCli(new ExtensionListCommand($this->manager()), 'ext:list');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('alpha', $out);
        $this->assertStringContainsString('inactive', $out);
        // The incompatible package names its reason, from the manager's gate.
        $this->assertStringContainsString('99.0.0', $out);
        $this->assertMatchesRegularExpression('/no — /', $out);
    }

    public function testAnActivatedExtensionReadsActive(): void
    {
        $this->writeExtension('alpha');
        file_put_contents(
            $this->extensionsDir . '/.settings.json',
            (string) json_encode(['alpha' => ['activated' => true]])
        );

        [, $out] = $this->runCli(new ExtensionListCommand($this->manager()), 'ext:list');

        $this->assertStringContainsString('active', $out);
    }

    public function testTheJsonShapeIsStable(): void
    {
        $this->writeExtension('alpha');
        $this->writeExtension('beta', [
            'gestalt_min_version' => '99.0.0',
            'dependencies' => ['ghost-extension' => '>=1.0.0'],
        ]);

        [$exit, $out] = $this->runCli(new ExtensionListCommand($this->manager()), 'ext:list', '--json');

        $this->assertSame(0, $exit);
        $rows = json_decode($out, true);
        $this->assertIsArray($rows);
        $this->assertCount(2, $rows);

        $bySlug = array_column($rows, null, 'slug');
        $this->assertSame(
            ['slug', 'name', 'version', 'kind', 'active', 'compatible', 'reason', 'dependencies', 'conflicts'],
            array_keys($bySlug['alpha'])
        );
        $this->assertTrue($bySlug['alpha']['compatible']);
        $this->assertNull($bySlug['alpha']['reason']);
        $this->assertFalse($bySlug['alpha']['active']);
        $this->assertFalse($bySlug['beta']['compatible']);
        $this->assertIsString($bySlug['beta']['reason']);
        $this->assertSame(['ghost-extension'], $bySlug['beta']['dependencies']);
    }

    public function testDesignExtensionsAreNamedByTheirKind(): void
    {
        // The design-extension definition: a design extension declares a
        // `templates` directory (or listens on template.file). ext:list
        // names the category (DES-06 acceptance — the pilot package must
        // read as a design, not as an anonymous extension).
        $dir = $this->writeExtension('designdemo', ['templates' => 'templates']);
        mkdir($dir . '/templates', 0777, true);
        $this->writeExtension('plain');

        [$exit, $out] = $this->runCli(new ExtensionListCommand($this->manager()), 'ext:list', '--json');
        $this->assertSame(0, $exit);
        $bySlug = array_column(json_decode($out, true) ?: [], null, 'slug');

        $this->assertSame('design', $bySlug['designdemo']['kind']);
        $this->assertSame('extension', $bySlug['plain']['kind']);

        [$exit, $text] = $this->runCli(new ExtensionListCommand($this->manager()), 'ext:list');
        $this->assertSame(0, $exit);
        $this->assertMatchesRegularExpression('/designdemo\s+\S+\s+design/', $text, 'the human table carries the category too');
    }
}
