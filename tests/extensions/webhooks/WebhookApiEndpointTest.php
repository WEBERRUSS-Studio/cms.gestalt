<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\webhooks;

use PHPUnit\Framework\TestCase;

/**
 * extensions/webhooks/api.php — the management valve, gated (v1.3 TASK-07).
 *
 * Child-process mechanics as in ExtensionSettingsEndpointTest: BASE_PATH is
 * pointed at a scratch instance root (symlink mirror) before the bootstrap's
 * guarded define, so the state file is written in the scratch tree, never in
 * the repository (decisions 0014/0016) — the file lives under
 * extensions/webhooks/runtime/ and BASE_PATH is what the Store resolves
 * against.
 *
 * Gate status, per the ship checklist: this endpoint is NOT public — it
 * requires the session and the CSRF token, and it is not listed in the
 * password gate's public_paths. That is what these pins measure: unauth 401,
 * no-CSRF 4xx, and the honest 200 with a real record behind both.
 */
final class WebhookApiEndpointTest extends TestCase
{
    /** @var string */
    private $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-wh-api-' . uniqid('', true);
        mkdir($this->dir . '/extensions', 0777, true);
        $repo = dirname(__DIR__, 3);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'extensions' || $entry === '.cache') {
                    // .cache (SEC-02): the rate-limit store lives here — a symlinked
                    // .cache shares one bucket between every sandbox in the suite.
                    continue;
            }
            symlink($repo . '/' . $entry, $this->dir . '/' . $entry);
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * @param array<string,string> $server extra $_SERVER lines
     * @return array{status:int, body: mixed}
     */
    private function spawn(string $method, bool $authed, ?array $post, array $server = [], string $role = 'admin'): array
    {
        $child = $this->dir . '/child.php';
        $serverLines = '';
        foreach ($server as $key => $value) {
            $serverLines .= "\$_SERVER[" . var_export($key, true) . "] = " . var_export($value, true) . ";\n";
        }
        $authLines = $authed
            ? "\$_SESSION['auth_user'] = ['username' => 'tester', 'role' => '" . $role . "', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
              . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            : '';
        file_put_contents(
            $child,
            "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', \$argv[3]);\n"
            . "session_start();\n"
            . $authLines
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[1];\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/extensions/webhooks/api.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/extensions/webhooks/api.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . $serverLines
            . "\$_POST = json_decode(\$argv[4], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            // SEC-11 / Decision 0090 §2: hostnames resolve-then-check — the
            // child injects the resolver seam BEFORE the endpoint loads (its
            // require_once then dedupes), so the suite never opens a socket.
            . "require \$argv[2] . '/extensions/webhooks/lib/bootstrap.php';\n"
            . "\Webhooks\UrlGuard::useResolverForTests(static fn(string \$host): array => ['93.184.216.34']);\n"
            . "require \$argv[2] . '/extensions/webhooks/api.php';\n"
        );

        $cmd = array_map('escapeshellarg', [
            'php', $child, $method, dirname(__DIR__, 3), $this->dir, json_encode($post ?? []),
        ]);
        $out = (string) shell_exec(implode(' ', $cmd) . ' 2>/dev/null');

        if (!preg_match('/\nSTATUS:(\d+)\s*$/', $out, $m)) {
            $this->fail("the child produced no STATUS line: {$out}");
        }
        return ['status' => (int) $m[1], 'body' => json_decode(substr($out, 0, -strlen($m[0])), true)];
    }

    public function testAnAnonymousRequestIsRefused(): void
    {
        $response = $this->spawn('GET', false, null, ['QUERY_STRING' => 'action=list']);
        $this->assertSame(401, $response['status']);
    }

    public function testAWriteWithoutCsrfIsRefused(): void
    {
        $response = $this->spawn('POST', true, [
            'action' => 'create',
            'url' => 'https://example.com/hook',
            'event' => 'entry.updated',
        ]);

        $this->assertGreaterThanOrEqual(400, $response['status']);
        $this->assertLessThan(500, $response['status']);
    }

    public function testAnAuthenticatedCreateStoresAndAnswersTheSecretOnce(): void
    {
        $response = $this->spawn('POST', true, [
            'action' => 'create',
            'url' => 'https://example.com/hook',
            'event' => 'entry.updated',
        ], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertNotEmpty($response['body']['webhook']['id'] ?? '');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) ($response['body']['webhook']['secret'] ?? ''));

        // and the list behind the same gate shows it without the secret
        $list = $this->spawn('GET', true, null, [
            'QUERY_STRING' => 'action=list',
            'HTTP_X_CSRF_TOKEN' => 'testtoken',
        ]);
        $this->assertSame(200, $list['status']);
        $this->assertCount(1, $list['body']['webhooks'] ?? []);
        $this->assertArrayNotHasKey('secret', $list['body']['webhooks'][0]);
    }

    /**
     * SEC-11 / Decision 0090 §3: the wiring door moved from `file.edit` to
     * `admin` — destination wiring is operator work. A redakteur (who held
     * file.edit) is refused at both the write and the read door.
     */
    public function testTheWiringDoorIsAdminOnly(): void
    {
        $write = $this->spawn('POST', true, [
            'action' => 'create',
            'url' => 'https://example.com/hook',
            'event' => 'entry.updated',
        ], ['HTTP_X_CSRF_TOKEN' => 'testtoken'], role: 'redakteur');
        $this->assertSame(403, $write['status'], json_encode($write['body']));

        $list = $this->spawn('GET', true, null, [
            'QUERY_STRING' => 'action=list',
            'HTTP_X_CSRF_TOKEN' => 'testtoken',
        ], role: 'redakteur');
        $this->assertSame(403, $list['status']);
    }
}
