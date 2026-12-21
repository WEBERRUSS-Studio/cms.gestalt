<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use gestalt\ApiTokenManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * SEC-18 — token scope and resource permission are separate read gates.
 *
 * Every request here authenticates with an API token in X-API-Token and has no
 * planted auth session. The revision matrix covers both type branches of all
 * three revision doors; the search matrix covers named and aggregate reads.
 * Missing-scope requests on an allowed resource are the red-first arms. The
 * armed-block and named-404 arms are controls: those refusals already exist
 * and must not be rewritten while the missing action gate is added.
 *
 * SEC-22 adds the aggregate page and trash matrices: a restricted token sees
 * only its allowed resources, an admin token keeps the full aggregate, and the
 * named trash branch keeps its existing resource refusal.
 */
final class TokenResourcePermissionWireTest extends TestCase
{
    private const ALLOWED_COLLECTION = 'allowed-collection';
    private const BLOCKED_COLLECTION = 'blocked-collection';
    private const ALLOWED_PAGE = 'allowed-page';
    private const BLOCKED_PAGE = 'blocked-page';
    private const ENTRY_SLUG = 'entry-revision';

    private string $dir = '';
    private string $repo = '';
    private string $storeFile = '';

    /** @var array<string,string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = dirname(__DIR__, 2);
        $this->dir = sys_get_temp_dir() . '/gestalt-sec18-token-resource-' . uniqid('', true);
        $this->storeFile = $this->dir . '/content/api_tokens.json';

        mkdir($this->dir . '/content/collections', 0777, true);
        mkdir($this->dir . '/content/trash', 0777, true);
        mkdir($this->dir . '/content/revisions', 0777, true);
        mkdir($this->dir . '/site', 0777, true);
        $this->writeConfig();
        $this->writeContent();

        ApiTokenManager::setStoragePath($this->storeFile);
        $this->tokens = [
            'unscoped' => $this->mintToken('sec18-unscoped', ['file.view'], 'token-admin'),
            'entry' => $this->mintToken('sec18-entry', ['entry.view'], 'token-admin'),
            'page' => $this->mintToken('sec18-page', ['page.view'], 'token-admin'),
            'restricted-entry' => $this->mintToken('sec18-restricted-entry', ['entry.view'], 'restricted'),
            'restricted-page' => $this->mintToken('sec18-restricted-page', ['page.view'], 'restricted'),
            'restricted-entry-page' => $this->mintToken('sec21-restricted-entry-page', ['entry.view', 'page.view'], 'restricted'),
            'restricted-collection' => $this->mintToken('sec21-restricted-collection', ['collection.view'], 'restricted'),
            'restricted-collection-page' => $this->mintToken('sec21-restricted-collection-page', ['collection.view', 'page.view'], 'restricted'),
            'admin-page' => $this->mintToken('sec21-admin-page', ['page.view'], 'token-admin'),
            'admin-collection' => $this->mintToken('sec21-admin-collection', ['collection.view'], 'token-admin'),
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
            'site' => ['title' => 'Token resource wire', 'debug' => false],
            'users' => [
                ['username' => 'token-admin', 'password' => $hash, 'role' => 'admin', 'password_changed_at' => time()],
                ['username' => 'restricted', 'password' => $hash, 'role' => 'redakteur', 'password_changed_at' => time()],
            ],
            'resource_permissions' => [
                'users' => ['restricted' => [
                    'collection' => [self::ALLOWED_COLLECTION],
                    'page' => [self::ALLOWED_PAGE],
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

    private function writeContent(): void
    {
        foreach ([self::ALLOWED_COLLECTION, self::BLOCKED_COLLECTION] as $collection) {
            $directory = $this->dir . '/content/collections/' . $collection;
            mkdir($directory, 0777, true);
            file_put_contents($directory . '/_config.yml', "name: " . ucfirst($collection) . "\ntemplate: $collection\n");
            file_put_contents(
                $directory . '/' . self::ENTRY_SLUG . '.md',
                "---\ntitle: " . ucfirst($collection) . "\nstatus: published\n---\n\nrecherche\n"
            );
            $this->writeRevision($collection, self::ENTRY_SLUG, 1, 'First');
            $this->writeRevision($collection, self::ENTRY_SLUG, 2, 'Second');
            $this->writeTrashedEntry($collection);
        }

        foreach ([self::ALLOWED_PAGE => 'Allowed Page', self::BLOCKED_PAGE => 'Blocked Page'] as $page => $title) {
            $directory = $this->dir . '/content/' . $page;
            mkdir($directory, 0777, true);
            file_put_contents(
                $directory . '/index.md',
                "---\ntitle: {$title}\ntemplate: default\n---\n\nTranslation fixture\n"
            );
        }

        foreach ([self::ALLOWED_PAGE, self::BLOCKED_PAGE] as $page) {
            $this->writeRevision('pages', $page, 1, 'First');
            $this->writeRevision('pages', $page, 2, 'Second');
        }
    }

    private function writeRevision(string $collection, string $slug, int $version, string $title): void
    {
        $directory = $this->dir . '/content/revisions/' . $collection . '/' . $slug;
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($directory . '/v' . str_pad((string) $version, 5, '0', STR_PAD_LEFT) . '.json', json_encode([
            'collectionName' => $collection,
            'entrySlug' => $slug,
            'version' => $version,
            'fields' => ['title' => $title, 'teaser' => 'Kept'],
            'changedBy' => 'fixture',
            'changeSummary' => 'fixture save',
            'createdAt' => 1700000000 + $version,
        ], JSON_THROW_ON_ERROR));
    }

    private function writeTrashedEntry(string $collection): void
    {
        $directory = $this->dir . '/content/trash/' . $collection;
        mkdir($directory, 0777, true);
        $filename = self::ENTRY_SLUG . '.md';
        file_put_contents($directory . '/' . $filename, "---\ntitle: Trashed\n---\n");
        file_put_contents($directory . '/' . $filename . '.trash.json', json_encode([
            'collectionName' => $collection,
            'filename' => $filename,
            'deletedBy' => 'fixture',
            'deletedAt' => time() - 60,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string,array{string,array<string,mixed>,string}>
     */
    public static function revisionBranches(): array
    {
        return [
            'entry index' => ['api/revisions/index.php', [
                'collection' => self::ALLOWED_COLLECTION, 'slug' => self::ENTRY_SLUG,
            ], 'entry.view'],
            'page index' => ['api/revisions/index.php', [
                'slug' => self::ALLOWED_PAGE, 'type' => 'page',
            ], 'page.view'],
            'entry show' => ['api/revisions/show.php', [
                'collection' => self::ALLOWED_COLLECTION, 'slug' => self::ENTRY_SLUG, 'version' => 1,
            ], 'entry.view'],
            'page show' => ['api/revisions/show.php', [
                'slug' => self::ALLOWED_PAGE, 'type' => 'page', 'version' => 1,
            ], 'page.view'],
            'entry diff' => ['api/revisions/diff.php', [
                'collection' => self::ALLOWED_COLLECTION, 'slug' => self::ENTRY_SLUG, 'from' => 1, 'to' => 2,
            ], 'entry.view'],
            'page diff' => ['api/revisions/diff.php', [
                'slug' => self::ALLOWED_PAGE, 'type' => 'page', 'from' => 1, 'to' => 2,
            ], 'page.view'],
        ];
    }

