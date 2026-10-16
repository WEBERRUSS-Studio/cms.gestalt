<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * C20 — api/locales/index.php must take the site config lock.
 *
 * The locale endpoint read site/config.php at the top of the request, edited
 * the locale block and wrote the whole document back with a bare atomic
 * rename — no lock between read and write. A user created by api/users/*.php
 * in the same window started from the same config, and the locale write
 * silently discarded it (the same read-modify-write race C17 closed for the
 * auth writers; the C17 review flagged this endpoint, core owns the fix).
 *
 * The endpoint now runs the whole cycle inside withSiteConfigLock(). These
 * tests fork a child that runs the real endpoint against a scratch config
 * (Decision 0016): while this process holds <config>.lock, the write must
 * not happen; a GET must NOT block, because only the write path needs the
 * lock.
 */
final class LocalesConfigLockTest extends TestCase
{
    private string $dir = '';

    private string $configFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-loclock-' . uniqid('', true);
        mkdir($this->dir, 0755, true);
        $this->configFile = $this->dir . '/config.php';
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function testLocaleWriteWaitsForTheSiteConfigLock(): void
    {
        $this->writeConfig();

        $handle = $this->holdConfigLock();
        [$proc, $pipes] = $this->spawnEndpoint('POST', [
            'action' => 'add',
            'locale' => 'es',
            'name' => 'Spanish',
            '_csrf_token' => 'testtoken',
        ]);

        $out = $this->pump($proc, $pipes, 'STARTED', 15000);
        // Settle window: give an unblocked child (pre-C20) time to write, so
        // the assertions below are a statement about the lock, not about speed.
        $out .= $this->pump($proc, $pipes, "\0", 1000);
        try {
            $this->assertStringContainsString('STARTED', $out, 'child process must have started. ' . $this->childError());
            $this->assertStringNotContainsString(
                'DONE',
                $out,
                'the locale endpoint must block while the site config lock is held (C20)'
            );
            $config = include $this->configFile;
            $this->assertSame(
                ['en'],
                $config['locale']['available_locales'],
                'the locale write must not happen while the lock is held (C20)'
            );
        } finally {
            $this->releaseConfigLock($handle);
        }

        $out .= $this->pump($proc, $pipes, 'DONE', 30000);
        $this->closeChild($proc, $pipes);
        $this->assertStringContainsString('DONE', $out, 'child output: ' . $out . $this->childError());

        clearstatcache();
        $config = include $this->configFile;
        $this->assertContains('es', $config['locale']['available_locales'], 'the locale must land after the lock is released');
    }

    public function testLocaleReadDoesNotBlockOnTheLock(): void
    {
        $this->writeConfig();

        $handle = $this->holdConfigLock();
        try {
            // Only the read-modify-write needs the lock — GET must stay responsive.
            [$proc, $pipes] = $this->spawnEndpoint('GET', []);

            $out = $this->pump($proc, $pipes, 'DONE', 10000);
            $this->closeChild($proc, $pipes);
        } finally {
            $this->releaseConfigLock($handle);
        }

        $this->assertStringContainsString('DONE', $out, 'GET must complete while the config lock is held. child: ' . $out . $this->childError());
        $this->assertStringContainsString('"success":true', $out);
    }

    public function testAddLocaleWritesValidConfigWithoutTheLockHeld(): void
    {
        $this->writeConfig();

        [$proc, $pipes] = $this->spawnEndpoint('POST', [
            'action' => 'add',
            'locale' => 'es',
            'name' => 'Spanish',
            '_csrf_token' => 'testtoken',
        ]);

        $out = $this->pump($proc, $pipes, 'DONE', 30000);
        $this->closeChild($proc, $pipes);

        $this->assertStringContainsString('"success":true', $out, 'child output: ' . $out . $this->childError());
        $config = include $this->configFile;
        $this->assertContains('es', $config['locale']['available_locales']);
        $this->assertSame('Spanish', $config['locale']['display_names']['es']);
        $this->assertSame('tester', $config['users'][0]['username'], 'the write must keep the rest of the config');
    }

    /**
     * Scratch config — never the real site/config.php (Decision 0016).
     */
    private function writeConfig(): void
    {
        file_put_contents(
            $this->configFile,
            "<?php\n\nreturn " . var_export([
                'users' => [['username' => 'tester', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()]],
                'locale' => ['available_locales' => ['en'], 'default_locale' => 'en'],
            ], true) . ";\n"
        );
    }

    /**
     * Fork the real endpoint against the scratch config. The child fakes the
     * session, CSRF pool and request globals the endpoint needs — everything
     * past api/bootstrap.php is the production code path.
     *
     * @return array{0: resource, 1: array<int, resource>}
     */
    private function spawnEndpoint(string $method, array $post): array
    {
        file_put_contents(
            $this->dir . '/child.php',
            "<?php\n"
            . "define('SITE_CONFIG_FILE', \$argv[1]);\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = ['username' => 'tester', 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[2];\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/api/locales/index.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_POST = json_decode(\$argv[3], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"DONE\\n\"; });\n"
            . "echo \"STARTED\\n\"; flush();\n"
            . "require \$argv[4] . '/api/locales/index.php';\n"
        );

        $pipes = [];
        $proc = proc_open(
            array_merge(
                ['php', $this->dir . '/child.php', $this->configFile, $method, json_encode($post), dirname(__DIR__, 2)],
            ),
            [1 => ['pipe', 'w'], 2 => ['file', $this->dir . '/child.err', 'w']],
            $pipes
        );
        $this->assertIsArray($pipes);

        return [$proc, $pipes];
    }

    /**
     * Hold the same exclusive lock withSiteConfigLock() takes: <config>.lock.
     */
    private function holdConfigLock()
    {
        $handle = fopen($this->configFile . '.lock', 'c');
        $this->assertNotFalse($handle);
        $this->assertTrue(flock($handle, LOCK_EX));

        return $handle;
    }

    /**
     * @param resource $handle
     */
    private function releaseConfigLock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /**
     * Read the child's stdout until $needle appears or $timeoutMs elapses.
     * The pipes stay open so the caller can keep pumping.
     *
     * @param resource $proc
     * @param array<int, resource> $pipes
     */
    private function pump($proc, array $pipes, string $needle, int $timeoutMs): string
    {
        $out = '';
        $deadline = microtime(true) + $timeoutMs / 1000;

        while (microtime(true) < $deadline) {
            $read = [$pipes[1]];
            $write = null;
            $except = null;
            if (@stream_select($read, $write, $except, 0, 200000) > 0) {
                $chunk = fread($pipes[1], 8192);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $out .= $chunk;
                if (str_contains($out, $needle)) {
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @param resource $proc
     * @param array<int, resource> $pipes
     */
    private function closeChild($proc, array $pipes): void
    {
        fclose($pipes[1]);
        proc_close($proc);
    }

    private function childError(): string
    {
        $err = @file_get_contents($this->dir . '/child.err');

        return $err !== false && $err !== '' ? ' child stderr: ' . trim($err) : '';
    }
}
