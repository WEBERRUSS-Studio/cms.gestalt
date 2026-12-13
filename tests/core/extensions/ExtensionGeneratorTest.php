<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use PHPUnit\Framework\TestCase;

/**
 * v1.3 TASK-11 — one scaffold generator behind both doors.
 *
 * The row asks for a panel "Plugin Generator". The shipped package layer is
 * extensions (decision 0031), and TASK-03 already shipped a working
 * generator behind `cli/gestalt make:extension` — its scaffold passes the
 * same ManifestValidator a ZIP upload runs. A second generator in the panel
 * would be two scaffolders drifting apart, so the generator class is the
 * single source; the panel endpoint was one door onto it and is retired
 * (EXTUX-04, Decision 0059), the CLI is the door that remains. The pins
 * below hold the class's shape and the CLI door's equality with it.
 *
 * The sketch's shape was corrected before implementing: `gestalt\Plugin`,
 * `HookManager::listen`, `PLUGINS_DIR`, `plugin.json` and a version `1.0.0`
 * are not the shipped product — the manifest gate, the kebab slug rule and
 * the publishable section set are. That is what these pins hold.
 */
final class ExtensionGeneratorTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-gentest-' . uniqid('', true);
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testTheScaffoldPassesTheGateTheUploadRuns(): void
    {
        $generated = \gestalt\extensions\ExtensionGenerator::generate('acme-gen', '', '', $this->dir);

        $this->assertFileExists($generated . '/extension.json');
        $manifest = json_decode((string) file_get_contents($generated . '/extension.json'), true);
        $this->assertIsArray($manifest);

        $verdict = \gestalt\ManifestValidator::validateExtensionManifest($manifest);
        $this->assertTrue(
            $verdict['valid'],
            'the generated manifest must pass the same validator the ZIP upload runs: '
            . implode('; ', $verdict['errors'] ?? [])
        );
        $this->assertSame('acme-gen', $manifest['slug']);
        // 0.1.0, not the sketch's 1.0.0: the scaffold is a start, not a
        // shipped claim — and the CLI door already produces 0.1.0.
        $this->assertSame('0.1.0', $manifest['version']);
    }

    public function testThePublishableSectionSetIsGenerated(): void
    {
        // The extension rules ask every published package for Install,
        // Configuration and Known limits; the CLI door generates them, so
        // the panel door must not ship a bare README.
        $generated = \gestalt\extensions\ExtensionGenerator::generate(
            'acme-sections',
            'Acme Sections',
            'A scaffold probe.',
            $this->dir
        );

        $readme = (string) file_get_contents($generated . '/README.md');
        foreach (['## Install', '## Configuration', '## Hooks used', '## Known limits'] as $section) {
            $this->assertStringContainsString($section, $readme);
        }
        $changelog = (string) file_get_contents($generated . '/changelog.md');
        $this->assertStringContainsString('## [0.1.0]', $changelog);
        $this->assertFileExists($generated . '/config.json');
    }

    public function testTitleAndDescriptionGetPortableDefaults(): void
    {
        $generated = \gestalt\extensions\ExtensionGenerator::generate('acme-defaults', '', '', $this->dir);
        $manifest = json_decode((string) file_get_contents($generated . '/extension.json'), true);

        $this->assertSame('Acme Defaults', $manifest['name']);
        $this->assertNotSame('', $manifest['description']);
    }

    public function testAnInvalidSlugIsRefusedBeforeAnythingIsWritten(): void
    {
        foreach (['Bad_Slug', 'UpperCase', 'a--b', '', 'trailing-'] as $slug) {
            $this->expectException(\InvalidArgumentException::class);
            \gestalt\extensions\ExtensionGenerator::generate($slug, '', '', $this->dir);
        }
    }

    public function testAnExistingPackageIsNeverOverwritten(): void
    {
        \gestalt\extensions\ExtensionGenerator::generate('acme-twice', '', '', $this->dir);

        $this->expectException(\RuntimeException::class);
        \gestalt\extensions\ExtensionGenerator::generate('acme-twice', '', '', $this->dir);
    }

    public function testTheGeneratorIsNotVulnerableToSlugPathEscape(): void
    {
        // The slug gate is also the path gate: "../evil" must never become a
        // directory argument, even though the regex already refuses it.
        $this->expectException(\InvalidArgumentException::class);
        \gestalt\extensions\ExtensionGenerator::generate('../../evil', '', '', $this->dir);
    }

    public function testTheCliDoorProducesTheSameBytesAsTheClass(): void
    {
        // "One generator, no second template" is the promise — pin it
        // byte-wise. The CLI door (TASK-03) and a direct class call (the shape
        // any future door would ride) must not grow their own templates; the
        // panel endpoint door is retired (EXTUX-04, Decision 0059).
        $dirCli = $this->dir . '/cli-side';
        $dirClass = $this->dir . '/class-side';
        mkdir($dirCli, 0777, true);
        mkdir($dirClass, 0777, true);

        $commands = require BASE_PATH . '/cli/bootstrap.php';
        $command = $commands->get('make:extension');
        $this->assertNotNull($command, 'the CLI door must still offer make:extension');

        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');
        $console = new \gestalt\CLI\Console($commands, $out, $err);
        $exit = $console->run(['gestalt', 'make:extension', '--name=same-pkg', '--title=Same Pkg', '--description=One text.', "--target=$dirCli"]);
        $this->assertSame(0, $exit);

        \gestalt\extensions\ExtensionGenerator::generate('same-pkg', 'Same Pkg', 'One text.', $dirClass);

        $this->assertFileExists($dirCli . '/same-pkg/extension.json');
        $this->assertSame(
            file_get_contents($dirCli . '/same-pkg/extension.json'),
            file_get_contents($dirClass . '/same-pkg/extension.json')
        );
        $this->assertSame(
            file_get_contents($dirCli . '/same-pkg/README.md'),
            file_get_contents($dirClass . '/same-pkg/README.md')
        );
    }
}
