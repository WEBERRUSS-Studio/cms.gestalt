<?php

declare(strict_types=1);

namespace gestalt\tests\core\log;

use PHPUnit\Framework\TestCase;

/**
 * logger()'s allow-list and Log's methods are one contract (ARCH-01 finding 1).
 *
 * The static-analysis gate's first run found the two halves drifting: the
 * helper allowed eight levels, `gestalt\Log` implements five — calling
 * logger('notice'), logger('alert') or logger('emergency') resolved a method
 * that does not exist, a runtime fatal on a path the docblock ("One of:
 * debug, info, warning, error, critical") never promised. The fix narrowed
 * the allow-list to the five; this test pins the contract in both directions
 * so neither half can drift alone again: a level the allow-list promises
 * without a Log method behind it fails, and a Log level the allow-list
 * silently drops fails too.
 */
final class LoggerLevelContractTest extends TestCase
{
    public function testEveryAllowedLevelIsALogMethod(): void
    {
        $source = file_get_contents(BASE_PATH . '/core/helpers.php');
        $this->assertIsString($source, 'core/helpers.php must be readable');

        $this->assertSame(
            1,
            preg_match('/\$allowedLevels\s*=\s*\[(.*?)\];/s', $source, $m),
            'logger() must carry its $allowedLevels list'
        );
        $this->assertGreaterThan(0, preg_match_all("/'([a-z]+)'/", $m[1], $lm));

        $levels = $lm[1];
        sort($levels);

        // The five levels Log implements — the set the docblock names.
        $this->assertSame(['critical', 'debug', 'error', 'info', 'warning'], $levels);

        foreach ($levels as $level) {
            $this->assertTrue(
                method_exists(\gestalt\Log::class, $level),
                "logger() allows '{$level}' but gestalt\\Log has no such method"
            );
        }
    }
}