<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use gestalt\ApiTokenManager;
use gestalt\tests\Support\SiteConfigFixture;
use PHPUnit\Framework\TestCase;

/**
 * The MCP read tools through the endpoint (MCP-03, catalog §4) — behaviour.
 *
 * Child-process mechanics as McpEndpointTest: BASE_PATH points at a scratch
 * instance root (symlink mirror) before the bootstrap's guarded define, so
 * nothing a request writes lands in the repository (decisions 0014/0016). On
 * top of that mirror this harness seeds a content fixture tree (a collection
 * with entries, a page, a globals collection, uploads) and drives the
 * endpoint the way an MCP client does: tools/list and tools/call over the
 * gated skeleton MCP-02 landed.
 *
 * What these pins measure, per the ops row's acceptance criteria:
 *   - the tool shapes (list rows, get payloads, pagination under the hard cap);
 *   - locale is an explicit parameter and the fallback is NAMED in the result
 *     (which locale answered), never a silent substitution (criterion 3);
 *   - the permission rule end-to-end: mcp.read at the surface AND the bound
 *     user's role read permission for the domain; a draft-write-scoped token
 *     sees no read tools and is refused by name (criterion 4).
 */
final class McpReadToolsTest extends TestCase
{
    private const VERSION = '2026-07-28';

    /** @var string */
    private $dir = '';

