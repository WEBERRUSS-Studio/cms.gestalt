<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\tests\Support\SiteConfigFixture;
use PHPUnit\Framework\TestCase;

/**
 * create:admin — the CLI door to the panel's credential store.
 *
 * The rules are the endpoint's, not re-invented here: the password passes
 * Auth::validatePasswordStrength, the hash is the shipped hash (argon2id,
 * v1.2 TASK-02), and the whole write runs under withSiteConfigLock (the
 * lock that closed the lost-account race in api/users/create.php). Tests
 * run against the scratch site config tests/bootstrap.php builds.
 */
final class CreateAdminCommandTest extends TestCase
{
    use \gestalt\tests\SiteConfigHygiene;

    /** @var resource */
    private $out;
    /** @var resource */
    private $err;

    private static string $prefix = 'cli-admin-test-';

    protected function setUp(): void
    {
        $this->protectSiteConfig();
        // The command classes live next to the entry point (cli/commands/) and
        // load through the same bootstrap the binary uses.
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
        // A clean install (CI worktree) has no site/config.php at all, so the
        // scratch constant can name a file that was never copied — write the
        // fixture explicitly (this is also what makes "nothing was written"
        // assertions meaningful instead of vacuous).
        SiteConfigFixture::write(SITE_CONFIG_FILE, []);
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        // QUALITY-69: the config bytes go back before anything else reads them.
        $this->restoreSiteConfig();
    }

    private function runCli(array $argv): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\CreateAdminCommand());
        $exit = (new Console($commands, $this->out, $this->err))->run($argv);
        rewind($this->out);
        rewind($this->err);
        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    private function users(): array
    {
        $config = require SITE_CONFIG_FILE;
        return $config['users'] ?? [];
    }

    public function testACreatedAdminCarriesTheShippedHashAndRole(): void
    {
        $username = self::$prefix . substr(md5((string) mt_rand()), 0, 8);

        [$exit, $out] = $this->runCli([
            'gestalt', 'create:admin',
            '--user=' . $username,
            '--password=Sustain4ble-Pw',
            '--role=admin',
            '--email=' . $username . '@example.invalid',
        ]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString($username, $out);

        $found = null;
        foreach ($this->users() as $user) {
            if (($user['username'] ?? '') === $username) {
                $found = $user;
            }
        }
        $this->assertIsArray($found, 'the user must be in the site config');
        $this->assertSame('admin', $found['role']);
        $this->assertTrue((bool) ($found['enabled'] ?? false));
        $this->assertStringStartsWith('$argon2id$', $found['password']);
        $this->assertTrue(
            \gestalt\Auth::attempt($username, 'Sustain4ble-Pw'),
            'the created credential must actually authenticate'
        );
    }

    public function testAWeakPasswordIsRefusedAndNothingIsWritten(): void
    {
        $username = self::$prefix . 'weak' . substr(md5((string) mt_rand()), 0, 4);

        [$exit, , $err] = $this->runCli([
            'gestalt', 'create:admin',
            '--user=' . $username,
            '--password=short',
        ]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Password', $err);
        foreach ($this->users() as $user) {
            $this->assertNotSame($username, $user['username'] ?? '');
        }
    }

    public function testAnExistingUsernameIsRefusedNotDuplicated(): void
    {
        $username = self::$prefix . 'dup' . substr(md5((string) mt_rand()), 0, 4);
        $argv = [
            'gestalt', 'create:admin',
            '--user=' . $username,
            '--password=Sustain4ble-Pw',
        ];

        $this->assertSame(0, $this->runCli($argv)[0]);
        [$exit, , $err] = $this->runCli($argv);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('already exists', $err);
    }

    public function testAMissingUsernameFlagIsRefusedInTheNonInteractiveCase(): void
    {
        [$exit, , $err] = $this->runCli(['gestalt', 'create:admin', '--password=Sustain4ble-Pw']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--user', $err);
    }
}
