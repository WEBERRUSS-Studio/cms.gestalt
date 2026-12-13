<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * The `export:manifest` door (EXIT-02, Decision 0061).
 *
 * The door only assembles — the builder does the work: --out in, the
 * manifest out, a summary after. The refusals carry the import door's
 * pattern: validate before the first write, a refusal exits 1 with the
 * reason, the Iron Loop holds a failure as an error, never a stack trace.
 */
final class ExportManifestCommandTest extends TestCase
{
    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    private string $dir = '';

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
        $this->dir = sys_get_temp_dir() . '/gestalt-cli-export-' . uniqid('', true);
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * @return array{int, string, string}
     */
    private function runCli(string ...$args): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\ExportManifestCommand());
        $exit = (new Console($commands, $this->out, $this->err))
            ->run(array_merge(['gestalt', 'export:manifest'], $args));
        rewind($this->out);
        rewind($this->err);

        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    public function testTheDoorWritesTheManifestAndReportsTheCounts(): void
    {
        $outDir = $this->dir . '/export';

        [$exit, $out] = $this->runCli('--out=' . $outDir);

        $this->assertSame(0, $exit);
        $this->assertFileExists($outDir . '/manifest.json');
        $manifest = json_decode((string) file_get_contents($outDir . '/manifest.json'), true);
        $this->assertIsArray($manifest);
        $this->assertSame('cms-gestalt-exit', $manifest['format']);
        $this->assertSame('1.0.0', $manifest['format_version']);
        $this->assertSame('public', $manifest['profile']);
        $this->assertStringContainsString('manifest.json written', $out);
        $this->assertStringContainsString('routes', $out);
    }

    public function testTheDoorRefusesWithoutADestination(): void
    {
        [$exit, , $err] = $this->runCli();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--out=DIR', $err);
        $this->assertFileDoesNotExist($this->dir . '/manifest.json');
    }

    public function testTheDoorRefusesPositionalArguments(): void
    {
        [$exit, , $err] = $this->runCli('/some/path');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('takes no arguments', $err);
    }
}
