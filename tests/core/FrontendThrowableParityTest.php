<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * ARCH-08 — a render-time \Error on the frontend route answers a clean 500,
 * not a half-sent fatal.
 *
 * index.php wrapped dispatch in `catch (\Exception $e)` while api/bootstrap.php
 * carries the full handler set (error, shutdown, uncaught \Throwable). A
 * TypeError raised during template render therefore escaped the frontend
 * handler: the renderer's own output buffer stayed open (its catch was the
 * same `\Exception` shape), PHP flushed the partial page at shutdown, and the
 * answer was half HTML with a fatal behind it — status 200. The 2026-12-08
 * architecture audit named this (F6, recommendation 6).
 *
 * The proof runs the REAL index.php in a child PHP process: BASE_PATH points
 * at this checkout (production core/), CONTENT_DIR/SITE_DIR/CACHE_DIR at a
 * scratch fixture under tests/tmp/ (Decisions 0014/0016/0017 — nothing
 * versioned is ever written). The fixture template emits one marker, then
 * raises a TypeError (`strlen(123)` under `declare(strict_types=1)`).
 *
 * The pins, each red against the `\Exception`-only catch:
 *   1. the status is 500, read back after the child exits;
 *   2. the body is exactly the JSON envelope — the render marker must not
 *      appear anywhere (the half-sent proof);
 *   3. the throwable was logged with file and line (the C41 policy: an answer
 *      without a trace is a closed door);
 *   4. under site.debug the envelope carries the DEBUG-gated detail, and it
 *      is the same shape the old `\Exception` path answered;
 *   5. the handler set lives in ONE place — index.php and api/bootstrap.php
 *      each register `gestalt\ErrorHandlers` and ship no closures of their own.
 */
final class FrontendThrowableParityTest extends TestCase
{
    /** Render marker: appears in the body only when a partial page leaked. */
    private const HALF_SENT = 'half-sent-9c41';

    /** Canary inside the TypeError message — must reach the log, not the body. */
    private const LOG_MARKER = '[HANDLED THROWABLE]';

    private string $scratch = '';

    protected function tearDown(): void
    {
        if ($this->scratch !== '' && is_dir($this->scratch)) {
            $this->removeTree($this->scratch);
        }
        parent::tearDown();
    }

    public function testRenderTimeTypeErrorAnswersCleanFiftyAndLogs(): void
    {
        $result = $this->runFrontendChild('/broken');

        [$status, $body] = $this->splitChildOutput($result['stdout']);

        // 1. clean 500 — the old path died with the default 200 status line out.
        $this->assertSame(500, $status, 'a render-time TypeError must answer 500, got: ' . $result['stdout']);

        // 2. the body is the envelope alone — no half-rendered HTML.
        $this->assertStringNotContainsString(
            self::HALF_SENT,
            $body,
            'a partial page must never reach the wire (the half-sent defect of ARCH-08)'
        );
        $data = json_decode($body, true);
        $this->assertIsArray($data, 'the 500 body must be the JSON envelope, got: ' . $body);
        $this->assertFalse($data['success']);
        $this->assertSame('Internal server error.', $data['message']);

        // 3. the trace exists — the answer alone is not debuggable (C41 policy).
        $this->assertStringContainsString(self::LOG_MARKER, $result['log'], 'the handled throwable must be logged');
        $this->assertStringContainsString('strlen', $result['log'], 'the log line must name the TypeError');
        $this->assertStringContainsString('broken.php on line', $result['log'], 'the log line must carry file and line');
    }

    public function testDebugEnvelopeMatchesTheExceptionPathShape(): void
    {
        $result = $this->runFrontendChild('/broken', debug: true);

        [$status, $body] = $this->splitChildOutput($result['stdout']);
        $this->assertSame(500, $status);

        $data = json_decode($body, true);
        $this->assertIsArray($data, 'the debug 500 body must be the JSON envelope, got: ' . $body);
        // Same keys the old `\Exception` catch answered — ARCH-08 must not
        // reshape the debug envelope, only extend which throwables reach it.
        $this->assertSame(['success', 'message', 'error', 'file', 'line'], array_keys($data));
        $this->assertStringContainsString('strlen', (string) $data['error']);
        $this->assertStringContainsString('broken.php', (string) $data['file']);
        $this->assertIsInt($data['line']);
    }

    public function testHappyPathRenderIsUnchanged(): void
    {
        $result = $this->runFrontendChild('/fine');

        [$status, $body] = $this->splitChildOutput($result['stdout']);
        $this->assertSame(200, $status, 'the happy path must keep 200, got: ' . $result['stdout']);
        $this->assertSame(
            1,
            substr_count($body, 'fine-body-7e12'),
            'a healthy page renders exactly once — shared error handling must not double the output'
        );
    }

