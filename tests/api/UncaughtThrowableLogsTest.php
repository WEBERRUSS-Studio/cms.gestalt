<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * C41 — an uncaught Throwable must leave a trace, not only an answer.
 *
 * The API's uncaught handler answered
 * 500 {"success":false,"message":"An internal error occurred."} and called
 * error_log() **only in its headers_sent() branch**. The normal case is headers
 * NOT sent, so the handler answered and stayed silent. Measured in the
 * weberruss.studio snapshot (docs/audits/2026-10-30-b29-rss-panel-500.md § 3):
 * one extension settings door answered 500 for eight commits with an empty
 * `.logs/`, and the cause was only reachable by flipping `site.debug` on — a
 * production-no-touch decision, not a debugging step. The error handler and the
 * shutdown handler already logged unconditionally; this handler was the outlier.
 *
 * The severity policy stays intact: with DEBUG off the body keeps the generic
 * message, and the detail (message + file + line) goes to the log only.
 *
 * ARCH-08 moved the handler set out of api/bootstrap.php into
 * `gestalt\ErrorHandlers` (one implementation, registered by both entry
 * points). These pins follow the code: they run against the shipped class,
 * not against a copy, exactly as before the move.
 */
final class UncaughtThrowableLogsTest extends TestCase
{
    private const HANDLERS = __DIR__ . '/../../core/log/error-handlers.php';

    /**
     * The handler set now depends on Log::channel (OPR-07's alarm companion) —
     * the child fixture loads the dependency the way the bootstrap's autoloader
     * does in production.
     */
    private const LOG = __DIR__ . '/../../core/log/log.php';

    /** Canary message: it must appear in the log line and never in the body. */
    private const CANARY = 'c41-uncaught-canary-8f2a';

    /** Scratch instance for the subprocess run, removed in tearDown. */
    private string $scratch = '';

    protected function tearDown(): void
    {
        if ($this->scratch !== '' && is_dir($this->scratch)) {
            foreach (glob($this->scratch . '/*') ?: [] as $file) {
                @unlink((string) $file);
            }
            @rmdir($this->scratch);
        }
        parent::tearDown();
    }

    /**
     * The pin for the defect itself: the log call may not hide in the
     * headers_sent() else-branch (the C22 source-order tripwire pattern).
     */
    public function testTheHandlerLogsBeforeItAnswers(): void
    {
        $handler = $this->handlerBody();

        $logAt = strpos($handler, 'error_log(');
        $this->assertNotFalse($logAt, 'the exception handler must log at all');

        $guardAt = strpos($handler, 'headers_sent(');
        $this->assertNotFalse($guardAt, 'the handler must keep its headers_sent() guard');
        $this->assertLessThan(
            $guardAt,
            $logAt,
            'the log must sit before the headers_sent() guard, not in its else-branch: '
                . 'headers-not-sent is the normal case and was the silent one (C41)'
        );
    }

    public function testTheGenericBodyStillStaysGeneric(): void
    {
        // Logging must not become disclosure: the detail moves to the log, the
        // non-debug body keeps its generic message.
        $this->assertStringContainsString("'An internal error occurred.'", $this->handlerBody());
    }

    /**
     * Behaviour, not shape: run the shipped handler in a child PHP process with
     * an uncaught Throwable and read what both sinks got — stdout (the answer)
     * and the error log (the trace).
     */
    public function testAnUncaughtThrowableLogsMessageFileAndLineAndStillAnswers(): void
    {
        $this->scratch = sys_get_temp_dir() . '/c41-' . bin2hex(random_bytes(6));
        mkdir($this->scratch, 0777, true);
        $log = $this->scratch . '/error.log';
        $fixture = $this->scratch . '/endpoint.php';

        // ob_start() keeps headers unsent in the child, which is the branch the
        // defect lived in. DEBUG is not defined, which is the production state.
        file_put_contents($fixture, implode("\n", [
            '<?php',
            '// The shipped handler set, registered exactly as api/bootstrap.php does.',
            "ini_set('error_log', " . var_export($log, true) . ');',
            'ob_start();',
            'require ' . var_export(self::LOG, true) . ';',
            'require ' . var_export(self::HANDLERS, true) . ';',
            '\gestalt\ErrorHandlers::register();',
            'throw new \RuntimeException(' . var_export(self::CANARY, true) . ');',
        ]));

        $body = (string) shell_exec(
            escapeshellarg(PHP_BINARY) . ' -d display_errors=0 ' . escapeshellarg($fixture) . ' 2>/dev/null'
        );
        $trace = is_file($log) ? (string) file_get_contents($log) : '';

        // 1. the trace exists and names message, file and line
        $this->assertStringContainsString('[UNCAUGHT EXCEPTION]', $trace, 'an uncaught Throwable left no log line (C41)');
        $this->assertStringContainsString(self::CANARY, $trace, 'the log line must carry the message');
        $this->assertStringContainsString('endpoint.php on line', $trace, 'the log line must carry file and line');

        // 2. the answer is unchanged, and it does not leak the message
        $this->assertStringContainsString('An internal error occurred.', $body, 'the handler must still answer the generic 500 body');
        $this->assertStringNotContainsString(self::CANARY, $body, 'the message must stay out of a non-debug response');
    }

    /**
     * The body of `ErrorHandlers::handleThrowable()`, verbatim from the shipped
     * class file, so the pins above run against the shipped handler rather
     * than against a copy of it.
     */
    private function handlerBody(): string
    {
        $source = (string) file_get_contents(self::HANDLERS);
        $open = 'public static function handleThrowable(';
        $this->assertSame(1, substr_count($source, $open), 'expected exactly one throwable handler in the class');

        $braceAt = strpos($source, '{', (int) strpos($source, $open));
        $this->assertNotFalse($braceAt, 'the handler method does not open in the shape this test reads');

        $depth = 0;
        $length = strlen($source);
        for ($i = $braceAt; $i < $length; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return (string) substr($source, $braceAt, $i - $braceAt + 1);
                }
            }
        }

        $this->fail('the throwable handler does not close in the shape this test reads');
    }
}
