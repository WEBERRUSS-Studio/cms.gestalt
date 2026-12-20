<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The password extension's visitor endpoints at the HTTP seam.
 *
 * The control API keeps its own {ok, error} family, but login/logout are not
 * that family: their HTTP errors must use the house envelope. These child
 * processes run the real bootstrap and endpoint, with only the gate config
 * overridden in the scratch instance. The login 429 leg seeds the endpoint's
 * own bucket while leaving the global bucket available, so it reaches the
 * endpoint's refusal rather than the global one.
 */
final class PasswordEndpointEnvelopeWireTest extends TestCase
{
    private string $dir = '';

    /** @var array<string,mixed> */
    private array $armedConfig;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-password-envelope-' . uniqid('', true);
        mkdir($this->dir . '/content', 0777, true);
        $repo = dirname(__DIR__, 2);
        mkdir($this->dir . '/core', 0777, true);
        foreach (scandir($repo . '/core') ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'cache') {
                continue;
            }
            symlink($repo . '/core/' . $entry, $this->dir . '/core/' . $entry);
        }
        $this->armedConfig = [
            'enabled' => true,
            'password_hash' => password_hash('gate-secret', PASSWORD_DEFAULT),
        ];

        $hash = password_hash('x', PASSWORD_DEFAULT);
        file_put_contents($this->dir . '/site-config.php', '<?php return ' . var_export([
            'site' => ['title' => 'Password wire', 'debug' => false],
            'users' => [
                ['username' => 'admin', 'password' => $hash, 'role' => 'admin', 'password_changed_at' => time()],
            ],
            'cache' => ['enabled' => false],
        ], true) . ';');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * @param array<string,mixed> $body
     * @return array{status:int, body:array<string,mixed>, raw:string}
     */
    private function spawn(string $method, string $endpoint, array $body = []): array
    {
        $repo = dirname(__DIR__, 2);
        $child = $this->dir . '/child.php';
        $config = var_export($this->armedConfig, true);
        $bootstrap = var_export($repo . '/api/bootstrap.php', true);
        $passwordBootstrap = var_export($repo . '/extensions/password/lib/bootstrap.php', true);
        $target = var_export($repo . $endpoint, true);

        file_put_contents(
            $child,
            "<?php\n"
            . "define('BASE_PATH', \$argv[3]);\n"
            . "define('CONTENT_DIR', \$argv[3] . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('SITE_CONFIG_FILE', \$argv[3] . '/site-config.php');\n"
            . "session_start();\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[1];\n"
            . "\$_SERVER['SCRIPT_NAME'] = \$argv[2];\n"
            . "\$_SERVER['REQUEST_URI'] = \$argv[2];\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_SERVER['HTTP_X_CSRF_TOKEN'] = 'testtoken';\n"
            . "\$_POST = json_decode(\$argv[4], true) ?: [];\n"
            . "require {$bootstrap};\n"
            . "require {$passwordBootstrap};\n"
            . "\\PasswordGate\\Gate::useConfigForTests({$config});\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200) . \"\\nHEADERS:\" . json_encode(headers_list()); });\n"
            . "require {$target};\n"
        );

        $cmd = array_map('escapeshellarg', [
            'php', $child, $method, $endpoint, $this->dir, json_encode($body),
        ]);
        $out = (string) shell_exec(implode(' ', $cmd) . ' 2>&1');

        if (!preg_match('/\nSTATUS:(\d+)\s*\nHEADERS:(.*)$/s', $out, $m)) {
            $this->fail("the child produced no response marker: {$out}");
        }
        $raw = substr($out, 0, (int) strpos($out, "\nSTATUS:"));
        $body = json_decode($raw, true);
        $this->assertIsArray($body, "the child answered no JSON: {$out}");

        return ['status' => (int) $m[1], 'body' => $body, 'raw' => $out];
    }

    private function seedExhaustedLoginBucket(): void
    {
        $bucketDir = $this->dir . '/.cache/rate_limits';
        mkdir($bucketDir, 0777, true);
        file_put_contents(
            $bucketDir . '/' . md5('rate:password:login:127.0.0.1') . '.json',
            json_encode(['timestamps' => array_fill(0, 10, time())])
        );
    }

    public function testVisitorNotFoundAnswersTheHouseEnvelope(): void
    {
        foreach (['/extensions/password/login.php', '/extensions/password/logout.php'] as $endpoint) {
            $response = $this->spawn('GET', $endpoint);

            $this->assertSame(404, $response['status'], $response['raw']);
            $this->assertSame(false, $response['body']['success'] ?? null);
            $this->assertArrayHasKey('errors', $response['body'], $endpoint . ' must not use an unnamed error shape');
        }
    }

    public function testExhaustedVisitorLoginBucketAnswersTheHouseEnvelope(): void
    {
        $this->seedExhaustedLoginBucket();
        $response = $this->spawn('POST', '/extensions/password/login.php', ['password' => 'wrong']);

        $this->assertSame(429, $response['status'], $response['raw']);
        $this->assertSame(false, $response['body']['success'] ?? null);
        $this->assertArrayHasKey('errors', $response['body'], 'the endpoint bucket refusal answers the house envelope');
    }
}
