<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use gestalt\ApiTokenManager;
use PHPUnit\Framework\TestCase;

/**
 * SEC-19 — page restore uses the page-write permission, not the entry one.
 *
 * Every request is an API-token POST with no planted auth session. The page
 * token has only page.edit; the entry token has only entry.edit. The allowed
 * resources are armed in resource_permissions so the existing resource gate
 * remains a control as well.
 */
final class RevisionRestorePermissionWireTest extends TestCase
{
    private const PAGE = 'allowed-page';
    private const BLOCKED_PAGE = 'blocked-page';
    private const COLLECTION = 'news';
    private const ENTRY = 'entry-revision';

    private string $dir = '';
    private string $repo = '';
    private string $storeFile = '';

    /** @var array<string,string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = dirname(__DIR__, 2);
        $this->dir = sys_get_temp_dir() . '/gestalt-sec19-restore-' . uniqid('', true);
        $this->storeFile = $this->dir . '/content/api_tokens.json';

        mkdir($this->dir . '/content/collections/' . self::COLLECTION, 0777, true);
        mkdir($this->dir . '/content/revisions/pages/' . self::PAGE, 0777, true);
        mkdir($this->dir . '/content/revisions/pages/' . self::BLOCKED_PAGE, 0777, true);
        mkdir($this->dir . '/content/revisions/' . self::COLLECTION . '/' . self::ENTRY, 0777, true);
        mkdir($this->dir . '/content/trash', 0777, true);
        mkdir($this->dir . '/site', 0777, true);
        $this->writeConfig();
        $this->writeFixtures();

        ApiTokenManager::setStoragePath($this->storeFile);
        $this->tokens = [
            'page' => $this->mintToken('sec19-page', ['page.edit']),
            'entry' => $this->mintToken('sec19-entry', ['entry.edit']),
        ];
    }

    protected function tearDown(): void
    {
        ApiTokenManager::setStoragePath(null);
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function mintToken(string $name, array $permissions): string
    {
        return ApiTokenManager::create($name, $permissions, null, 'editor')['plaintext'];
    }

    private function writeConfig(): void
    {
        $hash = password_hash('x', PASSWORD_DEFAULT);
        file_put_contents($this->dir . '/site-config.php', '<?php return ' . var_export([
            'site' => ['title' => 'Revision restore wire', 'debug' => false],
            'users' => [
                ['username' => 'editor', 'password' => $hash, 'role' => 'redakteur', 'password_changed_at' => time()],
            ],
            'resource_permissions' => [
                'users' => ['editor' => [
                    'page' => [self::PAGE],
                    'collection' => [self::COLLECTION],
                ]],
            ],
            'locale' => [
                'available_locales' => ['en', 'de'],
                'default_locale' => 'en',
                'display_names' => ['en' => 'English', 'de' => 'German'],
            ],
            'cache' => ['enabled' => false],
        ], true) . ';');
    }

    private function writeFixtures(): void
    {
        $this->write($this->dir . '/content/01.' . self::PAGE . '/index.md', "---\ntitle: Current page\n---\n\nCurrent page body.\n");
        $this->write($this->dir . '/content/02.' . self::BLOCKED_PAGE . '/index.md', "---\ntitle: Blocked page\n---\n\nBlocked page body.\n");
        $this->writeRevision('pages', self::PAGE, 'Restored page');
        $this->writeRevision('pages', self::BLOCKED_PAGE, 'Restored blocked page');

        $this->write($this->dir . '/content/collections/' . self::COLLECTION . '/_config.yml', "name: News\ntemplate: news\nrevisions: true\n");
        $this->write(
            $this->dir . '/content/collections/' . self::COLLECTION . '/' . self::ENTRY . '.md',
            "---\ntitle: Current entry\nstatus: published\n---\n\nCurrent entry body.\n"
        );
        $this->writeRevision(self::COLLECTION, self::ENTRY, 'Restored entry');
    }

    private function writeRevision(string $collection, string $slug, string $title): void
    {
        $directory = $this->dir . '/content/revisions/' . $collection . '/' . $slug;
        file_put_contents($directory . '/v00001.json', json_encode([
            'collectionName' => $collection,
            'entrySlug' => $slug,
            'version' => 1,
            'fields' => ['title' => $title],
            'changedBy' => 'fixture',
            'changeSummary' => 'fixture save',
            'createdAt' => 1700000001,
        ], JSON_THROW_ON_ERROR));
    }

    private function write(string $path, string $contents): void
    {
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($path, $contents);
    }

    public function testPageRestoreAllowsAPageEditOnlyToken(): void
    {
        $response = $this->spawn('page', self::PAGE, $this->tokens['page']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success'] ?? false);
        $this->assertStringContainsString(
            'title: Restored page',
            (string) file_get_contents($this->dir . '/content/01.' . self::PAGE . '/index.md')
        );
    }

    public function testPageRestoreRefusesAnEntryOnlyTokenWithoutWriting(): void
    {
        $pageFile = $this->dir . '/content/01.' . self::PAGE . '/index.md';
        $before = (string) file_get_contents($pageFile);

        $response = $this->spawn('page', self::PAGE, $this->tokens['entry']);

        $this->assertPermissionRefusal($response);
        $this->assertSame($before, (string) file_get_contents($pageFile));
    }

    public function testEntryRestoreKeepsItsEntryEditOnlyPath(): void
    {
        $response = $this->spawn('entry', self::ENTRY, $this->tokens['entry']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success'] ?? false);
        $this->assertStringContainsString(
            'title: Restored entry',
            (string) file_get_contents($this->dir . '/content/collections/' . self::COLLECTION . '/' . self::ENTRY . '.md')
        );
    }

    public function testEntryRestoreStillRefusesAPageOnlyToken(): void
    {
        $response = $this->spawn('entry', self::ENTRY, $this->tokens['page']);

        $this->assertPermissionRefusal($response);
    }

    public function testPageRestoreKeepsTheExistingResourceBlock(): void
    {
        $pageFile = $this->dir . '/content/02.' . self::BLOCKED_PAGE . '/index.md';
        $before = (string) file_get_contents($pageFile);

        $response = $this->spawn('page', self::BLOCKED_PAGE, $this->tokens['page']);

        $this->assertSame(403, $response['status'], json_encode($response['body']));
        $this->assertSame(
            'Access denied. You do not have permission to access this resource.',
            $response['body']['message'] ?? null
        );
        $this->assertSame($before, (string) file_get_contents($pageFile));
    }

    /**
     * @param array{status:int,body:array<string,mixed>} $response
     */
    private function assertPermissionRefusal(array $response): void
    {
        $this->assertSame(403, $response['status'], json_encode($response['body']));
        $this->assertSame('Insufficient privileges.', $response['body']['message'] ?? null);
        $this->assertSame([], $response['body']['errors'] ?? null);
    }