    #[DataProvider('revisionBranches')]
    public function testRevisionBranchesRefuseMissingTokenScope(string $endpoint, array $query, string $permission): void
    {
        $response = $this->spawn($endpoint, $query, $this->tokens['unscoped']);
        $this->assertPermissionRefusal($response, $permission);
    }

    #[DataProvider('revisionBranches')]
    public function testRevisionBranchesRefuseWrongTypeTokenScope(string $endpoint, array $query, string $permission): void
    {
        $token = $permission === 'entry.view' ? $this->tokens['page'] : $this->tokens['entry'];
        $response = $this->spawn($endpoint, $query, $token);
        $this->assertPermissionRefusal($response, $permission);
    }

    #[DataProvider('revisionBranches')]
    public function testAllowedRevisionResourceAnswersWithCorrectTokenScope(string $endpoint, array $query, string $permission): void
    {
        $token = $permission === 'entry.view' ? $this->tokens['restricted-entry'] : $this->tokens['restricted-page'];
        $response = $this->spawn($endpoint, $query, $token);
        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success'] ?? false);
    }

    /**
     * @return array<string,array{array<string,mixed>}>
     */
    public static function searchBranches(): array
    {
        return [
            'named collection' => [['q' => 'recherche', 'collection' => self::ALLOWED_COLLECTION]],
            'aggregate collections' => [['q' => 'recherche']],
        ];
    }

