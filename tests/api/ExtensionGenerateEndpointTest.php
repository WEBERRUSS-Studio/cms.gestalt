<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * api/extensions/generate.php — the panel door onto the one scaffold
 * generator (v1.3 TASK-11).
 *
 * The sketch placed this at api/plugins/generate.php gated with
 * Auth::requireRole('admin'); the shipped gate grammar is require() +
 * requirePermission('admin') (ExtensionEndpointsAdminGateTest scans the
 * directory and would refuse the sketch's spelling), mutations carry CSRF,
 * and the rate limit sits AFTER auth + CSRF (the C22 order rule that
 * UploadRateLimitOrderTest proved for the upload door — generating a
 * package writes into the document root, so it gets the same budget).
 *
 * Child-process mechanics are ExtensionSettingsEndpointTest's: the child
 * defines BASE_PATH at a scratch instance root (repo mirrored by symlink,
 * extensions/ the one real scratch directory) so the generated package
 * never lands in the repository (decisions 0014/0016).
 */
final class ExtensionGenerateEndpointTest extends TestCase
{
    private string $dir = '';

    private string $extensionsDir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-genep-' . uniqid('', true);
        $this->extensionsDir = $this->dir . '/extensions';
        mkdir($this->extensionsDir, 0777, true);

        $repo = dirname(__DIR__, 2);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'extensions') {
                continue;
            }
            symlink($repo . '/' . $entry, $this->dir . '/' . $entry);
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function spawn(string $method, ?array $body, array $server = []): array
    {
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
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = ['username' => 'tester', 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[1];\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/api/extensions/generate.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/api/extensions/generate.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . $serverLines
            . "\$_POST = json_decode(\$argv[4], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[2] . '/api/extensions/generate.php';\n"
        );

        $cmd = array_map('escapeshellarg', [
            'php', $child, $method, dirname(__DIR__, 2), $this->dir, json_encode($body ?? []),
        ]);
        $out = (string) shell_exec(implode(' ', $cmd) . ' 2>/dev/null');

        if (!preg_match('/\nSTATUS:(\d+)\s*$/', $out, $m)) {
            $this->fail("the child produced no STATUS line: {$out}");
        }
        $json = substr($out, 0, -strlen($m[0]));
        $payload = json_decode($json, true);
        $this->assertIsArray($payload, "the child answered no JSON: {$out}");

        return ['status' => (int) $m[1], 'body' => $payload];
    }

    public function testAGeneratedPackageLandsInTheScratchInstallAndPassesTheGate(): void
    {
        $slug = 'genep-' . substr(md5(uniqid('', true)), 0, 6);
        $response = $this->spawn('POST', [
            'name' => $slug,
            'title' => 'Endpoint Probe',
            'description' => 'Generated through the panel door.',
        ], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success']);

        $manifestPath = $this->extensionsDir . '/' . $slug . '/extension.json';
        $this->assertFileExists($manifestPath, 'the package must land in THIS installation extensions/');
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $verdict = \gestalt\ManifestValidator::validateExtensionManifest($manifest);
        $this->assertTrue($verdict['valid'], implode('; ', $verdict['errors'] ?? []));
    }

    public function testAMissingNameIsRefusedWithFourHundred(): void
    {
        $response = $this->spawn('POST', ['description' => 'x'], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);

        $this->assertSame(400, $response['status']);
        $this->assertFalse($response['body']['success']);
    }

    public function testAnInvalidSlugAnswersFourHundredNotFiveHundred(): void
    {
        // The sketch caught every Throwable as 500; a rejected name is the
        // caller's mistake and must answer as input validation (the CLI
        // door refuses the same way).
        $response = $this->spawn('POST', ['name' => 'Bad_Slug'], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);

        $this->assertSame(400, $response['status']);
        $this->assertFalse($response['body']['success']);
        $this->assertStringContainsString('kebab', (string) ($response['body']['message'] ?? ''));
    }

    public function testAnExistingPackageIsRefusedWithConflictAndNothingIsChanged(): void
    {
        $slug = 'genep-dup-' . substr(md5(uniqid('', true)), 0, 6);
        mkdir($this->extensionsDir . '/' . $slug, 0777, true);
        file_put_contents($this->extensionsDir . '/' . $slug . '/marker.txt', 'keep');

        $response = $this->spawn('POST', ['name' => $slug], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);

        $this->assertSame(409, $response['status']);
        $this->assertFalse($response['body']['success']);
        $this->assertSame('keep', file_get_contents($this->extensionsDir . '/' . $slug . '/marker.txt'));
    }

    public function testAGetIsRefusedWithMethodNotAllowed(): void
    {
        $response = $this->spawn('GET', null, ['HTTP_X_CSRF_TOKEN' => 'testtoken']);
        $this->assertSame(405, $response['status']);
    }

    public function testAMissingCsrfTokenIsRefusedWithFourOneNine(): void
    {
        $response = $this->spawn('POST', ['name' => 'genep-csrf']);
        $this->assertSame(419, $response['status']);
    }

    public function testTheGateOrderPutsRateLimitingAfterAuthAndCsrf(): void
    {
        // C22: an off-site request must not spend an admin's bucket. The
        // source order is the proof that survives transport.
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/api/extensions/generate.php');

        $csrf = strpos($source, 'Csrf::require()');
        $rate = strpos($source, 'RateLimiter::attempt(');
        $this->assertIsInt($csrf, 'the endpoint needs the CSRF gate');
        $this->assertIsInt($rate, 'the endpoint writes code into the install — it needs a rate budget');
        $this->assertLessThan($rate, $csrf, 'rate limiting must not run before auth + CSRF (C22)');
    }
}
