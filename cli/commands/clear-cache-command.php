<?php

declare(strict_types=1);

namespace gestalt\CLI;

/**
 * clear:cache — the CLI door to the one cache (Cache::flush(), the same the
 * api/cache.php endpoint reaches; no second clearing path).
 */
class ClearCacheCommand extends Command
{
    public function getName(): string
    {
        return 'clear:cache';
    }

    public function getDescription(): string
    {
        return 'Flush the runtime cache';
    }

    public function execute(array $args, Console $console): int
    {
        cache()->flush();
        $console->info('Cache cleared.');
        return 0;
    }
}
