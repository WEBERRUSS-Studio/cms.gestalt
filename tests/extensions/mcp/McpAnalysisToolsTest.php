<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use gestalt\ApiTokenManager;
use gestalt\tests\Support\SiteConfigFixture;
use PHPUnit\Framework\TestCase;

/**
 * The MCP analysis tools through the endpoint (MCP-04, catalog §5) — behaviour.
 *
 * Child-process mechanics as McpReadToolsTest: BASE_PATH points at a scratch
 * instance root (symlink mirror) before the bootstrap's guarded define, so
 * nothing a request writes lands in the repository (decisions 0014/0016). On
 * top of that mirror this harness seeds a fixture with KNOWN gaps planted —
 * a missing required field, a missing translation, a duplicate title, stale
 * mtimes, an image without (any) alt text — and asserts each report answers
 * exactly those gaps and nothing else (the ops row's verification).
 *
 * What these pins measure, per the ops row's acceptance criteria:
 *   - each report is a pure read over MCP-03's seams, fixture-seeded
 *     expectations per report (known gaps planted, exactly those reported);
 *   - every report states its own scope in the result (collection, locale,
 *     threshold) and the pagination discloses truncation — a report that
 *     sampled says so (criterion 2);
 *   - the permission rule is MCP-03's: mcp.read at the surface ∩ the bound
 *     user's role domain permission; a report over a domain the caller cannot
 *     read is refused by name, not filtered silently (criterion 3);
 *   - cap behaviour proven at the boundary (the hard limits, has_more).
 */
final class McpAnalysisToolsTest extends TestCase
{
    private const VERSION = '2026-07-28';

    /** @var string */
    private $dir = '';

    private string $storageFile = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-mcp-analysis-' . uniqid('', true);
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

    /**
     * The fixture tree with KNOWN gaps planted:
     *   - clean:      complete, has a de variant, published, 2 days old
     *   - gappy:      missing the required `lead`, draft, 40 days old
     *   - dup-a:      shares its title with dup-b, draft, 35 days old
     *   - dup-b:      shares its title with dup-a, published, 10 days old
     *   - fresh:      complete, published, 2 days old
     * so: missing_fields reports exactly gappy; locale_gaps reports exactly
     * the four entries without a de variant; duplicates reports exactly the
     * "Shared Title" group; stale at days=5 reports exactly gappy, dup-a,
     * dup-b; the overview counts 3 published / 2 draft, 5 entries, de: 1.
     */
    private function seedContent(): void
    {
        $content = $this->dir . '/content';
        $this->write($content . '/collections/news/_config.yml', implode("\n", [
            'name: News',
            'template: news',
            'blueprint:',
            '  fields:',
            '    title:',
            '      type: text',
            '      label: Title',
            '      required: true',
            '    lead:',
            '      type: text',
            '      label: Lead',
            '      required: true',
            '    body:',
            '      type: markdown',
            '      label: Body',
            'revisions: true',
            '']),
        );
        $this->write($content . '/collections/news/2026-01-01.clean.md', "---\ntitle: Clean One\nlead: Lead one\nstatus: published\n---\n\nClean.\n");
        $this->write($content . '/collections/news/2026-01-01.clean.de.md', "---\ntitle: Sauber Eins\nlead: Lead eins\n---\n\nSauber.\n");
        $this->write($content . '/collections/news/2026-01-02.gappy.md', "---\ntitle: Gappy Two\nstatus: draft\n---\n\nNo lead here.\n");
        $this->write($content . '/collections/news/2026-01-03.dup-a.md', "---\ntitle: Shared Title\nlead: Lead A\nstatus: draft\n---\n\nA.\n");
        $this->write($content . '/collections/news/2026-01-04.dup-b.md', "---\ntitle: Shared Title\nlead: Lead B\nstatus: published\n---\n\nB.\n");
        $this->write($content . '/collections/news/2026-01-05.fresh.md', "---\ntitle: Fresh\nlead: Lead F\nstatus: published\n---\n\nFresh.\n");
        // The planted ages (the stale report measures mtimes).
        touch($content . '/collections/news/2026-01-01.clean.md', time() - 2 * 86400);
        touch($content . '/collections/news/2026-01-02.gappy.md', time() - 40 * 86400);
        touch($content . '/collections/news/2026-01-03.dup-a.md', time() - 35 * 86400);
        touch($content . '/collections/news/2026-01-04.dup-b.md', time() - 10 * 86400);
        touch($content . '/collections/news/2026-01-05.fresh.md', time() - 2 * 86400);
        // The uploads: one image, one non-image — the alt report scans images.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $this->write($this->dir . '/uploads/sample.png', $png);
        $this->write($this->dir . '/uploads/notes.txt', "just text\n");
    }

