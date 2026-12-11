<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\ManifestValidator;
use PHPUnit\Framework\TestCase;

/**
 * make:extension — the package scaffold (vocabulary per Decision 0031; the
 * row says "make:plugin", the shipped layer is extensions).
 *
 * The scaffold must be installable as it stands: the manifest passes the
 * shipped ManifestValidator (the same gate the ZIP upload runs), and the
 * package carries the publishable section set the extension skill demands.
 * This scaffold is also the generator TASK-11 will expose in the panel —
 * one generator, two front doors.
 */
final class MakeExtensionCommandTest extends TestCase
{
    /** @var resource */
    private $out;
    /** @var resource */
    private $err;

    private string $target;

    protected function setUp(): void
    {
        // The command classes live next to the entry point (cli/commands/) and
        // load through the same bootstrap the binary uses.
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
        $this->target = sys_get_temp_dir() . '/gestalt-scaffold-' . uniqid('', true);
        mkdir($this->target, 0755, true);
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        exec('rm -rf ' . escapeshellarg($this->target));
    }

    private function runCli(string ...$argv): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\MakeExtensionCommand());
        $exit = (new Console($commands, $this->out, $this->err))->run(array_merge(['gestalt'], $argv));
        rewind($this->out);
        rewind($this->err);
        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    public function testTheScaffoldPassesTheShippedManifestGate(): void
    {
        [$exit, $out] = $this->runCli('make:extension', '--name=acme-demo', '--title=Acme Demo', '--target=' . $this->target);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('acme-demo', $out);

        $dir = $this->target . '/acme-demo';
        $manifest = json_decode((string) file_get_contents($dir . '/extension.json'), true);
        $this->assertIsArray($manifest);

        $verdict = ManifestValidator::validateExtensionManifest($manifest);
        $this->assertTrue($verdict['valid'], implode('; ', $verdict['errors'] ?? []));
        $this->assertSame('acme-demo', $manifest['slug']);
        $this->assertSame('Acme Demo', $manifest['name']);

        $this->assertIsArray(json_decode((string) file_get_contents($dir . '/config.json'), true));
    }

    public function testThePackageCarriesThePublishableSectionSet(): void
    {
        $this->runCli('make:extension', '--name=acme-docs', '--target=' . $this->target);

        $readme = (string) file_get_contents($this->target . '/acme-docs/README.md');
        foreach (['## Install', '## Configuration', '## Known limits'] as $section) {
            $this->assertStringContainsString($section, $readme);
        }

        $changelog = (string) file_get_contents($this->target . '/acme-docs/changelog.md');
        $this->assertStringContainsString('## [0.1.0]', $changelog);
    }

    public function testAnExistingTargetDirectoryIsNotOverwritten(): void
    {
        mkdir($this->target . '/acme-here', 0755, true);

        [$exit, , $err] = $this->runCli('make:extension', '--name=acme-here', '--target=' . $this->target);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('already exists', $err);
    }

    public function testANameThatIsNotASlugIsRefused(): void
    {
        [$exit, , $err] = $this->runCli('make:extension', '--name=Not A Slug!!', '--target=' . $this->target);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--name', $err);
    }
}
