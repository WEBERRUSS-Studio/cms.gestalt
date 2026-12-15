<?php

declare(strict_types=1);

namespace gestalt\tests\core\log;

use PHPUnit\Framework\TestCase;

/**
 * OPR-07 — the fatal-path companion of error_log(): one named place for
 * operator-visible errors.
 *
 * Before this row, uncaught throwables, PHP warnings, listener failures and
 * the rate-limit alarm went through error_log() into the SERVER log only —
 * after a 500, the product's own log directory held nothing (assessment N13).
 * The decision, named in the row: the fatal paths write the .logs channel TOO
 * (Log::channel — always on, log.level does not silence an alarm; 0068's
 * discipline), the server log keeps its raw copy, the channel copy is BOUNDED
 * (truncated, never context, never bodies).
 */
final class LogChannelTest extends TestCase
{
    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    private string $logDir = '';

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');

        $this->logDir = TESTS_DIR . '/tmp/q07-channel-' . substr(md5((string) mt_rand()), 0, 6);
        mkdir($this->logDir, 0755, true);
        (new \ReflectionProperty(\gestalt\Log::class, 'logDir'))->setValue(null, $this->logDir);

        // The server log's own file, so the raw-copy half of the decision is
        // provable and the CLI's error_log() stops leaking into test output.
        $this->serverLog = $this->logDir . '/server-error.log';
        ini_set('error_log', $this->serverLog);
    }

    private string $serverLog = '';

    protected function tearDown(): void
    {
        (new \ReflectionProperty(\gestalt\Log::class, 'logDir'))->setValue(null, null);
        (new \ReflectionProperty(\gestalt\Log::class, 'minLevel'))->setValue(null, null);
        foreach (glob($this->logDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->logDir);
        fclose($this->out);
        fclose($this->err);
    }

    private function channelFile(): string
    {
        return $this->logDir . '/' . date('Y-m') . '.log';
    }

    private function channelContents(): string
    {
        return (string) @file_get_contents($this->channelFile());
    }

    public function testTheChannelWritesEvenWhenTheLevelWouldSilenceIt(): void
    {
        // The alarm discipline (0068): an alarm silenced by configuration is
        // no alarm. log.level=critical must not mute the fatal-path copy.
        (new \ReflectionProperty(\gestalt\Log::class, 'minLevel'))->setValue(null, \gestalt\Log::CRITICAL);

        \gestalt\Log::warning('ordinary warning, filtered by level');
        $this->assertSame('', $this->channelContents(),
            'a level-filtered call writes nothing (the knob works for ordinary calls)');

        \gestalt\Log::channel('[TEST-ALARM]', 'the fatal-path companion');
        $contents = $this->channelContents();
        $this->assertStringContainsString('[TEST-ALARM]', $contents,
            'the channel is ALWAYS on — log.level does not silence it');
        $this->assertStringContainsString('the fatal-path companion', $contents);
    }

    public function testTheChannelBoundsItsMessage(): void
    {
        \gestalt\Log::channel('[TEST-BIG]', str_repeat('x', 5000));
        $contents = $this->channelContents();
        $this->assertLessThan(600, strlen($contents),
            'the channel copy is bounded — a huge throwable message cannot flood the product log');
        $this->assertStringContainsString('truncated', $contents);
    }

    public function testTheChannelCannotBeForgedWithLineBreaks(): void
    {
        // Review finding on the row's own artifact: the channel's discipline
        // is "an alarm, not a data sink" — but a message carrying CR/LF could
        // still forge a line in the monthly log: a fake date prefix and a
        // fake [ERROR] read as a second alarm to whoever parses the file.
        // The strip keeps the content visible (an escape, not a drop) and
        // kills the break — in the message AND in the tag.
        \gestalt\Log::channel(
            '[TEST-FORGE]',
            "real payload\n[2099-01-01 00:00:00] [ERROR] [FORGED] injected line"
        );
        \gestalt\Log::channel("[TEST\nFORGE-TAG]", 'tag-borne break');

        $contents = $this->channelContents();
        $lines = array_values(array_filter(explode("\n", $contents), static fn ($l) => $l !== ''));

        $this->assertStringContainsString('injected line', $contents,
            'the payload stays visible — the strip is an escape, not a drop');
        $this->assertStringContainsString('\n', $contents,
            'the break rides as its literal escape');
        foreach ($lines as $line) {
            $this->assertDoesNotMatchRegularExpression('/^\[2099/', $line,
                'no line begins with the forged date prefix');
        }
        // One entry per call — a forged break would add lines.
        $this->assertSame(2, count($lines), 'the strip keeps one entry per call');
    }

    public function testTheRateLimitAlarmRidesTheChannel(): void
    {
        // Decision 0068's own signal used to reach only the server log.
        \gestalt\RateLimitAlarm::reset();
        \gestalt\RateLimitAlarm::raise('store unreadable', '/path/to/store.php');

        $contents = $this->channelContents();
        $this->assertStringContainsString('[RATE-LIMIT]', $contents,
            'the alarm lands in the product log too — the runbook names one place');
        $this->assertStringContainsString('store unreadable', $contents);
    }

    public function testTheLevelNameDoorNormalizesStringsToInts(): void
    {
        // The e2e measured the defect the day config.example.php documented
        // log.level: the config writes 'info' (a name), $minLevel is ?int —
        // the raw assignment TypeErrored the whole request ("Cannot assign
        // string to property gestalt\Log::$minLevel"). One resolver now.
        // no setAccessible: PHP 8.1+ reflection is scope-independent (and
        // 8.5 deprecates the call)
        $m = new \ReflectionMethod(\gestalt\Log::class, 'levelConstant');
        $this->assertSame(\gestalt\Log::INFO, $m->invoke(null, 'info'));
        $this->assertSame(\gestalt\Log::WARNING, $m->invoke(null, 'WARNING'));
        $this->assertSame(\gestalt\Log::CRITICAL, $m->invoke(null, 'critical'));
        $this->assertSame(7, $m->invoke(null, 7));
        $this->assertSame(\gestalt\Log::INFO, $m->invoke(null, 'nonsense'));
    }

    public function testAFailingEventListenerRidesTheChannel(): void
    {
        \gestalt\Events::listen('q07.test', static function (): void {
            throw new \RuntimeException('q07-listener-canary');
        });
        ob_start();
        \gestalt\Events::dispatch('q07.test', []);
        ob_end_clean();

        $contents = $this->channelContents();
        $this->assertStringContainsString('[LISTENER]', $contents,
            'a listener failure lands in the product log too');
        $this->assertStringContainsString('q07-listener-canary', $contents);
    }

    public function testAnUncaughtThrowableRidesTheChannel(): void
    {
        // The C41 pattern: the handler closes output buffers by design
        // (discardBuffers), so it runs in a child process — the same shape
        // UncaughtThrowableLogsTest uses, pointed at BOTH sinks.
        $child = TESTS_DIR . '/tmp/q07-child-' . substr(md5((string) mt_rand()), 0, 6) . '.php';
        if (!is_dir(TESTS_DIR . '/tmp')) {
            mkdir(TESTS_DIR . '/tmp', 0755, true);
        }
        file_put_contents($child, implode("\n", [
            '<?php',
            'require ' . var_export(BASE_PATH . '/core/log/log.php', true) . ';',
            'require ' . var_export(BASE_PATH . '/core/log/error-handlers.php', true) . ';',
            "(new ReflectionProperty(\gestalt\Log::class, 'logDir'))->setValue(null, " . var_export($this->logDir, true) . ');',
            'ob_start();',
            '\gestalt\ErrorHandlers::handleThrowable(new \RuntimeException("q07-uncaught-canary"));',
            // no ob_end_flush: the handler discarded the buffer by design
        ]));
        // -d error_log: the child is its own process — the test's ini_set
        // does not travel; the server-log pin needs the child pointed at it.
        $body = (string) shell_exec(escapeshellarg(PHP_BINARY)
            . ' -d display_errors=0 -d error_log=' . escapeshellarg($this->serverLog) . ' '
            . escapeshellarg($child) . ' 2>/dev/null');
        @unlink($child);

        $contents = $this->channelContents();
        $this->assertStringContainsString('[UNCAUGHT EXCEPTION]', $contents,
            'the uncaught path writes the product log — after a 500 the operator greps ONE place');
        $this->assertStringContainsString('q07-uncaught-canary', $contents);
        // the raw copy stays in the server log, and the answer is unchanged
        $this->assertStringContainsString('q07-uncaught-canary', (string) @file_get_contents($this->serverLog),
            'the server log keeps its raw copy');
        $this->assertStringContainsString('An internal error occurred.', $body,
            'the generic 500 body is unchanged');
    }

    public function testAWarningRidesTheChannel(): void
    {
        // handleError swallows warnings and answers true; the companion must
        // not change that answer (the 2026-09-20 incident's rule stands).
        // The runtime mask is set explicitly: the handler honours it by
        // design, and PHPUnit's own reporting level is not the web SAPI's.
        $previous = error_reporting(E_ALL);
        ob_start();
        $handled = \gestalt\ErrorHandlers::handleError(E_WARNING, 'q07-warning-canary');
        ob_end_clean();
        error_reporting($previous);

        $this->assertTrue($handled, 'the swallow-and-continue answer is unchanged');
        $this->assertStringContainsString('[WARNING]', $this->channelContents(),
            'PHP warnings ride the channel too — the assessment named them');
        $this->assertStringContainsString('q07-warning-canary', (string) @file_get_contents($this->serverLog),
            'the server log keeps its raw copy');
    }
}
