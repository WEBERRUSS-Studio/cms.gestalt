<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * One error envelope across the gates (API-04, Decision 0092 §1).
 *
 * The measured incoherence: the endpoint envelope is
 * `{success, message, errors, fieldErrors?}` (core/helpers-api.php) while the
 * auth gate's 401 answers `{success, message, redirect}` and the permission,
 * role and resource gates answer `{success, message}` — three shapes where the
 * contract describes one. The decision takes the endpoint envelope as the one
 * shape every gate answers in; the auth gate's `redirect` becomes a NAMED
 * OPTIONAL member of the envelope — present on the auth gate's 401 only, the
 * door an integrator's server-to-server consumer reads to find where the human
 * authenticates. The panel's own 401 behaviour is unchanged (its return-URL
 * navigation is richer than the gate's bare pointer — the Jest pins in
 * apiWireContract.test.js carry that).
 *
 * Child-process mechanics as TokenPanelWireTest: the session is the user the
 * endpoint serves; the scratch BASE_PATH carries the seeded config, so nothing
 * lands in the repository (decisions 0014/0016).
 */
final class GateEnvelopeTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-gate-envelope-' . uniqid('', true);
        mkdir($this->dir . '/content/collections', 0777, true);
        mkdir($this->dir . '/content/trash', 0777, true);
        mkdir($this->dir . '/content/revisions', 0777, true);

        // The repo mirrors into the sandbox by symlink — the child requires
        // the endpoint through the sandbox's own BASE_PATH, and the rate
        // limiter's buckets stay per-sandbox (TokenPanelWireTest's pattern:
        // .cache never symlinks, core mirrors entry by entry without cache).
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
                ['username' => 'admin1', 'password' => $hash, 'role' => 'admin', 'password_changed_at' => time()],
                ['username' => 'editor1', 'password' => $hash, 'role' => 'redakteur', 'password_changed_at' => time()],
            ],
            // The resource block the resource gate pin needs: editor1 is
            // restricted to one collection — naming another is a refusal.
            'resource_permissions' => [
                'users' => ['editor1' => ['collection' => ['legal']]],
            ],
            'cache' => ['enabled' => false],
        ], true) . ';');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testTheAuthGateAnswersTheEnvelopeWithTheRedirectAsNamedOptionalMember(): void
    {
        $response = $this->spawn('GET', 'api/activity/index.php', ['username' => null]);

        $this->assertSame(401, $response['status']);
        $this->assertSame([
            'success' => false,
            'message' => 'Authentication required.',
            'errors' => [],
        ], array_intersect_key($response['body'], array_flip(['success', 'message', 'errors'])),
        'the auth gate answers the envelope: errors present, empty');
        $this->assertArrayHasKey('redirect', $response['body'],
            'the auth gate\'s 401 carries the named optional member');
        $this->assertStringEndsWith('/panel/', $response['body']['redirect']);
    }

    public function testTheRoleGateAnswersTheEnvelope(): void
    {
        $response = $this->spawn('GET', 'api/rate-limit-stats.php', ['username' => 'editor1']);

        $this->assertSame(403, $response['status']);
        $this->assertSame([
            'success' => false,
            'message' => 'Insufficient privileges.',
            'errors' => [],
        ], $response['body']);
    }

    public function testThePermissionGateAnswersTheEnvelope(): void
    {
        $response = $this->spawn('GET', 'api/tokens/index.php', ['username' => 'editor1']);

        $this->assertSame(403, $response['status']);
        $this->assertSame([
            'success' => false,
            'message' => 'Insufficient privileges.',
            'errors' => [],
        ], $response['body']);
    }

    public function testTheResourceGateAnswersTheEnvelope(): void
    {
        $response = $this->spawn(
            'GET',
            'api/collections/show.php?name=news',
            ['username' => 'editor1']
        );

        $this->assertSame(403, $response['status']);
        $this->assertSame([
            'success' => false,
            'message' => 'Access denied. You do not have permission to access this resource.',
            'errors' => [],
        ], $response['body']);
    }

    /**
     * @param array<string,mixed> $session the session user, or ['username' => null] for anonymous
     * @return array{status:int, body:array<string,mixed>}
     */
    private function spawn(string $method, string $endpoint, array $session): array
    {
        $child = $this->dir . '/child.php';
        $sessionLines = $session['username'] === null
            ? ''
            : "\$_SESSION['auth_user'] = " . var_export([
                'username' => $session['username'],
                'role' => $session['username'] === 'admin1' ? 'admin' : 'redakteur',
                'logged_in_at' => time(),
                'last_activity' => time(),
                'password_changed_at' => time(),
            ], true) . ";\n";

        // The query string rides the endpoint argument: REQUEST_URI carries it
        // and $_GET is planted from it, the way the web server hands it over.
        $path = '/' . ltrim($endpoint, '/');
        $queryLines = '';
        if (str_contains($path, '?')) {
            [$path, $query] = explode('?', $path, 2);
            parse_str($query, $params);
            foreach ($params as $key => $value) {
                $queryLines .= "\$_GET[" . var_export($key, true) . '] = ' . var_export($value, true) . ";\n";
            }
        }

        file_put_contents(
            $child,
            "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', \$argv[2]);\n"
            . "define('CONTENT_DIR', \$argv[2] . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('SITE_CONFIG_FILE', \$argv[2] . '/site-config.php');\n"
            . "session_start();\n"
            . "ini_set('error_log', \$argv[2] . '/gate-error.log');\n"
            . $sessionLines
            . $queryLines
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[1];\n"
            . "\$_SERVER['SCRIPT_NAME'] = \$argv[3];\n"
            . "\$_SERVER['REQUEST_URI'] = \$argv[3];\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[2] . \$argv[3];\n"
        );

        $cmd = array_map('escapeshellarg', [
            'php', $child, $method, $this->dir, $path,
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
}