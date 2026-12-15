<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Tests for bin/check-public-paths.sh — QUALITY-16.
 *
 * Why this test exists. Measured 2026-12-07: the check printed
 * "OK — 22 protected paths refused" with exit 0 against a base URL that does
 * not serve — a wrong worktree-route form answered 404 at every path, and the
 * script counts 404 as refused (legitimately, for a protected path). A
 * confidentiality check that passes on a dead host is the false-green class
 * the script exists to prevent: a missing deny rule and a site that does not
 * boot look identical when every path answers 404.
 *
 * The fix asserts the subject is alive before judging its refusals. Both
 * directions are tested here against a local `php -S` — no dev host, no CI
 * network: a router that answers 404 to everything (the measured failure) and
 * a router that serves `/` and `/index.php` with 200 and refuses everything
 * else with 403 (the hardened shape the script's own header documents). The
 * protected set is never hard-coded: the hardened router refuses whatever the
 * script probes, so the test cannot drift from PROTECTED_PATHS. The CSP leg
 * (SEC-12 / Decision 0089) follows the same discipline: the hardened router
 * emits the frame-src posture the script's own EMBED_ORIGINS list declares,
 * read from the script at test time.
 */
final class CheckPublicPathsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-path-check-' . uniqid('', true);
        mkdir($this->dir, 0755, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** The measured failure: a base URL whose every answer is 404. */
    public function testASiteThatDoesNotServeFailsInsteadOfReportingOK(): void
    {
        [$process, $port] = $this->startServer('dead-router.php');

        try {
            [$exit, $output] = $this->runScript($this->url($port));

            $this->assertSame(
                1,
                $exit,
                "the check passed on a site that does not serve — the refusal result is vacuous:\n$output"
            );
            $this->assertStringContainsString('does not serve', $output);
            $this->assertStringContainsString($this->url($port), $output, 'the message must name the base URL');
            $this->assertStringContainsString('404', $output, 'the message must name the root status');
        } finally {
            $this->stopServer($process);
        }
    }

    /** A dead port is the same shape: no answer at all must not read as refusal. */
    public function testAConnectionRefusedBaseURLFails(): void
    {
        [$exit, $output] = $this->runScript('http://127.0.0.1:1');

        $this->assertSame(1, $exit, "the check passed on an unreachable host:\n$output");
        $this->assertStringContainsString('does not serve', $output);
    }

    /** The regression guard: a served, hardened site must still pass — and say so. */
    public function testAServedHardenedSiteStillPassesAndNamesTheRootStatus(): void
    {
        [$process, $port] = $this->startServer('served-router.php');

        try {
            [$exit, $output] = $this->runScript($this->url($port));

            $this->assertSame(0, $exit, "the check failed on a served, hardened site:\n$output");
            $this->assertStringContainsString('protected paths refused', $output);
            $this->assertMatchesRegularExpression(
                '/root[^0-9]*200|200[^0-9]*root|serves[^0-9]*200/i',
                $output,
                "the success line must show the check ran against a live site:\n$output"
            );
        } finally {
            $this->stopServer($process);
        }
    }

    // ==================================================================
    // Harness: a local php -S with a router, an ephemeral port, no network.
    // ==================================================================

    private function url(int $port): string
    {
        return "http://127.0.0.1:$port";
    }

    /**
     * @return array{0: resource, 1: int} the process and its port
     */
    private function startServer(string $router): array
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            $this->fail("cannot reserve a local port: $errstr");
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $port = (int) substr($name, strrpos($name, ':') + 1);

        $routerFile = $this->dir . '/' . $router;
        file_put_contents($routerFile, $this->routerSource($router));

        $process = proc_open(
            ['php', '-S', "127.0.0.1:$port", $routerFile],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            $this->fail('cannot start php -S');
        }

        // Wait until the server accepts connections (max ~5 s).
        for ($i = 0; $i < 50; $i++) {
            $connection = @fsockopen('127.0.0.1', $port, $errno2, $errstr2, 0.2);
            if ($connection !== false) {
                fclose($connection);
                break;
            }
            usleep(100000);
        }

        return [$process, $port];
    }

    private function stopServer($process): void
    {
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
    }

    private function routerSource(string $router): string
    {
        if ($router === 'dead-router.php') {
            // The measured failure shape: every path answers 404.
            return <<<'PHP'
<?php
http_response_code(404);
echo "no route for you";
PHP;
        }

        // The hardened shape: the site serves, everything else is refused.
        // The CSP leg (SEC-12 / Decision 0089): the fixture emits the
        // frame-src posture the script's own EMBED_ORIGINS list declares —
        // read from the script at test time, so the fixture cannot drift
        // from the list (the PROTECTED_PATHS discipline applied to the
        // embed list).
        $source = <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if ($path === '/' || $path === '/index.php') {
    http_response_code(200);
    header("Content-Security-Policy: default-src 'self'; frame-src __EMBED_SRC__;");
    echo 'ok';
    return;
}
http_response_code(403);
echo 'refused';
PHP;

        return str_replace(
            '__EMBED_SRC__',
            "'self' " . implode(' ', $this->embedOriginsFromScript()),
            $source
        );
    }

    /**
     * The embed origins the script's own EMBED_ORIGINS list declares.
     *
     * @return list<string>
     */
    private function embedOriginsFromScript(): array
    {
        $script = file_get_contents(BASE_PATH . '/bin/check-public-paths.sh');
        $this->assertIsString($script);
        $this->assertMatchesRegularExpression(
            '/EMBED_ORIGINS=\(.*?\)/s',
            (string) $script,
            'the script must declare its EMBED_ORIGINS list — the CSP leg reads it'
        );
        preg_match('/EMBED_ORIGINS=\((.*?)\)/s', (string) $script, $block);
        preg_match_all('/"([^"]+)"/', $block[1] ?? '', $hosts);

        return $hosts[1];
    }

    /**
     * @return array{0: int, 1: string} exit code and combined output
     */
    private function runScript(string $baseUrl): array
    {
        $process = proc_open(
            [BASE_PATH . '/bin/check-public-paths.sh', $baseUrl],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            $this->fail('cannot run bin/check-public-paths.sh');
        }

        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return [$exit, $output];
    }
}
