<?php

declare(strict_types=1);

namespace gestalt\tests\core\log;

use PHPUnit\Framework\TestCase;
use gestalt\Log;

/**
 * Log write-guard tests.
 *
 * A broken or unwritable log location must degrade SILENTLY: no PHP warning,
 * no exception, no output. API endpoints convert PHP warnings into HTTP 500
 * responses — an unwritable .logs (SELinux/DAC on a hardened host) therefore
 * used to turn every request that logs into "A server error occurred." and
 * bricked the whole panel (incident 2026-09-20 on the weberruss.studio host).
 */

/**
 * Test accessor for Log's protected static internals.
 */
class TestableLog extends Log
{
    public static function pointAt(?string $dir): void
    {
        self::$logDir = $dir;
    }

    public static function currentDir(): ?string
    {
        return self::$logDir;
    }

    public static function writeInfo(string $message): void
    {
        self::write(self::INFO, $message);
    }
}

final class LogWriteTest extends TestCase
{
    /** Log dir for this test; empty while setUp skipped the test (root). */
    private string $tmp = '';

    /** @var list<int> captured error numbers */
    private array $errors = [];

    protected function setUp(): void
    {
        if (function_exists('posix_getuid') && posix_getuid() === 0) {
            $this->markTestSkipped('chmod-based permission tests are meaningless as root');
        }
        $this->tmp = sys_get_temp_dir() . '/gestalt-logtest-' . uniqid('t', true);
        mkdir($this->tmp, 0755, true);
        $this->errors = [];
    }

    protected function tearDown(): void
    {
        TestableLog::pointAt(null);
        if ($this->tmp !== '') {
            $this->removeTree($this->tmp);
        }
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeTree($path) : @unlink($path);
        }
        @chmod($dir, 0755);
        @rmdir($dir);
    }

    /**
     * Run a callable with an error collector; returns [returnValue, errorNumbers].
     *
     * @return array{0: mixed, 1: list<int>}
     */
    private function captureErrors(callable $fn): array
    {
        $seen = [];
        set_error_handler(function (int $errno) use (&$seen): bool {
            // Mirror the production error handler: @-suppressed notices never
            // reach the response (PHP 8 still invokes the handler, the mask
            // marks them as silenced).
            if (!(error_reporting() & $errno)) {
                return true;
            }
            $seen[] = $errno;
            return true;
        });
        try {
            $value = $fn();
        } finally {
            restore_error_handler();
        }
        return [$value, $seen];
    }

    public function testInfoWritesEntryToLogDir(): void
    {
        TestableLog::pointAt($this->tmp);
        TestableLog::info('greeting-4711');

        $files = glob($this->tmp . '/*.log') ?: [];
        $this->assertNotEmpty($files, 'a log file must be created in the log dir');
        $this->assertStringContainsString('greeting-4711', (string) file_get_contents($files[0]));
    }

    public function testUnwritableLogDirEmitsNoWarningAndDoesNotThrow(): void
    {
        // Parent without write bit -> the nested log dir can neither be
        // created nor resolved; file_put_contents() on the missing path used
        // to raise E_WARNING "Failed to open stream".
        $blocked = $this->tmp . '/locked';
        mkdir($blocked, 0755, true);
        @chmod($blocked, 0555);
        TestableLog::pointAt($blocked . '/deeper');

        [, $errors] = $this->captureErrors(function (): void {
            TestableLog::info('must-not-crash');
        });

        $this->assertSame(
            [],
            $errors,
            'logging into an unwritable location must not raise any PHP error'
        );
        @chmod($blocked, 0755);
    }

    public function testExistingUnwritableLogFileEmitsNoWarning(): void
    {
        $logFile = $this->tmp . '/' . date('Y-m') . '.log';
        file_put_contents($logFile, 'seed');
        @chmod($logFile, 0444);
        TestableLog::pointAt($this->tmp);

        [, $errors] = $this->captureErrors(function (): void {
            TestableLog::info('append-attempt');
        });

        $this->assertSame([], $errors, 'appending to a read-only log file must not raise any PHP error');
        $this->assertStringNotContainsString('append-attempt', (string) file_get_contents($logFile));
    }
}
