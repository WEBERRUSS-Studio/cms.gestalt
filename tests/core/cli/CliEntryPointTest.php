<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use PHPUnit\Framework\TestCase;

/**
 * The entry point `cli/gestalt` as a shipped file.
 *
 * Runs the real binary as a child process — the wiring (constants,
 * autoloader, registry) is what this pins, not the command internals.
 * Also pins the web guard: the file refuses a non-CLI SAPI by hand, and
 * the deny rules of both shipped server configs (pinned in
 * HtaccessSyntaxTest) stand behind it.
 */
final class CliEntryPointTest extends TestCase
{
    private function cli(string ...$args): array
    {
        $cmd = 'php ' . escapeshellarg(BASE_PATH . '/cli/gestalt');
        foreach ($args as $arg) {
            $cmd .= ' ' . escapeshellarg($arg);
        }
        $lines = [];
        $status = 0;
        exec($cmd . ' 2>&1', $lines, $status);
        return [$status, implode("\n", $lines)];
    }

    public function testNoArgumentsPrintsTheCommandListAndExitsClean(): void
    {
        [$status, $output] = $this->cli();

        $this->assertSame(0, $status);
        $this->assertStringContainsString('clear:cache', $output);
        $this->assertStringContainsString('make:collection', $output);
        $this->assertStringContainsString(GESTALT_VERSION, $output);
    }

    public function testAnUnknownCommandExitsNonZeroAndNamesIt(): void
    {
        [$status, $output] = $this->cli('definitely-not-a-command');

        $this->assertSame(1, $status);
        $this->assertStringContainsString('definitely-not-a-command', $output);
    }

    public function testTheBinaryRefusesToRunOutsideTheCliSapi(): void
    {
        // Belt and braces: the URL layer already denies cli/ (server configs,
        // probed by bin/check-public-paths.sh); the file itself must not be
        // a working web endpoint if a host misconfigures the rules.
        $source = (string) file_get_contents(BASE_PATH . '/cli/gestalt');
        $this->assertStringContainsString("PHP_SAPI !== 'cli'", $source);
    }

    public function testTheBinaryIsExecutableAsDocumented(): void
    {
        // The BackupScriptTest lesson: a tracked tool invoked by name must
        // actually carry the exec bit, or every documented `cli/gestalt ...`
        // invocation fails with "Permission denied" on a fresh checkout.
        $this->assertTrue(is_executable(BASE_PATH . '/cli/gestalt'));
    }

    public function testClearCacheRunsThroughTheRealBinary(): void
    {
        // The child boot defines CACHE_DIR the way production does (the
        // BASE_PATH/.cache of THIS tree — a worktree cache, not the served
        // site's), which is exactly the boot this test exists for.
        $cacheDir = BASE_PATH . '/.cache';
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }
        $stale = $cacheDir . '/entrypoint-stale.cache';
        file_put_contents($stale, 'stale');

        [$status, $output] = $this->cli('clear:cache');

        $this->assertSame(0, $status);
        $this->assertStringContainsString('Cache cleared', $output);
        $this->assertFileDoesNotExist($stale);
    }
}
