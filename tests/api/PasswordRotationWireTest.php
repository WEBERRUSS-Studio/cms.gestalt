<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The rotation wire (SEC-07, Decision 0069): both password-rotation doors —
 * self-change (api/users/change-password.php) and admin reset
 * (api/users/update.php) — must kill the user's stale credentials: API
 * tokens are REMOVED from the store and named in the answer (D3), the
 * update path stamps password_changed_at (D4, measured missing), and a
 * session carrying an old stamp answers 401 at any endpoint (D1).
 *
 * Child-process mechanics as TokenPanelWireTest: injected session, CSRF via
 * header, $_POST body. The seed config stamps both users with a FIXED
 * constant (SEED_TS) so the session side of the compare is deterministic —
 * a drifting time() here would compare two clock reads, not the rule.
 */
final class PasswordRotationWireTest extends TestCase
{
    /** Recent-but-fixed: old enough to differ by 500 s, fresh enough to dodge PASSWORD_MAX_AGE. */
    private int $seedTs;

    private string $dir = '';

    private string $storeFile = '';

    protected function setUp(): void
    {
        $this->seedTs = time() - 100;
        $this->dir = sys_get_temp_dir() . '/gestalt-rotation-wire-' . uniqid('', true);
        mkdir($this->dir . '/content', 0777, true);
        $repo = dirname(__DIR__, 2);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'content' || $entry === '.cache') {
                continue;
            }
            if ($entry === 'core') {
                mkdir($this->dir . '/core', 0777, true);
                foreach (scandir($repo . '/core') ?: [] as $coreEntry) {
                    if ($coreEntry === '.' || $coreEntry === '..' || $coreEntry === 'cache') {
                        continue;
                    }
                    symlink($repo . '/core/' . $coreEntry, $this->dir . '/core/' . $coreEntry);
                }
                continue;
            }
            symlink($repo . '/' . $entry, $this->dir . '/' . $entry);
        }

        $hash = password_hash('x', PASSWORD_DEFAULT);
        file_put_contents($this->dir . '/site-config.php', '<?php return ' . var_export([
            'site' => ['title' => 'Wire', 'debug' => false],
            'users' => [
                ['username' => 'tester', 'password' => $hash, 'role' => 'admin', 'password_changed_at' => $this->seedTs],
                ['username' => 'anna', 'password' => $hash, 'role' => 'redakteur', 'password_changed_at' => $this->seedTs],
            ],
            'cache' => ['enabled' => false],
        ], true) . ';');

        $this->storeFile = $this->dir . '/content/api_tokens.json';
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * @param array<string,mixed>|null $jsonBody
     * @param array<string,string> $server
     * @param array<string,mixed>|null $session
     * @return array{status:int, body:array<string,mixed>}
     */
    private function spawn(string $method, string $endpoint, ?array $jsonBody, array $server = [], ?array $session = null): array
    {
        $session = $session ?? ['username' => 'tester', 'role' => 'admin', 'password_changed_at' => $this->seedTs];
        $serverLines = '';
        foreach ($server as $key => $value) {
            $serverLines .= "\$_SERVER[" . var_export($key, true) . "] = " . var_export($value, true) . ";\n";
        }
        $child = $this->dir . '/child.php';
        file_put_contents(
            $child,
            "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', \$argv[3]);\n"
            . "define('CONTENT_DIR', \$argv[3] . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('SITE_CONFIG_FILE', \$argv[3] . '/site-config.php');\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = json_decode(\$argv[5], true)\n"
            . "    + ['logged_in_at' => time(), 'last_activity' => time()];\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[1];\n"
            . "\$_SERVER['SCRIPT_NAME'] = \$argv[2];\n"
            . "\$_SERVER['REQUEST_URI'] = \$argv[2];\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . $serverLines
            . "\$_POST = json_decode(\$argv[4], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[3] . \$argv[2];\n"
        );

        $cmd = array_map('escapeshellarg', [
            'php', $child, $method, $endpoint, $this->dir, json_encode($jsonBody ?? []), json_encode($session),
        ]);
        $out = (string) shell_exec(implode(' ', $cmd) . ' 2>/dev/null');

        if (!preg_match('/\nSTATUS:(\d+)\s*$/', $out, $m)) {
            $this->fail("the child produced no STATUS line: {$out}");
        }
        $json = substr($out, 0, -strlen($m[0]));
        $body = json_decode($json, true);
        $this->assertIsArray($body, "the child answered no JSON: {$out}");

        return ['status' => (int) $m[1], 'body' => $body];
    }

    /** @return array<string, array<string, mixed>> the stored records */
    private function storedTokens(): array
    {
        if (!is_file($this->storeFile)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($this->storeFile), true);

        return $decoded['tokens'] ?? [];
    }

    private const CSRF = ['HTTP_X_CSRF_TOKEN' => 'testtoken'];

    private function mintToken(string $name, string $user): void
    {
        $created = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => $name, 'permissions' => ['page.view'], 'user_id' => $user,
        ], self::CSRF);
        $this->assertSame(201, $created['status'], json_encode($created['body']));
    }

    public function testSelfRotationDropsTheUsersTokensAndNamesThem(): void
    {
        // D3: rotation is incident response — the answer must name what died.
        $this->mintToken('ci-deploy', 'tester');
        $this->mintToken('agent', 'tester');

        $response = $this->spawn('POST', '/api/users/change-password.php', [
            'currentPassword' => 'x',
            'newPassword' => 'Rotated1Strong',
            'confirmPassword' => 'Rotated1Strong',
        ], self::CSRF);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertSame([], $this->storedTokens(), 'the user\'s tokens are gone from the store');
        $names = $response['body']['tokens_revoked'] ?? [];
        sort($names);
        $this->assertSame(['agent', 'ci-deploy'], $names, 'the answer names the dropped tokens');
    }

    public function testAdminResetStampsTheTargetAndDropsTheTargetsTokens(): void
    {
        // D4 measured before the fix: update.php wrote a hash WITHOUT the
        // password_changed_at stamp — the reset was invisible to any compare.
        $this->mintToken('anna-agent', 'anna');

        $response = $this->spawn('POST', '/api/users/update.php', [
            'username' => 'anna', 'password' => 'Reset1Strong',
        ], self::CSRF);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertSame(['anna-agent'], $response['body']['tokens_revoked'] ?? []);
        $this->assertSame([], $this->storedTokens());

        $config = include $this->dir . '/site-config.php';
        $anna = null;
        foreach ($config['users'] as $u) {
            if (($u['username'] ?? '') === 'anna') {
                $anna = $u;
            }
        }
        $this->assertNotSame($this->seedTs, $anna['password_changed_at'] ?? $this->seedTs,
            'the reset must stamp the target — the session compare reads this');
    }

    public function testASessionWithAnOldStampAnswersFourZeroOne(): void
    {
        // D1 at the wire: the second browser — session carrying the pre-reset
        // stamp — dies at the door of any authenticated endpoint.
        $stale = ['username' => 'tester', 'role' => 'admin', 'password_changed_at' => $this->seedTs - 500];

        $response = $this->spawn('GET', '/api/tokens/index.php', null, [], $stale);

        $this->assertSame(401, $response['status'], json_encode($response['body']));
    }

    public function testAFreshSessionSurvivesItsOwnRotation(): void
    {
        // The actor's session is updated by their own change (it already is),
        // never killed by it — pin across the new compare.
        $this->spawn('POST', '/api/users/change-password.php', [
            'currentPassword' => 'x',
            'newPassword' => 'Rotated1Strong',
            'confirmPassword' => 'Rotated1Strong',
        ], self::CSRF);

        // changePassword re-hashed the config; a session minted with the NEW
        // stamp stays alive. Read the new stamp and replay as a session.
        $config = include $this->dir . '/site-config.php';
        $stamp = null;
        foreach ($config['users'] as $u) {
            if (($u['username'] ?? '') === 'tester') {
                $stamp = $u['password_changed_at'] ?? null;
            }
        }
        $this->assertNotNull($stamp);

        $response = $this->spawn('GET', '/api/tokens/index.php', null, [], [
            'username' => 'tester', 'role' => 'admin', 'password_changed_at' => $stamp,
        ]);
        $this->assertSame(200, $response['status']);
    }
}
