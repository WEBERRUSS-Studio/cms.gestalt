<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use PHPUnit\Framework\TestCase;

/**
 * The update reader and the checker share one cache key (ARCH-01 finding 3).
 *
 * UpdateChecker::CACHE_KEY (extracted in QUALITY-08 split 6) is written by
 * the channel check and read by Updater::checkPhpVersionCompatibility() —
 * which read `self::CACHE_KEY`, a constant Updater never defined. Every
 * call to the reader was a runtime Error on the live update path
 * (updater.php:433, before any download). The key is the contract between
 * writer and reader, so it is public now, and this test pins both halves:
 * the constant's visibility and the reader's verdict on a cached manifest.
 *
 * The fixture primes the cache under the checker's own key with an
 * impossible requirement — a wrong key, a missing constant, or a reader
 * that ignores the cache all fail here. The entry carries a 1s TTL, so a
 * run leaves nothing behind.
 */
final class UpdaterPhpVersionCompatibilityTest extends TestCase
{
    public function testItReadsTheManifestTheCheckerCaches(): void
    {
        $constant = new \ReflectionClassConstant(\gestalt\UpdateChecker::class, 'CACHE_KEY');
        $this->assertTrue(
            $constant->isPublic(),
            'UpdateChecker::CACHE_KEY is the shared contract between writer and reader'
        );

        cache()->set(\gestalt\UpdateChecker::CACHE_KEY, ['php_min_version' => '99.0'], 1);

        $method = new \ReflectionMethod(\gestalt\Updater::class, 'checkPhpVersionCompatibility');
        $updater = (new \ReflectionClass(\gestalt\Updater::class))->newInstanceWithoutConstructor();
        $result = $method->invoke($updater);

        $this->assertFalse($result['compatible']);
        $this->assertStringContainsString('99.0', $result['message']);
    }
}