    #[DataProvider('searchBranches')]
    public function testSearchBranchesRefuseMissingTokenScope(array $query): void
    {
        $response = $this->spawn('api/search.php', $query, $this->tokens['unscoped']);
        $this->assertPermissionRefusal($response, 'entry.view');
    }

    #[DataProvider('searchBranches')]
    public function testSearchBranchesAllowCorrectTokenScope(array $query): void
    {
        $response = $this->spawn('api/search.php', $query, $this->tokens['restricted-entry']);
        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success'] ?? false);
        $collections = array_column($response['body']['data']['results'] ?? [], 'collection');
        $this->assertNotContains(self::BLOCKED_COLLECTION, $collections);
    }

    /**
     * @return array<string,array{string,array<string,mixed>,string}>
     */
    public static function resourceDenialBranches(): array
    {
        return [
            'entry revision' => ['api/revisions/show.php', [
                'collection' => self::BLOCKED_COLLECTION, 'slug' => self::ENTRY_SLUG, 'version' => 1,
            ], 'restricted-entry'],
            'page revision' => ['api/revisions/diff.php', [
                'slug' => self::BLOCKED_PAGE, 'type' => 'page', 'from' => 1, 'to' => 2,
            ], 'restricted-page'],
            'named search' => ['api/search.php', [
                'q' => 'recherche', 'collection' => self::BLOCKED_COLLECTION,
            ], 'restricted-entry'],
            'named trash' => ['api/trash/index.php', [
                'collection' => self::BLOCKED_COLLECTION,
            ], 'restricted-entry'],
        ];
    }

    #[DataProvider('resourceDenialBranches')]
    public function testArmedResourceBlockKeepsItsExisting403(string $endpoint, array $query, string $token): void
    {
        $response = $this->spawn($endpoint, $query, $this->tokens[$token]);
        $this->assertSame(403, $response['status'], json_encode($response['body']));
        $this->assertSame(
            'Access denied. You do not have permission to access this resource.',
            $response['body']['message'] ?? null
        );
    }

    /**
     * @return array<string,array{string,array<string,mixed>,string}>
     */
    public static function namedNotFoundBranches(): array
    {
        return [
            'entry revision' => ['api/revisions/show.php', [
                'collection' => self::ALLOWED_COLLECTION, 'slug' => 'missing-entry', 'version' => 1,
            ], 'entry'],
            'page revision' => ['api/revisions/show.php', [
                'slug' => 'missing-page', 'type' => 'page', 'version' => 1,
            ], 'page'],
            'named search' => ['api/search.php', [
                'q' => 'recherche', 'collection' => 'missing-collection',
            ], 'entry'],
        ];
    }

    #[DataProvider('namedNotFoundBranches')]
    public function testFullyScopedNamedNotFoundKeepsIts404(string $endpoint, array $query, string $token): void
    {
        $response = $this->spawn($endpoint, $query, $this->tokens[$token]);
        $this->assertSame(404, $response['status'], json_encode($response['body']));
        $this->assertFalse($response['body']['success'] ?? true);
    }

