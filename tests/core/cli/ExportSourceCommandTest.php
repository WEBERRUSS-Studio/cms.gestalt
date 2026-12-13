<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Command;
use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\CLI\ExportSourceCommand;
use PHPUnit\Framework\TestCase;

/**
 * EXIT-06 — the export:source door.
 *
 * The door only assembles — the allowlist, the denylist and the writer live in
 * SourceBundle — so these pin the door's own contract: the refusals by name
 * before any work (positional arguments, a malformed or zero --max-mb), the
 * report (the manifest shape, the file count and total bytes, the exclusions),
 * the exit code, and the ceiling refusing by name rather than writing.
 */
final class ExportSourceCommandTest extends TestCase
{
    private string $tmp = '';

    protected function setUp(): void
    {
        // The CLI commands load through the bootstrap's explicit require_once,
        // not the autoloader — the same line ExportVerifyCommandTest rides.
        require_once BASE_PATH . '/cli/bootstrap.php';

        $this->tmp = sys_get_temp_dir() . '/gestalt-exit06-door-' . substr(uniqid(), -8);
        mkdir($this->tmp, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tmp);
    }

    // ── the refusals, by name ──────────────────────────────────────────────

    public function testTheDoorRefusesPositionalArguments(): void
    {
        [$exit, , $err] = $this->runSource('stray');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('no arguments', $err);
    }

    public function testTheDoorRefusesANonNumericCeiling(): void
    {
        [$exit, , $err] = $this->runSource('--max-mb=abc');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('positive number of megabytes', $err);
    }

    public function testTheDoorRefusesAZeroCeiling(): void
    {
        [$exit, , $err] = $this->runSource('--max-mb=0');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('positive number of megabytes', $err);
    }

    // ── the report and the verdict ─────────────────────────────────────────

    public function testACleanRunWritesAValidBundle(): void
    {
        $out = $this->tmp . '/bundle.zip';
        [$exit, $stdout] = $this->runSource('--out=' . $out);

        $this->assertSame(0, $exit, $stdout);
        $this->assertFileExists($out, 'the bundle is written to --out');
        $this->assertStringContainsString('manifest:', $stdout);
        $this->assertStringContainsString('bundle:', $stdout);
        $this->assertStringContainsString('exclusions applied:', $stdout);
        $this->assertStringContainsString('OK — source', $stdout);

        if (self::hasCommand('unzip')) {
            exec('unzip -t ' . escapeshellarg($out) . ' 2>&1', $lines, $code);
            $this->assertSame(0, $code, 'the bundle is a valid archive: ' . implode("\n", $lines));
        }
    }

    public function testTheReportNamesTheShapeBeforeWriting(): void
    {
        [$exit, $stdout] = $this->runSource('--out=' . $this->tmp . '/bundle.zip');

        $this->assertSame(0, $exit, $stdout);
        // The report carries the counts and the size — the operator can see the
        // expected size before the write completes.
        $this->assertMatchesRegularExpression('/bundle: \d+ files, [\d,]+ bytes/', $stdout);
    }

    public function testTheCeilingRefusesByNameRatherThanWriting(): void
    {
        $out = $this->tmp . '/bundle.zip';
        [$exit, $stdout, $stderr] = $this->runSource('--out=' . $out, '--max-mb=0.0001');

        $this->assertSame(1, $exit, $stdout . $stderr);
        $this->assertStringContainsString('over the --max-mb ceiling', $stderr);
        $this->assertFileDoesNotExist($out, 'a refused bundle is never written');
    }

    // ── the runner ─────────────────────────────────────────────────────────

    private function runSource(string ...$args): array
    {
        return $this->runCli(new ExportSourceCommand(CONTENT_DIR), 'export:source', ...$args);
    }

    /**
     * @return array{int, string, string}
     */
    private function runCli(Command $command, string ...$argv): array
    {
        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');
        $commands = new Commands();
        $commands->register($command);
        $exit = (new Console($commands, $out, $err))->run(array_merge(['gestalt'], $argv));
        rewind($out);
        rewind($err);
        $stdout = (string) stream_get_contents($out);
        $stderr = (string) stream_get_contents($err);
        fclose($out);
        fclose($err);

        return [$exit, $stdout, $stderr];
    }

    private static function hasCommand(string $command): bool
    {
        exec('command -v ' . escapeshellarg($command) . ' >/dev/null 2>&1', $_, $exitCode);

        return $exitCode === 0;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