    private string $storageFile = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-mcp-read-' . uniqid('', true);
        mkdir($this->dir . '/extensions', 0777, true);
        mkdir($this->dir . '/content', 0777, true);
        mkdir($this->dir . '/uploads', 0777, true);
        $repo = dirname(__DIR__, 3);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.cache') {
                    // .cache (SEC-02): the rate-limit store lives here — a symlinked
                    // .cache shares one bucket between every sandbox in the suite.
                    continue;
            }
            if ($entry === 'extensions' || $entry === 'content' || $entry === 'uploads') {
                continue; // real dirs created above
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
        symlink($repo . '/extensions/mcp', $this->dir . '/extensions/mcp');

        $this->storageFile = $this->dir . '/content/api_tokens.json';
        ApiTokenManager::setStoragePath($this->storageFile);

        $this->activate();
        $this->seedConfig();
        $this->seedContent();
    }

    protected function tearDown(): void
    {
        ApiTokenManager::setStoragePath(null);
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    // ── harness ──────────────────────────────────────────

    private function activate(): void
    {
        file_put_contents(
            $this->dir . '/extensions/.settings.json',
            json_encode(['mcp' => ['activated' => true]])
        );
    }

    /** The fixture users: one per rung of the role ladder + a locale pair. */
    private function seedConfig(): void
    {
        SiteConfigFixture::write(
            $this->dir . '/site-config.php',
            [
                ['username' => 'admin', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()],
                ['username' => 'anna', 'password' => 'x', 'role' => 'redakteur', 'password_changed_at' => time()],
                ['username' => 'ara', 'password' => 'x', 'role' => 'autor', 'password_changed_at' => time()],
                ['username' => 'mio', 'password' => 'x', 'role' => 'mitarbeiter', 'password_changed_at' => time()],
            ],
            [
                'locale' => [
                    'available_locales' => ['en', 'de'],
                    'default_locale' => 'en',
                    'display_names' => ['en' => 'English', 'de' => 'German'],
                ],
                // Cache off: every spawn is a fresh process reading the same
                // scratch tree — a cached scan would outlive the fixture edits.
                'cache' => ['enabled' => false],
            ]
        );
    }

    private function write(string $path, string $content): void
    {
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $content);
    }

    /** The content fixture tree: a collection, a page, a globals collection, uploads. */
    private function seedContent(): void
    {
        $content = $this->dir . '/content';
        // The collection: a blueprint (title, body) + three entries.
        $this->write($content . '/collections/news/_config.yml', implode("\n", [
            'name: News',
            'template: news',
            'blueprint:',
            '  fields:',
            '    title:',
            '      type: text',
            '      label: Title',
            '      required: true',
            '    body:',
            '      type: markdown',
            '      label: Body',
            'revisions: true',
            '']),
        );
        $this->write($content . '/collections/news/2026-01-01.hello.md', "---\ntitle: Hello\n---\n\nFirst.\n");
        $this->write($content . '/collections/news/2026-01-02.world.md', "---\ntitle: World\n---\n\nSecond.\n");
        // A German variant of one entry — for the locale-fallback labelling.
        $this->write($content . '/collections/news/2026-01-01.hello.de.md', "---\ntitle: Hallo\n---\n\nErster.\n");
        // The page.
        $this->write($content . '/01.home/index.md', "---\ntitle: Home\n---\n\nHome.\n");
        $this->write($content . '/01.home/_fields.yml', implode("\n", [
            'fields:',
            '  title:',
            '    type: text',
            '    label: Title',
            '  body:',
            '    type: markdown',
            '    label: Body',
            '']),
        );
        // The globals collection + its singleton (the panel's ensureSingleton
        // names the file globals.md; the read tool reads it, never creates it).
        $this->write($content . '/collections/settings/_config.yml', implode("\n", [
            'name: Settings',
            'type: globals',
            'blueprint:',
            '  fields:',
            '    site_title:',
            '      type: text',
            '      label: Site title',
            '']),
        );
        $this->write($content . '/collections/settings/globals.md', "---\nsite_title: My Site\n---\n");
        // An uploaded image — list_media reads metadata, never binaries.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $this->write($this->dir . '/uploads/sample.png', $png);
    }

    /** Mints a token for $userId (the seeded config's user) with $permissions. */
    private function mintToken(array $permissions, string $userId = 'admin', int $days = 30): string
    {
        $result = ApiTokenManager::create('mcp-read-test', $permissions, $days, $userId);
        return $result['plaintext'];
    }

    /**
     * A token that may actually read: the surface name plus the domain
     * permissions the tools check — the token scope bounds them too (even
     * for an admin-role user; MCP-02's least-privilege pin). Criterion 4's
     * intersection: surface ∩ domain, each through scope ∩ role.
     */
    private function mintReadToken(string $userId = 'admin'): string
    {
        return $this->mintToken(
            ['mcp.read', 'entry.view', 'page.view', 'file.view', 'collection.view'],
            $userId
        );
    }

    /**
     * Spawn one tools/call at the endpoint.
     *
     * @param array<string,mixed> $arguments the tool's input object
     * @return array{status:int, body:array<string,mixed>, raw:string}
     */
    private function call(string $tool, array $arguments, ?string $token, array $extraServer = []): array
    {
        $server = [
            'HTTP_MCP_PROTOCOL_VERSION' => self::VERSION,
            'HTTP_MCP_METHOD' => 'tools/call',
            'HTTP_MCP_NAME' => $tool,
        ] + $extraServer;
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ]);
        return $this->spawn($body, $token, $server);
    }

    /** Spawn a tools/list at the endpoint. */
    private function list(?string $token): array
    {
        $server = [
            'HTTP_MCP_PROTOCOL_VERSION' => self::VERSION,
            'HTTP_MCP_METHOD' => 'tools/list',
        ];
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']);
        return $this->spawn($body, $token, $server);
    }

    /**
     * Spawn one request at the endpoint. The body travels as $_POST (the CLI
     * php://input is not readable from a piped stdin — measured in MCP-02);
     * the endpoint's form-transport fallback reads it.
     *
     * @return array{status:int, body:array<string,mixed>, raw:string}
     */
    private function spawn(?string $body, ?string $token, array $server = []): array
    {
        $child = $this->dir . '/child.php';
        $serverLines = '';
        foreach ($server as $key => $value) {
            $serverLines .= "\$_SERVER[" . var_export($key, true) . "] = " . var_export($value, true) . ";\n";
        }
        $tokenLine = $token !== null
            ? "\$_SERVER['HTTP_X_API_TOKEN'] = " . var_export($token, true) . ";\n"
            : '';
        file_put_contents(
            $child,
            "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', \$argv[2]);\n"
            . "define('CONTENT_DIR', \$argv[2] . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('UPLOADS_DIR', \$argv[2] . '/uploads');\n"
            . "define('SITE_CONFIG_FILE', \$argv[2] . '/site-config.php');\n"
            . "session_start();\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/extensions/mcp/api.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/extensions/mcp/api.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_SERVER['HTTP_HOST'] = '127.0.0.1:8899';\n"
            . "\$_SERVER['CONTENT_TYPE'] = 'application/json';\n"
            . $tokenLine
            . $serverLines
            . "\$_POST = json_decode(\$argv[3], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[1] . '/extensions/mcp/api.php';\n"
        );

        $cmd = array_map('escapeshellarg', ['php', $child, dirname(__DIR__, 3), $this->dir, $body ?? '']);
        $descriptors = [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];
        $process = proc_open(implode(' ', $cmd), $descriptors, $pipes);
        if (!is_resource($process)) {
            $this->fail('proc_open failed for the endpoint child');
        }
        fclose($pipes[0]);
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        if (!preg_match('/\nSTATUS:(\d+)\s*$/', $out, $m)) {
            $this->fail("the child produced no STATUS line: {$out}");
        }
        $rawBody = substr($out, 0, -strlen($m[0]));
        return [
            'status' => (int) $m[1],
            'body' => json_decode($rawBody, true) ?: [],
            'raw' => $rawBody,
        ];
    }

    // ── tools/list: the registry, scope-filtered ─────────

    public function testToolsListAnswersTheReadToolgroup(): void
    {
        // The surface name alone drives tools/list — the domain permissions
        // gate the calls, not the listing.
        $token = $this->mintToken(['mcp.read']);
        $response = $this->list($token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $names = array_column($response['body']['result']['tools'] ?? [], 'name');
        sort($names);
        $this->assertSame([
            'collection_overview', 'get_entry', 'get_globals', 'get_page',
            'list_collections', 'list_entries', 'list_media', 'list_pages',
            'read_blueprint', 'report_duplicates', 'report_locale_gaps',
            'report_missing_alt_texts', 'report_missing_fields', 'report_stale_entries',
        ], $names);
    }

    public function testATokenWithoutTheReadPermissionSeesNoReadTools(): void
    {
        // Criterion 4, the list direction: a draft-write-scoped token gets no
        // reads — the read tools are absent from its tools/list. (MCP-05:
        // the write toolgroup IS listed for it — the surface filter's other
        // side, criterion 5 of that row.)
        $token = $this->mintToken(['mcp.draft.write']);
        $response = $this->list($token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $names = array_column($response['body']['result']['tools'] ?? [], 'name');
        sort($names);
        $this->assertSame([
            'create_entry_draft', 'create_page_draft', 'set_media_metadata',
            'set_translation_draft', 'update_entry_draft', 'update_page_draft',
        ], $names, 'a write-only token sees the write toolgroup and no read tool');
    }

    // ── the read tools, shape by shape ───────────────────

    public function testListCollectionsAnswersTheCatalogShape(): void
    {
        $token = $this->mintReadToken();
        $response = $this->call('list_collections', [], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $collections = $response['body']['result']['collections'] ?? [];
        $this->assertNotEmpty($collections);
        $news = null;
        foreach ($collections as $collection) {
            if (($collection['name'] ?? '') === 'news') {
                $news = $collection;
            }
        }
        $this->assertNotNull($news, 'the news collection is listed');
        $this->assertSame('News', $news['title'] ?? '');
        $fields = $news['blueprint']['fields'] ?? [];
        $names = array_column($fields, 'name');
        $this->assertContains('title', $names);
        $this->assertContains('body', $names);
    }

    public function testListEntriesPaginatesUnderTheHardCap(): void
    {
        $token = $this->mintReadToken();
        $response = $this->call('list_entries', ['collection' => 'news'], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $result = $response['body']['result'] ?? [];
        $pagination = $result['pagination'] ?? [];
        $this->assertSame(50, $pagination['per_page'] ?? null, 'the default limit is 50');
        $this->assertArrayHasKey('total', $pagination);
        $this->assertArrayHasKey('total_pages', $pagination);
        $this->assertArrayHasKey('has_more', $pagination);
        // Every row carries the catalog's list shape.
        foreach ($result['entries'] ?? [] as $entry) {
            $this->assertArrayHasKey('slug', $entry);
            $this->assertArrayHasKey('status', $entry);
            $this->assertArrayHasKey('locale', $entry);
            $this->assertArrayHasKey('title', $entry);
            $this->assertArrayHasKey('updatedAt', $entry);
        }
    }

    public function testListEntriesClampsTheLimitToTheHardCap(): void
    {
        $token = $this->mintReadToken();
        $response = $this->call('list_entries', ['collection' => 'news', 'limit' => 500], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $pagination = $response['body']['result']['pagination'] ?? [];
        $this->assertSame(100, $pagination['per_page'] ?? null, 'limit clamps to the house max');
    }

    public function testGetEntryAnswersThePanelShapeWithARevisionHead(): void
    {
        $token = $this->mintReadToken();
        $response = $this->call('get_entry', ['collection' => 'news', 'slug' => 'hello'], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $entry = $response['body']['result'] ?? [];
        $this->assertSame('hello', $entry['slug'] ?? '');
        $this->assertSame('Hello', $entry['title'] ?? '');
        $this->assertArrayHasKey('fields', $entry, 'the panel shape exposes the nested field map');
        $this->assertArrayHasKey(
            'body',
            $entry,
            'the catalog names the body; the panel\'s content key maps onto it'
        );
        $this->assertStringContainsString(
            'First.',
            (string) ($entry['body'] ?? ''),
            'the body carries the entry markdown'
        );
        $this->assertArrayHasKey('revisionHead', $entry, 'the catalog adds the revision head');
    }

    public function testGetEntryNamesTheLocaleThatAnswered(): void
    {
        // Criterion 3: the locale is explicit and the house fallback names
        // itself. The module's locale view resolves a listing to the base
        // entry — a requested non-default locale falls back to the default
        // variant (CollectionSplitSeamsTest pins the seam; even with a de
        // variant file present the base answers). The result names the
        // locale that answered — never a silent substitution.
        $token = $this->mintReadToken();

        $english = $this->call('get_entry', ['collection' => 'news', 'slug' => 'hello', 'locale' => 'en'], $token);
        $this->assertSame(200, $english['status'], $english['raw']);
        $this->assertSame('en', $english['body']['result']['locale'] ?? '');

        $german = $this->call('get_entry', ['collection' => 'news', 'slug' => 'hello', 'locale' => 'de'], $token);
        $this->assertSame(200, $german['status'], $german['raw']);
        $this->assertSame(
            'en',
            $german['body']['result']['locale'] ?? '',
            'the fallback names the locale that answered'
        );

        $world = $this->call('get_entry', ['collection' => 'news', 'slug' => 'world', 'locale' => 'de'], $token);
        $this->assertSame(200, $world['status'], $world['raw']);
        $this->assertSame('en', $world['body']['result']['locale'] ?? '');
    }

    public function testListPagesAndgetPage(): void
    {
        $token = $this->mintReadToken();
        $list = $this->call('list_pages', [], $token);
        $this->assertSame(200, $list['status'], $list['raw']);
        $pages = $list['body']['result']['pages'] ?? [];
        $this->assertNotEmpty($pages);
        foreach ($pages as $page) {
            $this->assertArrayHasKey('slug', $page);
            $this->assertArrayHasKey('title', $page);
        }

        $get = $this->call('get_page', ['slug' => 'home'], $token);
        $this->assertSame(200, $get['status'], $get['raw']);
        $page = $get['body']['result'] ?? [];
        $this->assertSame('home', $page['slug'] ?? '');
        $this->assertArrayHasKey('locale', $page);
    }

    public function testGetGlobalsAnswersTheFields(): void
    {
        $token = $this->mintReadToken();
        $response = $this->call('get_globals', [], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $globals = $response['body']['result']['globals'] ?? [];
        $this->assertIsArray($globals);
        $settings = $globals['settings'] ?? null;
        $this->assertNotNull($settings, 'the globals collection is read by name');
        $this->assertSame('My Site', $settings['site_title'] ?? '');
    }

    public function testListMediaAnswersMetadataOnly(): void
    {
        $token = $this->mintReadToken();
        $response = $this->call('list_media', [], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $media = $response['body']['result']['media'] ?? [];
        $this->assertNotEmpty($media, 'the uploaded image is listed');
        $row = $media[0];
        $this->assertArrayHasKey('file', $row);
        $this->assertArrayHasKey('size', $row);
        $this->assertArrayHasKey('modified', $row);
        // Metadata only — never a binary payload.
        $this->assertArrayNotHasKey('content', $row);
        $this->assertArrayNotHasKey('data', $row);
    }

    public function testReadBlueprintAnswersTheFullDefinitions(): void
    {
        $token = $this->mintReadToken();
        $response = $this->call('read_blueprint', ['collection' => 'news'], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $result = $response['body']['result'] ?? [];
        $this->assertSame('news', $result['collection'] ?? '');
        $fields = $result['blueprint']['fields'] ?? [];
        $this->assertNotEmpty($fields);
        // The full definition, not just the list slice.
        $title = null;
        foreach ($fields as $field) {
            if (($field['name'] ?? '') === 'title') {
                $title = $field;
            }
        }
        $this->assertNotNull($title);
        $this->assertArrayHasKey('type', $title);
        $this->assertArrayHasKey('label', $title);
    }

    // ── the permission rule, end to end ──────────────────

    public function testACallWithoutTheDomainPermissionIsRefusedByName(): void
    {
        // An admin token scoped to the MCP names only — it holds mcp.read but
        // not entry.view, so the read tool's domain check refuses it.
        $token = $this->mintToken(['mcp.read', 'mcp.draft.write']);
        $response = $this->call('list_entries', ['collection' => 'news'], $token);

        $this->assertSame(403, $response['status'], $response['raw']);
        $this->assertSame(false, $response['body']['success'] ?? null);
    }

    public function testAWriteScopedTokenIsRefusedAReadToolByName(): void
    {
        // Criterion 4, the call direction: a token without mcp.read is
        // refused if it calls a read tool by name — including one that holds
        // the domain permission: the surface gate is not a formality, the
        // domain check alone would let it through.
        $token = $this->mintToken(['mcp.draft.write', 'entry.view']);
        $response = $this->call('list_entries', ['collection' => 'news'], $token);
        $this->assertSame(403, $response['status'], $response['raw']);

        $writeOnly = $this->mintToken(['mcp.draft.write']);
        $refused = $this->call('list_entries', ['collection' => 'news'], $writeOnly);
        $this->assertSame(403, $refused['status'], $refused['raw']);
    }

    public function testAnUnknownToolIsRefused(): void
    {
        $token = $this->mintReadToken();
        $response = $this->call('publish_entry', [], $token);

        $this->assertSame(-32602, $response['body']['error']['code'] ?? null, $response['raw']);
    }

    // ── domain refusals: tool results, the catalog §7 shapes ───

    public function testAnUnknownCollectionAnswersTheNotFoundErrorResult(): void
    {
        // §7: a domain refusal (target not found) is a tool result with
        // isError — not an HTTP refusal.
        $token = $this->mintReadToken();
        $response = $this->call('list_entries', ['collection' => 'nope'], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $result = $response['body']['result'] ?? [];
        $this->assertTrue($result['isError'] ?? false, 'the result names itself an error');
        $this->assertStringContainsString('nope', (string) ($result['message'] ?? ''));
    }

    public function testAMissingRequiredArgumentRefusesWithTheHouseShape(): void
    {
        // The panel's read path refuses a missing collection with the house
        // 400 — the tool mirrors it (argument validation is not a domain
        // refusal).
        $token = $this->mintReadToken();
        $response = $this->call('list_entries', [], $token);

        $this->assertSame(400, $response['status'], $response['raw']);
        $this->assertSame(false, $response['body']['success'] ?? null);
    }

    public function testAnUnavailableLocaleRefusesByName(): void
    {
        // Criterion 3's front door: the locale is explicit and validated the
        // panel's way — an unavailable locale answers the house 400, never a
        // silent substitution.
        $token = $this->mintReadToken();
        $response = $this->call('list_entries', ['collection' => 'news', 'locale' => 'fr'], $token);

        $this->assertSame(400, $response['status'], $response['raw']);
        $this->assertSame(false, $response['body']['success'] ?? null);
    }

    public function testARoleReadPermissionIsRequiredEndToEnd(): void
    {
        // A redactor token carrying mcp.read + entry.view reads (the role and
        // the token both grant it); the same call with a token scoped to
        // mcp.read alone is refused — the intersection decides.
        $anna = $this->mintToken(['mcp.read', 'entry.view'], 'anna');
        $ok = $this->call('list_entries', ['collection' => 'news'], $anna);
        $this->assertSame(200, $ok['status'], $ok['raw']);

        $annaScoped = $this->mintToken(['mcp.read'], 'anna');
        $denied = $this->call('list_entries', ['collection' => 'news'], $annaScoped);
        $this->assertSame(403, $denied['status'], $denied['raw']);
    }
}