    /** Mints a token for $userId (the seeded config's user) with $permissions. */
    private function mintToken(array $permissions, string $userId = 'admin', int $days = 30): string
    {
        $result = ApiTokenManager::create('mcp-analysis-test', $permissions, $days, $userId);
        return $result['plaintext'];
    }

    /**
     * A token that may actually read: the surface name plus the domain
     * permissions the reports check — the token scope bounds them too (even
     * for an admin-role user; MCP-02's least-privilege pin).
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
    private function call(string $tool, array $arguments, ?string $token): array
    {
        $server = [
            'HTTP_MCP_PROTOCOL_VERSION' => self::VERSION,
            'HTTP_MCP_METHOD' => 'tools/call',
            'HTTP_MCP_NAME' => $tool,
        ];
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

    /** The tool result of a successful call (the JSON-RPC envelope unwrapped). */
    private function resultOf(array $response): array
    {
        $this->assertSame(200, $response['status'], $response['raw']);
        $result = $response['body']['result'] ?? null;
        $this->assertIsArray($result, $response['raw']);
        $this->assertArrayNotHasKey('isError', $result, 'the call refused: ' . $response['raw']);
        return $result;
    }

    // ── the report tools, one by one ─────────────────────

    public function testReportMissingFieldsPlantsExactlyTheGappyEntry(): void
    {
        $token = $this->mintReadToken();
        $result = $this->resultOf($this->call('report_missing_fields', ['collection' => 'news'], $token));

        $this->assertSame(
            [['slug' => 'gappy', 'title' => 'Gappy Two', 'fields' => ['lead']]],
            $result['missing'],
            'only the entry missing its required lead is reported'
        );
        // Criterion 2: the report names its own scope.
        $this->assertSame('news', $result['scope']['collection']);
        $this->assertSame('en', $result['scope']['locale'], 'the scanned locale is named, never implicit');
        $this->assertSame(1, $result['pagination']['total']);
    }

    public function testReportMissingFieldsNamesTheRequestedLocale(): void
    {
        $token = $this->mintReadToken();
        $result = $this->resultOf($this->call(
            'report_missing_fields',
            ['collection' => 'news', 'locale' => 'de'],
            $token
        ));

        $this->assertSame('de', $result['scope']['locale']);
        // The house fallback: gappy has no de variant — its default variant
        // answers, and it is still missing the lead.
        $this->assertSame(
            [['slug' => 'gappy', 'title' => 'Gappy Two', 'fields' => ['lead']]],
            $result['missing']
        );
    }

    public function testReportMissingAltTextsNamesTheAbsentStore(): void
    {
        $token = $this->mintReadToken();
        $result = $this->resultOf($this->call('report_missing_alt_texts', [], $token));

        // No media-metadata store exists (measured, MCP-03): every image
        // reports as missing alt, title and alt null — and the scope says why.
        $this->assertSame('absent', $result['scope']['mediaMetadataStore']);
        $this->assertSame(
            [['file' => 'sample.png', 'title' => null, 'alt' => null]],
            $result['missing'],
            'images only — the non-image file is not media for an alt text'
        );
        $this->assertSame(1, $result['pagination']['total']);
    }

    public function testReportLocaleGapsPlantsExactlyTheMissingVariants(): void
    {
        $token = $this->mintReadToken();
        $result = $this->resultOf($this->call('report_locale_gaps', ['collection' => 'news'], $token));

        // clean has its de variant; the other four entries are en-only.
        $slugs = array_column($result['gaps'], 'slug');
        $this->assertSame([
            'dup-a',
            'dup-b',
            'fresh',
            'gappy',
        ], $slugs);
        $this->assertSame(['en'], $result['gaps'][0]['presentLocales']);
        $this->assertSame(['de'], $result['gaps'][0]['missingLocales']);
        // Criterion 2: the report names its comparison universe.
        $this->assertSame('news', $result['scope']['collection']);
        $this->assertSame(['en', 'de'], $result['scope']['availableLocales']);
        $this->assertSame('en', $result['scope']['defaultLocale']);
    }

    public function testReportLocaleGapsRefusesAnUnavailableDefaultLocale(): void
    {
        $token = $this->mintReadToken();
        $response = $this->call(
            'report_locale_gaps',
            ['collection' => 'news', 'defaultLocale' => 'fr'],
            $token
        );

        $this->assertSame(400, $response['status'], $response['raw']);
    }

