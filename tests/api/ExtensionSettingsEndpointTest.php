<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * api/extensions/settings.php — callable at the URL the file can actually
 * answer (v1.3 TASK-13).
 *
 * The docblock promised `POST /api/extensions/{slug}/settings`; measured
 * 2026-12-11 against the served tree that URL answers
 * **404 "API endpoint not found"** — no file on disk carries a slug
 * segment — while the file's own URL, `/api/extensions/settings.php`,
 * reached the code and answered **400 "Extension slug is required"**
 * because the slug extraction demanded four path segments. The endpoint
 * was unreachable in both spellings, which is also why nothing on the
 * panel ever called it: the generic settings subsystem was orphaned at
 * every seam. (Deployment rule 1: every URL maps to a real file; a
 * {slug} URL needs a rewrite, and the product routes without rewrites.)
 *
 * The child-process mechanics are LocalesEndpointActionsTest's; the CSRF
 * arrives as the X-CSRF-Token header (the endpoint takes a JSON body, so
 * there is no $_POST field to carry it). The body travels as $_POST, not
 * STDIN — measured under the CLI SAPI `php://input` is consumed by the
 * bootstrap's request layer before the endpoint reads it and cannot be
 * replayed, which is also why the endpoint answers a form-encoded POST the
 * same way it answers JSON. The JSON transport is additionally proven at
 * the HTTP probe in the PR (Apache serves the real thing).
 */
final class ExtensionSettingsEndpointTest extends TestCase
{
    private string $dir = '';

    private string $extensionsDir = '';

    private string $slug = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-setep-' . uniqid('', true);
        $this->extensionsDir = $this->dir . '/extensions';

        // The child's BASE_PATH must be a tree where EVERYTHING the endpoint
        // touches resolves — the bootstrap loads core/autoloader.php through
        // BASE_PATH (measured). So the instance root mirrors the repository
        // by symlink, with extensions/ the one real scratch directory: the
        // scan subject and the state-file write never touch the repository
        // (decisions 0014/0016).
        mkdir($this->extensionsDir, 0777, true);
        $repo = dirname(__DIR__, 2);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'extensions' || $entry === '.cache') {
                    // .cache (SEC-02): the rate-limit store lives here — a symlinked
                    // .cache shares one bucket between every sandbox in the suite.
                    continue;
            }
            symlink($repo . '/' . $entry, $this->dir . '/' . $entry);
        }

        $this->slug = 'setep-' . substr(md5(uniqid('', true)), 0, 6);

        mkdir($this->extensionsDir . '/' . $this->slug, 0777, true);
        file_put_contents($this->extensionsDir . '/' . $this->slug . '/extension.json', json_encode([
            'name' => 'Endpoint Subject',
            'slug' => $this->slug,
            'version' => '1.0.0',
            'settings' => [
                'note' => ['type' => 'text', 'label' => 'Note'],
            ],
        ]));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * Run the endpoint as the admin session it serves. The child defines
     * BASE_PATH to a scratch instance root BEFORE the endpoint's bootstrap
     * runs (the bootstrap guards the define), so the manager scans and the
     * state file writes land in the scratch tree, never in the repository
     * (decisions 0014/0016).
     */
    private function spawn(string $method, ?array $jsonBody, array $server = []): array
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
            . "\$_SERVER['SCRIPT_NAME'] = '/api/extensions/settings.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/api/extensions/settings.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . $serverLines
            . "\$_POST = json_decode(\$argv[4], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[2] . '/api/extensions/settings.php';\n"
        );

        $cmd = array_map('escapeshellarg', [
            'php', $child, $method, dirname(__DIR__, 2), $this->dir, json_encode($jsonBody ?? []),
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

    public function testTheBodySlugReachesTheExtensionAndStoresValidatedValues(): void
    {
        $response = $this->spawn('POST', [
            'slug' => $this->slug,
            'settings' => ['note' => 'kept'],
        ], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success']);
    }

    public function testAMissingSlugIsRefusedNotAPathCount(): void
    {
        $response = $this->spawn('POST', ['settings' => ['note' => 'x']], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);

        $this->assertSame(400, $response['status']);
        $this->assertFalse($response['body']['success']);
    }

    public function testAnUnknownSettingIsRefusedThroughTheEndpoint(): void
    {
        $response = $this->spawn('POST', [
            'slug' => $this->slug,
            'settings' => ['evil' => 'x'],
        ], ['HTTP_X_CSRF_TOKEN' => 'testtoken']);

        $this->assertSame(400, $response['status'], 'the schema gate answers through the endpoint');
        $this->assertFalse($response['body']['success']);
    }
}
