<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * EDT-01 (Decision 0074): the claim doors — `api/entries/claim.php` and
 * `api/pages/claim.php`.
 *
 * The unit matrix (EditClaimsTest) proves the claim rule; this suite proves
 * the DOORS carry the save's gate shape (auth, CSRF, and an answer that
 * carries the live claim list, since heartbeat and banner share one round
 * trip) and that two separate sessions appear to each other — presence is
 * what the door is for. Endpoints run in real child processes (the harness
 * shape of ContentVersionConflictTest); the claim store is pinned to a
 * scratch CACHE_DIR so the child never touches the live cache tree (C14).
 */
final class EditClaimDoorTest extends TestCase
{
    private string $dir = '';

    private string $configFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = TESTS_DIR . '/tmp/edit-claim-door-' . uniqid('', true);
        $this->configFile = $this->dir . '/site-config.php';
        mkdir($this->dir . '/.cache', 0777, true);
        $this->writeConfig();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function testTheEntryDoorRefusesAnAnonymousClaim(): void
    {
        $out = $this->spawn('api/entries/claim.php', [], null);

        $this->assertStringContainsString('"success":false', $out);
        $this->assertStringContainsString('Authentication required', $out);
        $this->assertFileDoesNotExist($this->dir . '/.cache/edit-claims.json', 'the refused door never opens the store');
    }

    public function testTheEntryDoorRefusesAClaimWithoutCsrf(): void
    {
        $out = $this->spawn('api/entries/claim.php', [], 'tester', csrf: false);

        $this->assertStringContainsString('"success":false', $out);
    }

    public function testTwoSessionsClaimingTheSameEntrySeeEachOther(): void
    {
        $first = $this->spawn('api/entries/claim.php', [
            'collection' => 'news', 'entryId' => 'story', 'action' => 'claim',
        ], 'admin');
        $second = $this->spawn('api/entries/claim.php', [
            'collection' => 'news', 'entryId' => 'story', 'action' => 'claim',
        ], 'redakteur');

        $firstBody = $this->jsonBody($first);
        $secondBody = $this->jsonBody($second);
        $this->assertNotNull($firstBody, $first);
        $this->assertTrue($firstBody['success'], $first);

        $users = array_column($secondBody['claims'], 'user');
        $this->assertEqualsCanonicalizing(['admin', 'redakteur'], $users, 'presence, not refusal — 0074 § 1');
        $this->assertSame('redakteur', $secondBody['self'], 'the answer names the caller for the banner');
        $this->assertIsInt($secondBody['ttl']);
    }

    public function testTakeoverThroughTheDoorBreaksTheOtherClaim(): void
    {
        $this->spawn('api/pages/claim.php', ['slug' => 'about', 'action' => 'claim'], 'redakteur');
        $out = $this->spawn('api/pages/claim.php', ['slug' => 'about', 'action' => 'takeover'], 'admin');

        $body = $this->jsonBody($out);
        $this->assertNotNull($body, $out);
        $this->assertSame(['admin'], array_column($body['claims'], 'user'));
    }

    public function testReleaseThroughTheDoorEmptiesTheWindow(): void
    {
        $this->spawn('api/entries/claim.php', ['collection' => 'news', 'entryId' => 'story'], 'admin');
        $out = $this->spawn('api/entries/claim.php', [
            'collection' => 'news', 'entryId' => 'story', 'action' => 'release',
        ], 'admin');

        $body = $this->jsonBody($out);
        $this->assertNotNull($body, $out);
        $this->assertSame([], $body['claims']);
    }

    /** @param array<string,mixed> $post */
    private function spawn(string $endpoint, array $post, ?string $user, bool $csrf = true): string
    {
        if ($csrf) {
            $post = array_merge(['_csrf_token' => 'testtoken'], $post);
        }

        $session = $user === null
            ? ''
            : "\$_SESSION['auth_user'] = ['username' => '{$user}', 'role' => '"
                . ($user === 'admin' ? 'admin' : 'redakteur') . "', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
                . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n";

        file_put_contents(
            $this->dir . '/child.php',
            "<?php\n"
            . "define('SITE_CONFIG_FILE', \$argv[1]);\n"
            . "define('CONTENT_DIR', \$argv[2]);\n"
            . "define('CACHE_DIR', \$argv[6]);\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "session_start();\n"
            . $session
            . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
            . "\$_SERVER['SCRIPT_NAME'] = \$argv[5];\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_POST = json_decode(\$argv[3], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"DONE\\n\"; });\n"
            . "echo \"STARTED\\n\"; flush();\n"
            . "require \$argv[4] . \$argv[5];\n"
        );

        $pipes = [];
        $proc = proc_open(
            ['php', $this->dir . '/child.php', $this->configFile, $this->dir . '/content',
                json_encode($post), dirname(__DIR__, 2), '/' . $endpoint, $this->dir . '/.cache'],
            [1 => ['pipe', 'w'], 2 => ['file', $this->dir . '/child.err', 'w']],
            $pipes
        );
        $this->assertIsArray($pipes);

        $out = '';
        $deadline = microtime(true) + 30;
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
                if (str_contains($out, 'DONE')) {
                    break;
                }
            }
        }
        fclose($pipes[1]);
        proc_close($proc);

        return $out;
    }

    /** @return array<string,mixed>|null */
    private function jsonBody(string $out): ?array
    {
        $json = substr($out, (int) strpos($out, '{'), (int) strripos($out, '}') - (int) strpos($out, '{') + 1);
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function writeConfig(): void
    {
        file_put_contents(
            $this->configFile,
            "<?php\n\nreturn " . var_export([
                'users' => [
                    ['username' => 'admin', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()],
                    ['username' => 'redakteur', 'password' => 'x', 'role' => 'redakteur', 'password_changed_at' => time()],
                ],
                'locale' => ['available_locales' => ['en'], 'default_locale' => 'en'],
                'cache' => ['enabled' => false],
            ], true) . ";\n"
        );
    }
}
