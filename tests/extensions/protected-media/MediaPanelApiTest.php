<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\protectedmedia;

use PHPUnit\Framework\TestCase;

/**
 * extensions/protected-media/api.php — the management valve, gated (MEDIA-08).
 *
 * Child-process mechanics as in WebhookApiEndpointTest: BASE_PATH is pointed
 * at a scratch instance root (symlink mirror) before the bootstrap's guarded
 * define. The one addition the webhooks harness does not need: the endpoint
 * resolves state through the extension's runtime dir, so the child redirects
 * it with the library's test seam (useRuntimeDirForTests) before requiring
 * the endpoint — no write ever lands in the repository (decisions 0014/0016).
 *
 * Gate status, per the ship checklist: this endpoint is NOT public — it
 * requires the session, the admin permission and the CSRF token, and it is
 * not listed in the password gate's public_paths. That is what these pins
 * measure: unauth 401, no-CSRF 4xx, and the honest 200 behind both.
 */
final class MediaPanelApiTest extends TestCase
{
    /** @var string */
    private $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-pm-api-' . uniqid('', true);
        mkdir($this->dir . '/extensions/protected-media/runtime', 0777, true);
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
    private function spawn(string $method, bool $authed, ?array $post, array $server = []): array
    {
        $child = $this->dir . '/child.php';
        $serverLines = '';
        foreach ($server as $key => $value) {
            $serverLines .= "\$_SERVER[" . var_export($key, true) . "] = " . var_export($value, true) . ";\n";
        }
        $authLines = $authed
            ? "\$_SESSION['auth_user'] = ['username' => 'tester', 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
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
            . "\$_SERVER['SCRIPT_NAME'] = '/extensions/protected-media/api.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/extensions/protected-media/api.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . $serverLines
            . "\$_POST = json_decode(\$argv[4], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[2] . '/extensions/protected-media/lib/bootstrap.php';\n"
            . "\ProtectedMedia\TokenService::useRuntimeDirForTests(\$argv[3] . '/extensions/protected-media/runtime');\n"
            . "require \$argv[2] . '/extensions/protected-media/api.php';\n"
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
        $response = $this->spawn('GET', false, null, ['QUERY_STRING' => 'action=state']);
        $this->assertSame(401, $response['status']);

        $write = $this->spawn('POST', false, ['action' => 'save-config'], []);
        $this->assertSame(401, $write['status']);
    }

    public function testAWriteWithoutCsrfIsRefused(): void
    {
        $response = $this->spawn('POST', true, ['action' => 'save-config', 'auth_mode' => 'signed'], []);
        $this->assertGreaterThanOrEqual(400, $response['status']);
        $this->assertLessThan(500, $response['status']);
    }

    public function testStateAnswersConfigAndAudiencesBehindTheGate(): void
    {
        $response = $this->spawn('GET', true, null, ['QUERY_STRING' => 'action=state']);
        $this->assertSame(200, $response['status'], json_encode($response['body']));

        $data = $response['body']['data'] ?? [];
        $config = $data['config'] ?? [];
        $this->assertSame('signed', $config['auth_mode'] ?? '', 'the committed config.json is the floor');
        $this->assertSame(3600, (int) ($config['link_ttl'] ?? 0));
        $this->assertSame([], $data['audiences'] ?? null, 'a fresh install has no audiences');
    }

    public function testSaveConfigRunsThroughTheOneValidator(): void
    {
        // An invalid mode is refused with the validator's errors — the
        // endpoint shapes the POST, the library decides.
        $invalid = $this->spawn('POST', true, ['action' => 'save-config', 'auth_mode' => 'bogus'], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);
        $this->assertSame(422, $invalid['status'], json_encode($invalid['body']));
        $this->assertNotEmpty($invalid['body']['errors'] ?? []);

        // A valid patch saves and the answer carries the merged config.
        $valid = $this->spawn('POST', true, [
            'action' => 'save-config',
            'protected_dirs' => ['protected/studio'],
            'auth_mode' => 'signed',
            'link_ttl' => '7200',
        ], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);
        $this->assertSame(200, $valid['status'], json_encode($valid['body']));
        $config = $valid['body']['data']['config'] ?? [];
        $this->assertSame(['protected/studio'], $config['protected_dirs'] ?? []);
        $this->assertSame(7200, (int) ($config['link_ttl'] ?? 0));

        // The dir gate (MEDIA-05): an entry outside the protected root is
        // refused — the card's placeholder mirrors the validator.
        $outside = $this->spawn('POST', true, ['action' => 'save-config', 'protected_dirs' => ['studio']], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);
        $this->assertSame(422, $outside['status'], json_encode($outside['body']));
    }

    public function testCreateAudienceAnswersTheTokenOnceAndNeverRoundTrips(): void
    {
        $created = $this->spawn('POST', true, ['action' => 'create-audience', 'label' => 'Press kit'], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);
        $this->assertSame(200, $created['status'], json_encode($created['body']));
        $data = $created['body']['data'] ?? [];
        $this->assertNotEmpty($data['id'] ?? '');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string) ($data['token'] ?? ''), 'the token is answered ONCE');

        // The list behind the same gate shows the label — never the token,
        // never a hash (the store keeps Auth::hash of the token only).
        $list = $this->spawn('GET', true, null, ['QUERY_STRING' => 'action=state']);
        $audiences = $list['body']['data']['audiences'] ?? [];
        $this->assertCount(1, $audiences);
        $this->assertSame('Press kit', $audiences[0]['label'] ?? '');
        $this->assertArrayNotHasKey('token', $audiences[0]);
        $this->assertArrayNotHasKey('hash', $audiences[0]);
    }

    public function testRevokeAudienceKillsTheLink(): void
    {
        $created = $this->spawn('POST', true, ['action' => 'create-audience', 'label' => 'Press kit'], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);
        $id = (string) ($created['body']['data']['id'] ?? '');
        $this->assertNotEmpty($id);

        $revoked = $this->spawn('POST', true, ['action' => 'revoke-audience', 'id' => $id], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);
        $this->assertSame(200, $revoked['status'], json_encode($revoked['body']));

        $list = $this->spawn('GET', true, null, ['QUERY_STRING' => 'action=state']);
        $audiences = $list['body']['data']['audiences'] ?? [];
        $this->assertCount(1, $audiences);
        $this->assertTrue((bool) ($audiences[0]['revoked'] ?? false), 'the record stays, revoked');

        // An unknown audience answers 404, not a silent success.
        $unknown = $this->spawn('POST', true, ['action' => 'revoke-audience', 'id' => 'deadbeef'], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);
        $this->assertSame(404, $unknown['status']);
    }

    public function testAnUnknownActionIsRefused(): void
    {
        $response = $this->spawn('POST', true, ['action' => 'teleport'], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);
        $this->assertSame(400, $response['status']);
    }
}