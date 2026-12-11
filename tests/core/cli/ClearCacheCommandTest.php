<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * clear:cache — the CLI half of the cache contract (the API half is
 * api/cache.php; one flush behind both: Cache::flush()).
 */
final class ClearCacheCommandTest extends TestCase
{
    /** @var resource */
    private $out;
    /** @var resource */
    private $err;

    protected function setUp(): void
    {
        // The command classes live next to the entry point (cli/commands/) and
        // load through the same bootstrap the binary uses.
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
    }

    private function runCli(): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\ClearCacheCommand());
        $exit = (new Console($commands, $this->out, $this->err))
            ->run(['gestalt', 'clear:cache']);
        rewind($this->out);
        rewind($this->err);
        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    public function testStaleCacheFilesAreGoneAfterTheCommand(): void
    {
        // tests/bootstrap.php points CACHE_DIR at a scratch tree, so this
        // touches the run's cache, never the served site's. The tree only
        // appears once something has been cached — create it like Cache does.
        if (!is_dir(CACHE_DIR)) {
            mkdir(CACHE_DIR, 0777, true);
        }
        $stale = CACHE_DIR . '/deadbeefdeadbeefdeadbeefdeadbeef.cache';
        file_put_contents($stale, 'stale');

        [$exit, $out] = $this->runCli();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Cache cleared', $out);
        $this->assertFileDoesNotExist($stale);
    }
}