    public function testTranslationEntriesAllowTheEntryRoleAndAllowedCollection(): void
    {
        $response = $this->spawn('api/locales/translations.php', [
            'type' => 'entries', 'collection' => self::ALLOWED_COLLECTION,
        ], $this->tokens['restricted-entry']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success'] ?? false);
    }

    public function testTranslationEntriesRefuseBlockedCollectionAfterTheRoleGate(): void
    {
        $response = $this->spawn('api/locales/translations.php', [
            'type' => 'entries', 'collection' => self::BLOCKED_COLLECTION,
        ], $this->tokens['restricted-entry-page']);

        $this->assertSame(403, $response['status'], json_encode($response['body']));
        $this->assertSame(
            'Access denied. You do not have permission to access this resource.',
            $response['body']['message'] ?? null
        );
    }

    public function testTranslationCollectionsAllowTheCollectionRole(): void
    {
        $response = $this->spawn('api/locales/translations.php', [
            'type' => 'collections',
        ], $this->tokens['restricted-collection']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $this->assertTrue($response['body']['success'] ?? false);
    }

    public function testTranslationCollectionsFilterBlockedResources(): void
    {
        $response = $this->spawn('api/locales/translations.php', [
            'type' => 'collections',
        ], $this->tokens['restricted-collection-page']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $names = array_column($response['body']['data']['items'] ?? [], 'name');
        $this->assertContains('Allowed-collection', $names);
        $this->assertNotContains('Blocked-collection', $names);
    }

    public function testTranslationPagesFilterBlockedResources(): void
    {
        $response = $this->spawn('api/locales/translations.php', [
            'type' => 'pages',
        ], $this->tokens['restricted-page']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $slugs = array_column($response['body']['data']['items'] ?? [], 'slug');
        $this->assertContains(self::ALLOWED_PAGE, $slugs);
        $this->assertNotContains(self::BLOCKED_PAGE, $slugs);
    }

    public function testTranslationPagesKeepTheAdminAggregate(): void
    {
        $response = $this->spawn('api/locales/translations.php', [
            'type' => 'pages',
        ], $this->tokens['admin-page']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $slugs = array_column($response['body']['data']['items'] ?? [], 'slug');
        $this->assertContains(self::ALLOWED_PAGE, $slugs);
        $this->assertContains(self::BLOCKED_PAGE, $slugs);
    }

    public function testTranslationCollectionsKeepTheAdminAggregate(): void
    {
        $response = $this->spawn('api/locales/translations.php', [
            'type' => 'collections',
        ], $this->tokens['admin-collection']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $names = array_column($response['body']['data']['items'] ?? [], 'name');
        $this->assertContains('Allowed-collection', $names);
        $this->assertContains('Blocked-collection', $names);
    }

    public function testPageAggregateFiltersBlockedResources(): void
    {
        $response = $this->spawn('api/pages/index.php', [], $this->tokens['restricted-page']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $slugs = array_column($response['body']['data']['pages'] ?? [], 'slug');
        $this->assertContains(self::ALLOWED_PAGE, $slugs);
        $this->assertNotContains(self::BLOCKED_PAGE, $slugs);
        $this->assertSame(count($slugs), $response['body']['data']['pagination']['total'] ?? null);
    }

    public function testPageAggregateKeepsTheAdminAggregate(): void
    {
        $response = $this->spawn('api/pages/index.php', [], $this->tokens['admin-page']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $slugs = array_column($response['body']['data']['pages'] ?? [], 'slug');
        $this->assertContains(self::ALLOWED_PAGE, $slugs);
        $this->assertContains(self::BLOCKED_PAGE, $slugs);
        $this->assertSame(count($slugs), $response['body']['data']['pagination']['total'] ?? null);
    }

    public function testTrashAggregateFiltersBlockedCollections(): void
    {
        $response = $this->spawn('api/trash/index.php', [], $this->tokens['restricted-entry']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $collections = array_column($response['body']['data']['entries'] ?? [], 'collectionName');
        $this->assertContains(self::ALLOWED_COLLECTION, $collections);
        $this->assertNotContains(self::BLOCKED_COLLECTION, $collections);
        $this->assertSame(count($collections), $response['body']['data']['pagination']['total'] ?? null);
    }

    public function testTrashAggregateKeepsTheAdminAggregate(): void
    {
        $response = $this->spawn('api/trash/index.php', [], $this->tokens['entry']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $collections = array_column($response['body']['data']['entries'] ?? [], 'collectionName');
        $this->assertContains(self::ALLOWED_COLLECTION, $collections);
        $this->assertContains(self::BLOCKED_COLLECTION, $collections);
        $this->assertSame(count($collections), $response['body']['data']['pagination']['total'] ?? null);
    }

    public function testValidationStillPrecedesTheNewPermissionGate(): void
    {
        $emptySearch = $this->spawn('api/search.php', ['q' => ''], $this->tokens['unscoped']);
        $this->assertSame(400, $emptySearch['status'], json_encode($emptySearch['body']));

        $missingPage = $this->spawn('api/revisions/index.php', [
            'slug' => '', 'type' => 'page',
        ], $this->tokens['unscoped']);
        $this->assertSame(400, $missingPage['status'], json_encode($missingPage['body']));
    }

    /**
     * @param array{status:int,body:array<string,mixed>} $response
     */
    private function assertPermissionRefusal(array $response, string $permission): void
    {
        $this->assertSame(403, $response['status'], $permission . ': ' . json_encode($response['body']));
        $this->assertSame('Insufficient privileges.', $response['body']['message'] ?? null);
        $this->assertSame([], $response['body']['errors'] ?? null);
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
