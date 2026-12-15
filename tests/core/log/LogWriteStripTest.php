<?php

declare(strict_types=1);

namespace gestalt\tests\core\log;

use PHPUnit\Framework\TestCase;

/**
 * SEC-14 — the ordinary path learns the channel's strip.
 *
 * OPR-07's review fixed the ALARM channel against line forgery (PR #437):
 * a CR/LF in tag or message could forge a line in the monthly log — a fake
 * date prefix and [ERROR] reading as a second alarm to whoever parses the
 * file. The same raw write lives in Log::write, the door every public log
 * method rides. Its callers interpolate runtime data: the failed-login
 * message carries the submitted identity's first character (one \n is
 * enough to break), a forced password change names the submitted user, API
 * errors name the request. The context door is already safe — json_encode
 * escapes control characters — and this file pins that half too, so a
 * future format change cannot reopen it silently.
 */
final class LogWriteStripTest extends TestCase
{
    private string $logDir = '';

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';
        // uniqid, not an mt_rand digest: the QUALITY-75 fix measured the
        // collision — a reused directory reads an earlier run's lines.
        $this->logDir = TESTS_DIR . '/tmp/sec14-strip-' . uniqid('', true);
        mkdir($this->logDir, 0755, true);
        (new \ReflectionProperty(\gestalt\Log::class, 'logDir'))->setValue(null, $this->logDir);
        (new \ReflectionProperty(\gestalt\Log::class, 'minLevel'))->setValue(null, \gestalt\Log::DEBUG);
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(\gestalt\Log::class, 'logDir'))->setValue(null, null);
        (new \ReflectionProperty(\gestalt\Log::class, 'minLevel'))->setValue(null, null);
        foreach (glob($this->logDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->logDir);
    }

    private function contents(): string
    {
        return (string) @file_get_contents($this->logDir . '/' . date('Y-m') . '.log');
    }

    /** @return list<string> */
    private function lines(): array
    {
        return array_values(array_filter(explode("\n", $this->contents()), static fn ($l) => $l !== ''));
    }

    public function testTheOrdinaryPathCannotBeForgedWithLineBreaks(): void
    {
        \gestalt\Log::warning(
            "real payload\n[2099-01-01 00:00:00] [ERROR] [FORGED] injected line"
        );

        $contents = $this->contents();
        $this->assertStringContainsString('injected line', $contents,
            'the payload stays visible — the strip is an escape, not a drop');
        $this->assertStringContainsString('\n', $contents,
            'the break rides as its literal escape');
        foreach ($this->lines() as $line) {
            $this->assertDoesNotMatchRegularExpression('/^\[2099/', $line,
                'no line begins with the forged date prefix');
        }
        $this->assertCount(1, $this->lines(), 'the strip keeps one entry per call');
    }

    public function testTheFailedLoginShapeStaysOneLine(): void
    {
        // The measured caller (auth-credentials): the failed-login message
        // carries the submitted identity's FIRST character — substr of a
        // leading "\n" is itself a break, one character is enough.
        $submitted = "\nnot-a-real-identity";
        \gestalt\Log::warning('Failed login attempt for username: ' . substr($submitted, 0, 1) . '***');

        $this->assertCount(1, $this->lines(),
            'the first character of a submitted identity cannot break the line');
        $this->assertStringContainsString('Failed login attempt for username:', $this->contents());
    }

    public function testTheContextDoorWasAlreadySafeAndStaysOneLine(): void
    {
        // The audit's other half: context rides json_encode, which escapes
        // control characters — pinned so the safe door stays measured safe.
        \gestalt\Log::info('context door', ['identity' => "a\r\nb"]);

        $this->assertCount(1, $this->lines(), 'JSON-escaped context cannot break the line either');
    }
}
