<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * api/blueprints/docs.php — the docs stay a GET, the gate stays the
 * blueprint gate (v1.3 TASK-15).
 *
 * The row asked for an "API endpoint for docs generation". Generation here
 * means RENDERING (the markdown is produced from the live blueprint on
 * read) — the endpoint is deliberately NOT a write door: it does not drop
 * a file into the install the way the sketch's save() would have. The CLI
 * is the door that writes, explicitly, via --out.
 *
 * Gate: the same collection.edit permission the blueprint list uses; a GET
 * needs no CSRF. Child-process mechanics are ExtensionSettingsEndpointTest's.
 */
final class BlueprintDocsEndpointTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-docsep-' . uniqid('', true);
        mkdir($this->dir, 0777, true);

        $repo = dirname(__DIR__, 2);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.cache') {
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

    private function spawn(string $method): array
    {
        $child = $this->dir . '/child.php';
        file_put_contents(
            $child,
            "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', \$argv[3]);\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = ['username' => 'tester', 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[1];\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/api/blueprints/docs.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/api/blueprints/docs.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[2] . '/api/blueprints/docs.php';\n"
        );

        $cmd = array_map('escapeshellarg', ['php', $child, $method, dirname(__DIR__, 2), $this->dir]);
        $out = (string) shell_exec(implode(' ', $cmd) . ' 2>/dev/null');

        if (!preg_match('/\nSTATUS:(\d+)\s*$/', $out, $m)) {
            $this->fail("the child produced no STATUS line: {$out}");
        }
        $body = json_decode(substr($out, 0, -strlen($m[0])), true);
        $this->assertIsArray($body, "the child answered no JSON: {$out}");

        return ['status' => (int) $m[1], 'body' => $body];
    }

    public function testTheMarkdownArrivesThroughTheBlueprintGate(): void
    {
        $response = $this->spawn('GET');

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success']);
        $markdown = (string) ($response['body']['data']['markdown'] ?? '');
        $this->assertStringContainsString('# ', $markdown);
        // The shipped default content is in the read tree: the shipped
        // collection proves the renderer rode the real blueprints.
        $this->assertStringContainsString('## Journal', $markdown);
    }

    public function testAPostIsRefusedTheDocsAreNotAWriteDoor(): void
    {
        $response = $this->spawn('POST');
        $this->assertSame(405, $response['status']);
    }
}
