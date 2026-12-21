<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use gestalt\ApiTokenManager;
use PHPUnit\Framework\TestCase;

/**
 * SEC-20 — blueprint reads and writes observe the collection resource block.
 *
 * The named show door and the aggregate documentation door are exercised with
 * a collection.view-only token bound to a restricted editor. The index and
 * missing-resource arms use an admin token because the existing role gate for
 * the overview is collection.edit and admins are intentionally unfiltered.
 */
final class BlueprintResourcePermissionWireTest extends TestCase
{
    private const ALLOWED = 'allowed-collection';
    private const BLOCKED = 'blocked-collection';

    private string $dir = '';
    private string $repo = '';
    private string $storeFile = '';

    /** @var array<string,string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = dirname(__DIR__, 2);
        $this->dir = sys_get_temp_dir() . '/gestalt-sec20-blueprint-' . uniqid('', true);
        $this->storeFile = $this->dir . '/content/api_tokens.json';

        mkdir($this->dir . '/content/collections', 0777, true);
        mkdir($this->dir . '/content/trash', 0777, true);
        mkdir($this->dir . '/content/revisions', 0777, true);
        mkdir($this->dir . '/site', 0777, true);
        $this->writeConfig();
        $this->writeContent();

        ApiTokenManager::setStoragePath($this->storeFile);
        $this->tokens = [
            'restricted-view' => $this->mintToken('sec20-restricted-view', ['collection.view'], 'restricted'),
            'admin-view' => $this->mintToken('sec20-admin-view', ['collection.view'], 'admin'),
            'admin-edit' => $this->mintToken('sec20-admin-edit', ['collection.edit'], 'admin'),
        ];
    }

    protected function tearDown(): void
    {
        ApiTokenManager::setStoragePath(null);
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function mintToken(string $name, array $permissions, string $user): string
    {
        return ApiTokenManager::create($name, $permissions, null, $user)['plaintext'];
    }

    private function writeConfig(): void
    {
        $hash = password_hash('x', PASSWORD_DEFAULT);
        file_put_contents($this->dir . '/site-config.php', '<?php return ' . var_export([
            'site' => ['title' => 'Blueprint resource wire', 'debug' => false],
            'users' => [
                ['username' => 'admin', 'password' => $hash, 'role' => 'admin', 'password_changed_at' => time()],
                ['username' => 'restricted', 'password' => $hash, 'role' => 'redakteur', 'password_changed_at' => time()],
            ],
            'resource_permissions' => [
                'users' => ['restricted' => ['collection' => [self::ALLOWED]]],
            ],
            'cache' => ['enabled' => false],
        ], true) . ';');
    }

    private function writeContent(): void
    {
        foreach ([
            self::ALLOWED => ['Allowed Blueprint', 'allowed_field'],
            self::BLOCKED => ['Blocked Blueprint', 'blocked_field'],
        ] as $slug => [$title, $field]) {
            $directory = $this->dir . '/content/collections/' . $slug;
            mkdir($directory, 0777, true);
            file_put_contents(
                $directory . '/_config.yml',
                "name: {$title}\ntemplate: {$slug}\nfields:\n  - title\n  - {$field}\n"
            );
        }
    }

    public function testNamedShowRefusesABlockedCollection(): void
    {
        $response = $this->spawn('api/blueprints/show.php', ['collection' => self::BLOCKED], $this->tokens['restricted-view']);

        $this->assertSame(403, $response['status'], json_encode($response['body']));
        $this->assertSame(
            'Access denied. You do not have permission to access this resource.',
            $response['body']['message'] ?? null
        );
    }

    public function testNamedShowAllowsAnAllowedCollection(): void
    {
        $response = $this->spawn('api/blueprints/show.php', ['collection' => self::ALLOWED], $this->tokens['restricted-view']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success'] ?? false);
        $this->assertArrayHasKey('allowed_field', $response['body']['data']['fields'] ?? []);
    }

    public function testDocumentationOmitsABlockedCollection(): void
    {
        $response = $this->spawn('api/blueprints/docs.php', [], $this->tokens['restricted-view']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $markdown = (string) ($response['body']['data']['markdown'] ?? '');
        $this->assertStringContainsString('Allowed Blueprint', $markdown);
        $this->assertStringContainsString('allowed_field', $markdown);
        $this->assertStringNotContainsString('Blocked Blueprint', $markdown);
        $this->assertStringNotContainsString('blocked_field', $markdown);
    }

    public function testDocumentationKeepsTheAdminAggregate(): void
    {
        $response = $this->spawn('api/blueprints/docs.php', [], $this->tokens['admin-view']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $markdown = (string) ($response['body']['data']['markdown'] ?? '');
        $this->assertStringContainsString('Allowed Blueprint', $markdown);
        $this->assertStringContainsString('Blocked Blueprint', $markdown);
    }

    public function testOverviewKeepsTheAdminAggregate(): void
    {
        $response = $this->spawn('api/blueprints/index.php', [], $this->tokens['admin-edit']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $collections = array_column($response['body']['data']['blueprints'] ?? [], 'collection');
        $this->assertContains('Allowed Blueprint', $collections);
        $this->assertContains('Blocked Blueprint', $collections);
    }

    public function testAdminNamedMissingCollectionKeepsIts404(): void
    {
        $response = $this->spawn('api/blueprints/show.php', ['collection' => 'missing-collection'], $this->tokens['admin-view']);

        $this->assertSame(404, $response['status'], json_encode($response['body']));
        $this->assertFalse($response['body']['success'] ?? true);
    }

    /**
     * @param array<string,mixed> $query
     * @return array{status:int,body:array<string,mixed>}
     */
    private function spawn(string $endpoint, array $query, string $token): array
    {
        $child = $this->dir . '/child.php';
        $endpointPath = '/' . ltrim($endpoint, '/');
        $code = "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', " . var_export($this->repo, true) . ");\n"
            . "define('CONTENT_DIR', " . var_export($this->dir . '/content', true) . ");\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('SITE_CONFIG_FILE', " . var_export($this->dir . '/site-config.php', true) . ");\n"
            . "define('SITE_DIR', " . var_export($this->dir . '/site', true) . ");\n"
            . "define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');\n"
            . "define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');\n"
            . "define('MEDIA_DIR', " . var_export($this->dir . '/media', true) . ");\n"
            . "session_start();\n"
            . "ini_set('error_log', " . var_export($this->dir . '/child-error.log', true) . ");\n"
            . "\$_SERVER['HTTP_X_API_TOKEN'] = " . var_export($token, true) . ";\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'GET';\n"
            . "\$_SERVER['PHP_SELF'] = " . var_export($endpointPath, true) . ";\n"
            . "\$_SERVER['SCRIPT_NAME'] = " . var_export($endpointPath, true) . ";\n"
            . "\$_SERVER['REQUEST_URI'] = " . var_export($endpointPath, true) . ";\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_GET = " . var_export($query, true) . ";\n"
            . "\$_POST = [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require " . var_export($this->repo . '/' . $endpoint, true) . ";\n";
        file_put_contents($child, $code);

        $out = (string) shell_exec('php ' . escapeshellarg($child) . ' 2>/dev/null');
        if (!preg_match('/\nSTATUS:(\d+)\s*$/', $out, $matches)) {
            $this->fail("the child produced no STATUS line for {$endpoint}: {$out}");
        }
        $json = substr($out, 0, -strlen($matches[0]));
        $body = json_decode($json, true);
        $this->assertIsArray($body, "the child answered no JSON for {$endpoint}: {$out}");

        return ['status' => (int) $matches[1], 'body' => $body];
    }
}
