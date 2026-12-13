<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The managed gate fires at the endpoints (Decision 0060, MGD-03).
 *
 * The coverage rule (ApiGateCoverageTest rule 4) pins that the ten operator
 * surfaces CARRY the check; this file proves the check FIRES: an
 * authenticated admin — the mode is not a role — gets the 403 of the one
 * response path, while the read endpoints answer as before. The flag-off
 * side is the suite's default state (the scratch SITE_MANAGED_FILE is
 * absent in every test), so the existing endpoint suite is the flag-off
 * regression record; the last test here pins the distinction directly.
 */
final class ManagedGateEndpointsTest extends TestCase
{
    private string $dir = '';
    private string $configFile = '';
    private string $flagFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-managedgate-' . uniqid('', true);
        mkdir($this->dir, 0755, true);
        $this->configFile = $this->dir . '/site/config.php';
        $this->flagFile = $this->dir . '/site/managed.php';
        mkdir(dirname($this->configFile), 0755, true);
        $this->writeConfig();
        $this->writeFixtures();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    /**
     * The pinned operator surface (MANAGED_GATED in ApiGateCoverageTest):
     * structure writes and update mutations — refused for admin too.
     * The page-blueprint write carries the slug its own preamble demands
     * before the GET/POST split — the gate sits after that split (E4).
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, string>}>
     */
    public static function gatedEndpoints(): array
    {
        return [
            'page blueprint write' => ['api/pages/blueprint.php', 'POST', ['slug' => 'home']],
            'collection blueprint write' => ['api/blueprints/update.php', 'POST', []],
            'collection create' => ['api/collections/create.php', 'POST', []],
            'collection delete' => ['api/collections/delete.php', 'POST', []],
            'collection duplicate' => ['api/collections/duplicate.php', 'POST', []],
            'collection update' => ['api/collections/update.php', 'POST', []],
            'update apply' => ['api/update/apply.php', 'POST', []],
            'update schedule' => ['api/update/schedule.php', 'POST', []],
            'update rollback' => ['api/update/rollback.php', 'POST', []],
            'update download' => ['api/update/download.php', 'POST', []],
        ];
    }

    /** @param array<string, string> $post */
    #[DataProvider('gatedEndpoints')]
    public function testTheGateRefusesAdminWithTheManagedMessage(string $endpoint, string $method, array $post): void
    {
        $this->seedFlagOn();
        $response = $this->spawn($endpoint, $method, [], $post);

        $message = (string) ($response['body']['message'] ?? '');
        $this->assertSame(403, $response['status'], "{$endpoint} did not refuse with 403: {$message}");
        // The one response path (Decision 0052): no new wire fields.
        $this->assertSame(['success', 'message', 'errors'], array_keys($response['body']));
        $this->assertFalse($response['body']['success']);
        $this->assertStringContainsString('managed mode', (string) $response['body']['message']);
    }

    public function testThePageBlueprintReadKeepsAnsweringWithTheFlagOn(): void
    {
        // E4: the promise is about CHANGING structure, not about hiding it —
        // the GET branch answers 200 with fields + formSchema.
        $this->seedFlagOn();
        $response = $this->spawn('api/pages/blueprint.php', 'GET', ['slug' => 'home']);

        $this->assertSame(200, $response['status'], (string) ($response['body']['message'] ?? ''));
        $this->assertTrue($response['body']['success']);
        $this->assertSame('home', $response['body']['data']['slug']);
        $this->assertArrayHasKey('fields', $response['body']['data']);
        $this->assertArrayHasKey('formSchema', $response['body']['data']);
    }

    public function testAStructureReadIsNotManagedGated(): void
    {
        $this->seedFlagOn();
        $response = $this->spawn('api/blueprints/index.php', 'GET');

        $this->assertNotSame(403, $response['status'], 'a structure read was refused — E4 is about acts, not views');
        $this->assertStringNotContainsString(
            'managed mode',
            (string) ($response['body']['message'] ?? ''),
            'the read answered with the managed refusal'
        );
    }

    public function testWithTheFlagOffTheEndpointsBehaveAsBefore(): void
    {
        // No flag file — the suite's default state. The read answers, and a
        // mutating endpoint reaches ITS OWN gate (CSRF here), not the managed
        // one: the message distinction is the proof.
        $response = $this->spawn('api/pages/blueprint.php', 'GET', ['slug' => 'home']);
        $this->assertSame(200, $response['status']);

        $response = $this->spawn('api/collections/create.php', 'POST');
        $this->assertStringNotContainsString(
            'managed mode',
            (string) ($response['body']['message'] ?? ''),
            'the flag is off — the managed refusal must not appear'
        );
    }

    // ==================================================================
    // Harness (the ContentBundleEndpointsTest spawn pattern)
    // ==================================================================

    private function seedFlagOn(): void
    {
        file_put_contents($this->flagFile, "<?php return true;\n");
    }

    private function writeConfig(): void
    {
        file_put_contents(
            $this->configFile,
            "<?php\n\nreturn " . var_export([
                'users' => [
                    ['username' => 'tester', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()],
                ],
                'locale' => [
                    'available_locales' => ['en', 'de'],
                    'default_locale' => 'en',
                    'display_names' => ['en' => 'English', 'de' => 'German'],
                ],
                'cache' => ['enabled' => false],
            ], true) . ";\n"
        );
    }

    /** One page with a blueprint — the read test's fixture. */
    private function writeFixtures(): void
    {
        $content = $this->dir . '/content';
        $this->write($content . '/01.home/index.md', "---\ntitle: Home\n---\n\nHome.\n");
        $this->write($content . '/01.home/_fields.yml', implode("\n", [
            'fields:',
            '  title:',
            '    type: text',
            '    label: Title',
            '    required: true',
            '  body:',
            '    type: markdown',
            '    label: Body',
            '',
        ]));
    }

    private function write(string $path, string $contents): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($path, $contents);
    }

    /**
     * @param array<string, string> $get
     * @param array<string, string> $post
     * @return array{status: int, body: array<string, mixed>}
     */
    private function spawn(
        string $endpoint,
        string $method,
        array $get = [],
        array $post = []
    ): array {
        $child = $this->dir . '/child.php';
        $repo = dirname(__DIR__, 2);

        $code = "<?php\n"
            . "define('SITE_CONFIG_FILE', " . var_export($this->configFile, true) . ");\n"
            . "define('SITE_MANAGED_FILE', " . var_export($this->flagFile, true) . ");\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "\$scratch = " . var_export($this->dir, true) . ";\n"
            . "define('CONTENT_DIR', \$scratch . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('MEDIA_DIR', \$scratch . '/media');\n"
            . "define('SITE_DIR', \$scratch . '/site');\n"
            . "define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');\n"
            . "define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = " . var_export([
                'username' => 'tester',
                'role' => 'admin',
                'logged_in_at' => time(),
                'last_activity' => time(),
                'password_changed_at' => time(),
            ], true) . ";\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = " . var_export($method, true) . ";\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/' . " . var_export($endpoint, true) . ";\n"
            . "\$_SERVER['REQUEST_URI'] = '/' . " . var_export($endpoint, true) . ";\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_GET = " . var_export($get, true) . ";\n"
            . "\$_POST = " . var_export($post, true) . ";\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require " . var_export($repo, true) . " . '/' . " . var_export($endpoint, true) . ";\n";

        file_put_contents($child, $code);

        $cmd = array_map('escapeshellarg', ['php', $child]);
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
