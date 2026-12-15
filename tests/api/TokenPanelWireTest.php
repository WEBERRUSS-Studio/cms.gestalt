<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The token endpoints' panel wire (MCP-06) — create.php and index.php.
 *
 * The panel's token modal has always SENT a user and an expiry date
 * (token.user_hint: "pin this token to a single user"; the date input);
 * the endpoint read neither — it bound every token to the requester and
 * dropped the date. MCP-06 closes the gap the modal already advertised:
 * the chosen user binds the token (validated against the site's accounts —
 * a token for a nonexistent user is dead weight), the exact instant lands
 * as-is, and the admin's token list shows every credential it manages.
 *
 * Child-process mechanics as ExtensionSettingsEndpointTest: the session is
 * the admin the endpoint serves, CSRF via the X-CSRF-Token header, the body
 * travels as $_POST. The scratch BASE_PATH carries the seeded config and the
 * token store, so nothing lands in the repository (decisions 0014/0016).
 */
final class TokenPanelWireTest extends TestCase
{
    private string $dir = '';

    private string $storeFile = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-token-wire-' . uniqid('', true);
        mkdir($this->dir . '/content', 0777, true);
        $repo = dirname(__DIR__, 2);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'content' || $entry === '.cache') {
                // .cache (SEC-02): the rate-limit store lives here — a symlinked
                // .cache shares one bucket between every sandbox in the suite.
                continue;
            }
            if ($entry === 'core') {
                // core/ mirrors entry by entry WITHOUT cache: the rate
                // limiter's window lives under the sandbox's own .cache (SEC-02)
                // — a symlinked core would share the repo's buckets (and the
                // endpoint's own token-create bucket stays on:
                // RATE_LIMITING_DISABLED gates only the bootstrap's global
                // limit). A fresh scratch dir per test isolates the buckets.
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

        // The seeded accounts: the requester (admin session) and one other
        // user the token may be bound to.
        $hash = password_hash('x', PASSWORD_DEFAULT);
        file_put_contents($this->dir . '/site-config.php', '<?php return ' . var_export([
            'site' => ['title' => 'Wire', 'debug' => false],
            'users' => [
                ['username' => 'tester', 'password' => $hash, 'role' => 'admin', 'password_changed_at' => time()],
                ['username' => 'anna', 'password' => $hash, 'role' => 'redakteur', 'password_changed_at' => time()],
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
     * @return array{status:int, body:array<string,mixed>}
     */
    private function spawn(
        string $method,
        string $endpoint,
        ?array $jsonBody,
        array $server = [],
        ?array $session = null
    ): array {
        $session = $session ?? ['username' => 'tester', 'role' => 'admin'];
        $child = $this->dir . '/child.php';
        $serverLines = '';
        foreach ($server as $key => $value) {
            $serverLines .= "\$_SERVER[" . var_export($key, true) . "] = " . var_export($value, true) . ";\n";
        }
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
            . "ini_set('error_log', \$argv[3] . '/wire-error.log');\n"
            . "\$_SESSION['auth_user'] = json_decode(\$argv[5], true)
                + ['logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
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
            'php', $child, $method, $endpoint, $this->dir, json_encode($jsonBody ?? []),
            json_encode($session),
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
        $raw = (string) file_get_contents($this->storeFile);
        $decoded = json_decode($raw, true);

        return $decoded['tokens'] ?? [];
    }

    private const CSRF = ['HTTP_X_CSRF_TOKEN' => 'testtoken'];

    // ── create.php: the chosen user ──────────────────────

    public function testCreateBindsTheTokenToTheChosenUser(): void
    {
        $response = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'anna-agent',
            'permissions' => ['page.view'],
            'user_id' => 'anna',
        ], self::CSRF);

        $this->assertSame(201, $response['status'], json_encode($response['body']));
        $this->assertSame('anna', $response['body']['token']['user_id']);
        $this->assertSame('anna', $this->storedTokens()[$response['body']['token']['id']]['user_id']);
    }

    // ── create.php: the permission list is required (API-04, 0092 §4) ──

    public function testCreateRefusesAMissingPermissionList(): void
    {
        $response = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'no-perms',
        ], self::CSRF);

        $this->assertSame(400, $response['status'], json_encode($response['body']));
        $this->assertStringContainsString('name the permissions', (string) $response['body']['message'],
            'the refusal names the choice — it teaches the explicit grant');
    }

    public function testCreateRefusesAnExplicitlyEmptyPermissionList(): void
    {
        $response = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'empty-perms',
            'permissions' => [],
        ], self::CSRF);

        $this->assertSame(400, $response['status'], json_encode($response['body']));
        $this->assertStringContainsString('name the permissions', (string) $response['body']['message']);
    }

    public function testCreateAcceptsTheExplicitStarGrant(): void
    {
        $response = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'god-token-explicit',
            'permissions' => ['*'],
        ], self::CSRF);

        $this->assertSame(201, $response['status'], json_encode($response['body']));
        $this->assertSame(['*'], $response['body']['token']['permissions'],
            '["*"] is an explicit grant — it works, it is just never silent');
    }

    public function testCreateRefusesAnUnknownUser(): void
    {
        // A token for a nonexistent account is dead weight — the refusal
        // names the user (the admin typos, the flow stops before the store).
        $response = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'ghost-agent',
            'permissions' => ['page.view'],
            'user_id' => 'ghost',
        ], self::CSRF);

        $this->assertSame(400, $response['status'], json_encode($response['body']));
        $this->assertStringContainsString('ghost', $response['body']['message'] ?? '');
        $this->assertSame([], $this->storedTokens(), 'the refused create stored nothing');
    }

    public function testCreateDefaultsToTheRequester(): void
    {
        // No user_id — the wire's own history: the token binds to whoever
        // created it (the endpoint's documented default stays the default).
        $response = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'self-agent',
            'permissions' => ['page.view'],
        ], self::CSRF);

        $this->assertSame(201, $response['status'], json_encode($response['body']));
        $this->assertSame('tester', $response['body']['token']['user_id']);
    }

    // ── create.php: the expiry ───────────────────────────

    public function testCreateHonoursTheExactExpiryInstant(): void
    {
        $at = time() + 3600;
        $response = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'exact-agent',
            'permissions' => ['mcp.read'],
            'user_id' => 'anna',
            'expires_at' => $at,
        ], self::CSRF);

        $this->assertSame(201, $response['status'], json_encode($response['body']));
        $this->assertSame($at, $response['body']['token']['expires_at']);
    }

    public function testCreateStillHonoursTheDayCount(): void
    {
        // The legacy wire shape stays: an API client sending expires_in_days
        // gets the day-count expiry it always got.
        $before = time();
        $response = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'days-agent',
            'permissions' => ['page.view'],
            'expires_in_days' => 30,
        ], self::CSRF);

        $this->assertSame(201, $response['status'], json_encode($response['body']));
        $expiresAt = (int) $response['body']['token']['expires_at'];
        $this->assertGreaterThanOrEqual($before + 30 * 86400, $expiresAt);
        $this->assertLessThanOrEqual(time() + 30 * 86400 + 5, $expiresAt);
    }

    public function testCreateRefusesAnMcpTokenWithoutExpiry(): void
    {
        // The namespace rule (MCP-02) stands at the endpoint: the panel
        // preset makes the refusal unreachable by UI flow — the endpoint
        // keeps answering it to every other client.
        $response = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'scopeless-agent',
            'permissions' => ['mcp.read'],
        ], self::CSRF);

        $this->assertSame(400, $response['status'], json_encode($response['body']));
        $this->assertStringContainsString('finite expiry', $response['body']['message'] ?? '');
    }

    // ── index.php: the admin view ────────────────────────

    public function testTheIndexListsEveryTokenTheAdminManages(): void
    {
        // Criterion 2: the bound user is visible at a glance — the list the
        // management surface answers shows every credential it manages, not
        // only the requester's own.
        $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'anna-agent', 'permissions' => ['page.view'], 'user_id' => 'anna',
        ], self::CSRF);
        $this->spawn('POST', '/api/tokens/create.php', [
            'name' => 'self-agent', 'permissions' => ['page.view'],
        ], self::CSRF);

        $response = $this->spawn('GET', '/api/tokens/index.php', null);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $users = array_column($response['body']['tokens'] ?? [], 'user_id');
        $this->assertContains('anna', $users);
        $this->assertContains('tester', $users);
        // Never hashes: the wire shape is the metadata slice only.
        foreach ($response['body']['tokens'] ?? [] as $token) {
            $this->assertArrayNotHasKey('token', $token);
        }
    }


    // ── SEC-06: the ownership matrix (index / revoke / rotate) ──

    /** @return string the id of a freshly created token bound to 'anna'. */
    private function mintAnnasToken(string $name): string
    {
        $created = $this->spawn('POST', '/api/tokens/create.php', [
            'name' => $name, 'permissions' => ['page.view'], 'user_id' => 'anna',
        ], self::CSRF);
        $this->assertSame(201, $created['status'], json_encode($created['body']));

        return (string) $created['body']['token']['id'];
    }

    public function testTheAdminMayRevokeAForeignToken(): void
    {
        // The incident-response door (SEC-06 position): an admin can cut a
        // compromised foreign credential. Before the fix this answered 404 —
        // the list showed the token, the act refused it.
        $tokenId = $this->mintAnnasToken('anna-ci');

        $response = $this->spawn('POST', '/api/tokens/revoke.php', ['token_id' => $tokenId], self::CSRF);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertArrayNotHasKey($tokenId, $this->storedTokens(), 'the foreign token is gone');

        $audit = (string) @file_get_contents($this->dir . '/wire-error.log');
        $this->assertStringContainsString('[AUDIT] api_token.revoked', $audit);
        $this->assertStringContainsString('actor=tester owner=anna token=' . $tokenId, $audit,
            'the foreign revoke leaves the actor/owner/id trace — never a secret');
    }

    public function testTheAdminCannotRotateAForeignToken(): void
    {
        // Rotate stays owner-only: rotating someone else's token is CREATING
        // one under their name — the admin path is revoke plus a fresh create.
        $tokenId = $this->mintAnnasToken('anna-rotate');

        $response = $this->spawn('POST', '/api/tokens/rotate.php', ['token_id' => $tokenId], self::CSRF);

        $this->assertSame(404, $response['status']);
        $this->assertArrayHasKey($tokenId, $this->storedTokens(), 'the refused rotate kept it alive');
    }

    public function testSessionsWithoutUserManageAnswerTheWholeSurface(): void
    {
        // The ladder (auth-permissions.php, measured): only admin holds
        // user.manage — redakteur and below never reach the list or the acts.
        // This is the fourth matrix cell: the door they DO see is the 403.
        $redakteur = ['username' => 'anna', 'role' => 'redakteur'];

        $list = $this->spawn('GET', '/api/tokens/index.php', null, [], $redakteur);
        $this->assertSame(403, $list['status'], 'no listing for a non-manager');

        $revoke = $this->spawn('POST', '/api/tokens/revoke.php', ['token_id' => 'tok_any'], self::CSRF, $redakteur);
        $this->assertSame(403, $revoke['status'], 'no revoke for a non-manager');
    }
}
