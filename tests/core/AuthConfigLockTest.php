<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * C17 — the auth config writers must take the site config lock.
 *
 * migratePasswordToArgon2id() (login-triggered bcrypt upgrade) and
 * changePassword() used to include site/config.php, mutate the users array and
 * write it back with a bare atomic rename — no lock between read and write.
 * A legacy-bcrypt login and an admin creating a user in the same second
 * started from the same config and the later rename silently discarded the
 * other change.
 *
 * Every other config writer (api/users/*.php, api/site.php) goes through
 * withSiteConfigLock(), which serialises the whole read-modify-write on
 * <config>.lock. These tests prove the two auth writers now do the same: a
 * child process runs the real method while this process holds the lock, and
 * the child must not reach its write until the lock is released.
 */
final class AuthConfigLockTest extends TestCase
{
    private string $dir = '';

    private string $configFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-authlock-' . uniqid('', true);
        mkdir($this->dir, 0755, true);
        $this->configFile = $this->dir . '/config.php';
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function testMigrateWaitsForTheSiteConfigLock(): void
    {
        $hash = password_hash('LegacyPass123', PASSWORD_BCRYPT, ['cost' => 10]);
        $this->writeConfig([['username' => 'legacy', 'password' => $hash, 'role' => 'admin']]);

        file_put_contents(
            $this->dir . '/child.php',
            "<?php\n"
            . "define('SITE_CONFIG_FILE', \$argv[1]);\n"
            . "require \$argv[2] . '/core/autoloader.php';\n"
            . "require \$argv[2] . '/core/helpers.php';\n"
            . "echo \"STARTED\n\"; flush();\n"
            . "\$ok = \gestalt\Auth::migratePasswordToArgon2id(\$argv[3], \$argv[4]);\n"
            . "echo \$ok ? \"DONE:migrated\n\" : \"DONE:nomigrate\n\"; flush();\n"
        );

        $handle = $this->holdConfigLock();
        [$proc, $pipes] = $this->spawn('php', [
            $this->dir . '/child.php',
            $this->configFile,
            dirname(dirname(__DIR__)),
            'legacy',
            'LegacyPass123',
        ]);

        $out = $this->pump($proc, $pipes, 'STARTED', 15000);
        // Settle window: give an unblocked child (pre-C17) time to finish, so
        // the DONE check below is a statement about the lock, not about speed.
        $out .= $this->pump($proc, $pipes, "\0", 1000);
        try {
            $this->assertStringContainsString('STARTED', $out, 'child process must have started. ' . $this->childError());
            $this->assertStringNotContainsString(
                'DONE',
                $out,
                'migratePasswordToArgon2id must block while the site config lock is held (C17)'
            );
        } finally {
            $this->releaseConfigLock($handle);
        }

        $out .= $this->pump($proc, $pipes, 'DONE', 30000);
        $this->closeChild($proc, $pipes);
        $this->assertStringContainsString('DONE:migrated', $out, 'child output: ' . $out . $this->childError());

        $config = include $this->configFile;
        $this->assertStringStartsWith('$argon2id$', $config['users'][0]['password']);
    }

    public function testChangePasswordWaitsForTheSiteConfigLock(): void
    {
        $hash = password_hash('OldPass123', PASSWORD_ARGON2ID);
        $this->writeConfig([['username' => 'changer', 'password' => $hash, 'role' => 'admin']]);

        file_put_contents(
            $this->dir . '/child.php',
            "<?php\n"
            . "define('SITE_CONFIG_FILE', \$argv[1]);\n"
            . "require \$argv[2] . '/core/autoloader.php';\n"
            . "require \$argv[2] . '/core/helpers.php';\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = ['username' => \$argv[3], 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time()];\n"
            . "echo \"STARTED\n\"; flush();\n"
            . "\$result = \gestalt\Auth::changePassword(\$argv[4], \$argv[5]);\n"
            . "echo \$result['success'] ? \"DONE:changed\n\" : \"DONE:failed\n\"; flush();\n"
        );

        $handle = $this->holdConfigLock();
        [$proc, $pipes] = $this->spawn('php', [
            $this->dir . '/child.php',
            $this->configFile,
            dirname(dirname(__DIR__)),
            'changer',
            'OldPass123',
            'NewPass123',
        ]);

        $out = $this->pump($proc, $pipes, 'STARTED', 15000);
        // Settle window: give an unblocked child (pre-C17) time to finish, so
        // the DONE check below is a statement about the lock, not about speed.
        $out .= $this->pump($proc, $pipes, "\0", 1000);
        try {
            $this->assertStringContainsString('STARTED', $out, 'child process must have started. ' . $this->childError());
            $this->assertStringNotContainsString(
                'DONE',
                $out,
                'changePassword must block while the site config lock is held (C17)'
            );
        } finally {
            $this->releaseConfigLock($handle);
        }

        $out .= $this->pump($proc, $pipes, 'DONE', 30000);
        $this->closeChild($proc, $pipes);
        $this->assertStringContainsString('DONE:changed', $out, 'child output: ' . $out . $this->childError());

        $config = include $this->configFile;
        $this->assertTrue(password_verify('NewPass123', $config['users'][0]['password']));
    }

    /**
     * Write a scratch config next to the temp dir — never the real
     * site/config.php (Decision 0016).
     */
    private function writeConfig(array $users): void
    {
        file_put_contents(
            $this->configFile,
            "<?php\n\nreturn ['users' => " . var_export($users, true) . "];\n"
        );
    }

    /**
     * Hold the same exclusive lock withSiteConfigLock() takes: <config>.lock.
     *
     * @return resource the held lock file handle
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
     * @return array{0: resource, 1: array<int, resource>}
     */
    private function spawn(string $bin, array $args): array
    {
        $pipes = [];
        $proc = proc_open(
            array_merge([$bin], $args),
            [1 => ['pipe', 'w'], 2 => ['file', $this->dir . '/child.err', 'w']],
            $pipes
        );
        $this->assertIsArray($pipes);

        return [$proc, $pipes];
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