    public function testReportStaleEntriesPlantsExactlyTheOldMtimes(): void
    {
        $token = $this->mintReadToken();
        $result = $this->resultOf($this->call(
            'report_stale_entries',
            ['collection' => 'news', 'days' => 5],
            $token
        ));

        // Planted ages: gappy 40d, dup-a 35d, dup-b 10d stale; clean/fresh 2d.
        $rows = $result['stale'];
        $this->assertSame(
            ['dup-a', 'dup-b', 'gappy'],
            array_column($rows, 'slug')
        );
        // Sorted by slug: dup-a (35d), dup-b (10d), gappy (40d).
        $this->assertGreaterThanOrEqual(34, $rows[2]['ageDays'], 'the 40-day file reads as ~40 days old');
        $this->assertLessThanOrEqual(41, $rows[2]['ageDays']);
        $this->assertStringContainsString('T', $rows[2]['updatedAt'], 'updatedAt is the ISO 8601 mtime');
        // Criterion 2: the report names its threshold.
        $this->assertSame(5, $result['scope']['days']);
        $this->assertSame('news', $result['scope']['collection']);
    }

    public function testReportStaleEntriesPaginatesUnderTheHardCap(): void
    {
        $token = $this->mintReadToken();
        $first = $this->resultOf($this->call(
            'report_stale_entries',
            ['collection' => 'news', 'days' => 5, 'limit' => 2, 'page' => 1],
            $token
        ));

        $this->assertCount(2, $first['stale']);
        $this->assertTrue($first['pagination']['has_more'], 'a sampled report says so');
        $this->assertSame(3, $first['pagination']['total']);

        $second = $this->resultOf($this->call(
            'report_stale_entries',
            ['collection' => 'news', 'days' => 5, 'limit' => 2, 'page' => 2],
            $token
        ));
        $this->assertCount(1, $second['stale']);
        $this->assertFalse($second['pagination']['has_more']);
    }

    public function testReportStaleEntriesRefusesAMissingOrNonPositiveThreshold(): void
    {
        $token = $this->mintReadToken();

        $missing = $this->call('report_stale_entries', ['collection' => 'news'], $token);
        $this->assertSame(400, $missing['status'], $missing['raw']);

        $zero = $this->call('report_stale_entries', ['collection' => 'news', 'days' => 0], $token);
        $this->assertSame(400, $zero['status'], $zero['raw']);

        $negative = $this->call('report_stale_entries', ['collection' => 'news', 'days' => -5], $token);
        $this->assertSame(400, $negative['status'], $negative['raw']);
    }

    public function testReportDuplicatesPlantsExactlyTheSharedTitle(): void
    {
        $token = $this->mintReadToken();
        $result = $this->resultOf($this->call('report_duplicates', ['collection' => 'news'], $token));

        $this->assertSame([
            ['field' => 'title', 'value' => 'Shared Title', 'slugs' => [
                'dup-a',
                'dup-b',
            ]],
        ], $result['duplicates']);
        $this->assertSame('news', $result['scope']['collection']);
    }

    public function testCollectionOverviewCountsStatusesAndLocales(): void
    {
        $token = $this->mintReadToken();
        $result = $this->resultOf($this->call('collection_overview', ['collection' => 'news'], $token));

        $this->assertSame('news', $result['collection']);
        $this->assertSame(['draft' => 2, 'published' => 3], $result['counts']['byStatus']);
        $this->assertSame(['en' => 5, 'de' => 1], $result['counts']['byLocale']);
        $this->assertSame(5, $result['counts']['total']);
        $this->assertSame('news', $result['scope']['collection']);
    }

    // ── criterion 3: the permission rule is MCP-03's ─────

    public function testAReportWithoutTheDomainPermissionIsRefusedByName(): void
    {
        // The surface name alone does not read: the entry reports check
        // entry.view through the same intersection as the panel.
        $token = $this->mintToken(['mcp.read']);
        $response = $this->call('report_missing_fields', ['collection' => 'news'], $token);

        $this->assertSame(403, $response['status'], $response['raw']);
        $this->assertStringContainsString('report_missing_fields', $response['raw']);
        $this->assertStringContainsString('entry.view', $response['raw']);
    }

    public function testTheMediaReportChecksItsOwnDomain(): void
    {
        // The alt report reads media, not entries: file.view gates it — a
        // caller holding entry.view but not file.view is refused, not given
        // an empty report (criterion 3: refused, not filtered silently).
        $token = $this->mintToken(['mcp.read', 'entry.view']);
        $response = $this->call('report_missing_alt_texts', [], $token);

        $this->assertSame(403, $response['status'], $response['raw']);
        $this->assertStringContainsString('file.view', $response['raw']);
    }

    public function testAWriteScopedTokenGetsNoReports(): void
    {
        // Criterion 3, the surface direction: a draft-write-scoped token
        // without mcp.read is refused if it calls a report by name.
        $token = $this->mintToken(['mcp.draft.write']);
        $response = $this->call('collection_overview', ['collection' => 'news'], $token);

        $this->assertSame(403, $response['status'], $response['raw']);
    }

    public function testToolsListAnswersTheFullSliceToAReadToken(): void
    {
        // The ops row's verification: the catalog slice is assertable from
        // tools/list — read token in, the §4 + §5 names out.
        $token = $this->mintReadToken();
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
}