    public function testTheHandlerSetIsOneImplementationRegisteredByBothEntryPoints(): void
    {
        $handlers = (string) file_get_contents(BASE_PATH . '/core/log/error-handlers.php');
        $api = (string) file_get_contents(BASE_PATH . '/api/bootstrap.php');
        $index = (string) file_get_contents(BASE_PATH . '/index.php');

        // One implementation: the three handlers are defined once, in the class.
        $this->assertSame(1, substr_count($handlers, 'set_error_handler('));
        $this->assertSame(1, substr_count($handlers, 'register_shutdown_function('));
        $this->assertSame(1, substr_count($handlers, 'set_exception_handler('));

        // Both entry points register that set and ship no closures of their own.
        foreach (['api/bootstrap.php' => $api, 'index.php' => $index] as $name => $source) {
            $this->assertSame(
                0,
                substr_count($source, 'set_error_handler('),
                "$name must not define its own error handler (ARCH-08: extract, never copy)"
            );
            $this->assertSame(
                0,
                substr_count($source, 'set_exception_handler('),
                "$name must not define its own exception handler (ARCH-08: extract, never copy)"
            );
            $this->assertStringContainsString('ErrorHandlers::register()', $source);
        }

        // The frontend catch sees \Throwable, not only \Exception.
        $this->assertStringContainsString('catch (\Throwable', $index);
        $this->assertStringNotContainsString('catch (\Exception', $index);
    }

    /**
     * Boot the real index.php in a child process against a scratch fixture.
     *
     * @return array{stdout: string, log: string}
     */
    private function runFrontendChild(string $uri, bool $debug = false): array
    {
        $this->scratch = TESTS_DIR . '/tmp/frontend-throwable-' . uniqid('', true);
        mkdir($this->scratch . '/content/01.broken', 0777, true);
        mkdir($this->scratch . '/content/02.fine', 0777, true);
        mkdir($this->scratch . '/site/templates', 0777, true);
        mkdir($this->scratch . '/cache', 0777, true);

        $config = var_export(['site' => ['title' => 'Fixture', 'debug' => $debug, 'homepage' => 'broken']], true);
        file_put_contents($this->scratch . '/site/config.php', "<?php return {$config};");

        // The `=== field` content format the flat-file parser reads.
        file_put_contents(
            $this->scratch . '/content/01.broken/index.md',
            "=== title\nBroken\n\n=== template\nbroken\n"
        );
        file_put_contents(
            $this->scratch . '/content/02.fine/index.md',
            "=== title\nFine\n\n=== template\nfine\n"
        );

        // The template that renders first, then raises a TypeError.
        file_put_contents(
            $this->scratch . '/site/templates/broken.php',
            "<?php declare(strict_types=1);\necho '" . self::HALF_SENT . " ';\nstrlen(123);\n"
        );
        file_put_contents(
            $this->scratch . '/site/templates/fine.php',
            "<?php declare(strict_types=1);\necho 'fine-body-7e12';\n"
        );

        $log = $this->scratch . '/error.log';
        $runner = $this->scratch . '/runner.php';
        file_put_contents($runner, <<<PHP
<?php
\$_SERVER['PHP_SELF'] = '/index.php';
\$_SERVER['SCRIPT_NAME'] = '/index.php';
\$_SERVER['REQUEST_URI'] = '{$uri}';
\$_SERVER['REQUEST_METHOD'] = 'GET';
define('BASE_PATH', '{$this->repoRoot()}');
define('CONTENT_DIR', '{$this->scratch}/content');
define('SITE_DIR', '{$this->scratch}/site');
define('SITE_CONFIG_FILE', '{$this->scratch}/site/config.php');
define('CACHE_DIR', '{$this->scratch}/cache');
register_shutdown_function(static function (): void {
    echo "\n@@STATUS " . (int) http_response_code() . "\n";
});
require BASE_PATH . '/index.php';
PHP);

        $stdout = (string) shell_exec(
            escapeshellarg(PHP_BINARY)
            . ' -d display_errors=0 -d error_log=' . escapeshellarg($log)
            . ' ' . escapeshellarg($runner) . ' 2>/dev/null'
        );

        return ['stdout' => $stdout, 'log' => is_file($log) ? (string) file_get_contents($log) : ''];
    }

    /**
     * @return array{0: int, 1: string} status marker + body before it
     */
    private function splitChildOutput(string $stdout): array
    {
        $at = strrpos($stdout, '@@STATUS ');
        if ($at === false) {
            $this->fail('the child never reported its status line: ' . $stdout);
        }
        $body = substr($stdout, 0, $at);
        $status = (int) trim(substr($stdout, $at + strlen('@@STATUS ')));

        return [$status, trim($body)];
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    private function removeTree(string $dir): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink((string) $item->getPathname());
        }
        @rmdir($dir);
    }
}