    /**
     * @return array{status:int,body:array<string,mixed>}
     */
    private function spawn(string $type, string $slug, string $token): array
    {
        $child = $this->dir . '/child.php';
        $post = $type === 'page'
            ? ['type' => 'page', 'slug' => $slug, 'version' => 1]
            : ['slug' => $slug, 'version' => 1, 'collection' => self::COLLECTION];
        $endpoint = '/api/revisions/restore.php';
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
            . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
            . "\$_SERVER['PHP_SELF'] = " . var_export($endpoint, true) . ";\n"
            . "\$_SERVER['SCRIPT_NAME'] = " . var_export($endpoint, true) . ";\n"
            . "\$_SERVER['REQUEST_URI'] = " . var_export($endpoint, true) . ";\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_POST = " . var_export($post, true) . ";\n"
            . "\$_GET = [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require " . var_export($this->repo . '/api/revisions/restore.php', true) . ";\n";
        file_put_contents($child, $code);

        $out = (string) shell_exec('php ' . escapeshellarg($child) . ' 2>/dev/null');
        if (!preg_match('/\nSTATUS:(\d+)\s*$/', $out, $matches)) {
            $this->fail("the child produced no STATUS line: {$out}");
        }
        $json = substr($out, 0, -strlen($matches[0]));
        $body = json_decode($json, true);
        $this->assertIsArray($body, "the child answered no JSON: {$out}");

        return ['status' => (int) $matches[1], 'body' => $body];
    }
}
