<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use gestalt\ApiTokenManager;
use gestalt\tests\Support\SiteConfigFixture;
use PHPUnit\Framework\TestCase;

/**
 * The MCP draft-write tools through the endpoint (MCP-05, catalog §6) — behaviour.
 *
 * Child-process mechanics as McpReadToolsTest: BASE_PATH points at a scratch
 * instance root (symlink mirror) before the bootstrap's guarded define, so
 * nothing a request writes lands in the repository (decisions 0014/0016). The
 * fixture plants a draft and a published entry, a page and an upload — and
 * the pins measure the invariant at the seam: an MCP write never changes
 * published content in place (criterion 2, proven byte-identical, not
 * asserted), drafts stay drafts, validation answers the panel's errors, the
 * revision the write created is reported (criterion 3), and every call is
 * audit-logged with names and ids only — never bodies (criterion 4, catalog
 * §8).
 */
final class McpDraftWriteTest extends TestCase
{
    private const VERSION = '2026-07-28';

    /** @var string */
    private $dir = '';

    private string $storageFile = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-mcp-draft-' . uniqid('', true);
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

    // ── harness (as McpReadToolsTest) ────────────────────

    private function activate(): void
    {
        file_put_contents(
            $this->dir . '/extensions/.settings.json',
            json_encode(['mcp' => ['activated' => true]])
        );
    }

    private function seedConfig(): void
    {
        SiteConfigFixture::write(
            $this->dir . '/site-config.php',
            [
                ['username' => 'admin', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()],
                ['username' => 'anna', 'password' => 'x', 'role' => 'redakteur', 'password_changed_at' => time()],
            ],
            [
                'locale' => [
                    'available_locales' => ['en', 'de'],
                    'default_locale' => 'en',
                    'display_names' => ['en' => 'English', 'de' => 'German'],
                ],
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
     * The fixture: a draft and a published entry (the published target's
     * bytes are the byte-identical proof), a page, an upload. The planted
     * body text is the audit's "never bodies" probe.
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
        $this->write($content . '/collections/news/2026-01-01.draft.md', "---\ntitle: Drafty\nlead: Lead D\nstatus: draft\n---\n\nSECRET-DRAFT-BODY\n");
        $this->write($content . '/collections/news/2026-01-02.pub.md', "---\ntitle: Pubby\nlead: Lead P\nstatus: published\n---\n\nSECRET-PUBLISHED-BODY\n");
        $this->write($content . '/01.home/index.md', "---\ntitle: Home\n---\n\nHome.\n");
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $this->write($this->dir . '/uploads/sample.png', $png);
    }

    private function mintToken(array $permissions, string $userId = 'admin', int $days = 30): string
    {
        $result = ApiTokenManager::create('mcp-draft-test', $permissions, $days, $userId);
        return $result['plaintext'];
    }

    /** A write-scoped token: the surface name plus the domains the tools check. */
    private function mintWriteToken(string $userId = 'admin'): string
    {
        return $this->mintToken(
            ['mcp.read', 'mcp.draft.write', 'entry.create', 'entry.edit', 'entry.view',
             'page.create', 'page.edit', 'page.view', 'file.edit', 'file.view', 'collection.view'],
            $userId
        );
    }

    /** A read-only token: no mcp.draft.write, no write domains. */
    private function mintReadToken(string $userId = 'admin'): string
    {
        return $this->mintToken(
            ['mcp.read', 'entry.view', 'page.view', 'file.view', 'collection.view'],
            $userId
        );
    }

    /**
     * @param array<string,mixed> $arguments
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

    private function resultOf(array $response): array
    {
        $this->assertSame(200, $response['status'], $response['raw']);
        $result = $response['body']['result'] ?? null;
        $this->assertIsArray($result, $response['raw']);
        $this->assertArrayNotHasKey('isError', $result, 'the call refused: ' . $response['raw']);
        return $result;
    }

    private function entryPath(string $filename): string
    {
        return $this->dir . '/content/collections/news/' . $filename;
    }

    private function auditRecords(): array
    {
        $file = $this->dir . '/content/mcp_audit.jsonl';
        if (!is_file($file)) {
            return [];
        }
        $records = [];
        foreach (preg_split('/\R/', trim((string) file_get_contents($file))) ?: [] as $line) {
            if ($line === '') {
                continue;
            }
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $records[] = $decoded;
            }
        }
        return $records;
    }

    // ── criterion 1 + 2: the draft-write round trip ─────

    public function testCreateEntryDraftIsBornDraftAndRoundTrips(): void
    {
        $token = $this->mintWriteToken();
        $result = $this->resultOf($this->call('create_entry_draft', [
            'collection' => 'news',
            'fields' => ['title' => 'Agent One', 'lead' => 'Lead A'],
            'body' => 'The agent body.',
        ], $token));

        $this->assertSame('draft', $result['entry']['status'], 'creating is always born draft');
        $this->assertNotEmpty($result['entry']['slug']);

        // The panel read path sees the same draft (the round trip): get_entry
        // rides the module's read seam — the same one the panel's API uses.
        $read = $this->resultOf($this->call('get_entry', [
            'collection' => 'news',
            'slug' => $result['entry']['slug'],
        ], $this->mintReadToken()));
        $this->assertSame('Agent One', $read['title']);
        $this->assertSame('draft', $read['status']);
        $this->assertSame('The agent body.', $read['body']);
    }

    public function testCreateEntryDraftRefusesInvalidFieldsWithThePanelErrors(): void
    {
        $token = $this->mintWriteToken();
        $response = $this->call('create_entry_draft', [
            'collection' => 'news',
            'fields' => ['title' => 'No Lead'], // lead is required
        ], $token);

        // The panel's blueprint-validation shape: 422 with the field errors —
        // never coerced, never partially saved.
        $this->assertSame(422, $response['status'], $response['raw']);
        $this->assertStringContainsString('lead', $response['raw']);
        $files = glob($this->entryPath('2026-*no-lead*')) ?: [];
        $this->assertSame([], $files, 'the refused create wrote no file');
    }

    public function testUpdateEntryDraftStaysDraftAndReportsTheRevision(): void
    {
        $token = $this->mintWriteToken();
        $result = $this->resultOf($this->call('update_entry_draft', [
            'collection' => 'news',
            'slug' => 'draft',
            'fields' => ['lead' => 'Lead Updated'],
        ], $token));

        $this->assertSame('draft', $result['entry']['status'], 'updating a draft stays draft');
        // Criterion 3: the write reports the revision it created — the human
        // reviewer sees the agent's pass in the panel's revision history.
        $this->assertIsArray($result['revision'] ?? null, 'the revision head is reported');
        $this->assertGreaterThanOrEqual(1, $result['revision']['number']);

        // The write landed: the read path sees the updated field.
        $read = $this->resultOf($this->call('get_entry', ['collection' => 'news', 'slug' => 'draft'], $token));
        $this->assertSame('Lead Updated', $read['fields']['lead'] ?? null);
    }

    public function testUpdatePublishedEntryIsRefusedAndContentIsByteIdentical(): void
    {
        $token = $this->mintWriteToken();
        $before = hash_file('sha256', $this->entryPath('2026-01-02.pub.md'));

        $response = $this->call('update_entry_draft', [
            'collection' => 'news',
            'slug' => 'pub',
            'fields' => ['lead' => 'Hijacked'],
        ], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $result = $response['body']['result'] ?? [];
        $this->assertTrue($result['isError'] ?? false, 'the published target refuses as a tool result');
        $this->assertStringContainsString('publish in the panel', $result['message'] ?? '');

        // The invariant, proven: the published file is byte-identical.
        $this->assertSame($before, hash_file('sha256', $this->entryPath('2026-01-02.pub.md')));
        // And the audit names the refusal (criterion 4).
        $results = array_column($this->auditRecords(), 'result');
        $this->assertContains('published_target', $results);
    }

    public function testAStatusFieldNeverPublishesThroughMcp(): void
    {
        // Creating with a status field in fields: the write is born draft
        // regardless — a status field is not a publish switch (criterion 2).
        $token = $this->mintWriteToken();
        $result = $this->resultOf($this->call('create_entry_draft', [
            'collection' => 'news',
            'fields' => ['title' => 'Sneaky', 'lead' => 'L', 'status' => 'published'],
        ], $token));

        $this->assertSame('draft', $result['entry']['status']);
        $read = $this->resultOf($this->call('get_entry', ['collection' => 'news', 'slug' => $result['entry']['slug']], $token));
        $this->assertSame('draft', $read['status']);
    }

    // ── set_translation_draft ───────────────────────────

    public function testSetTranslationDraftCreatesADraftVariant(): void
    {
        $token = $this->mintWriteToken();
        $result = $this->resultOf($this->call('set_translation_draft', [
            'collection' => 'news',
            'slug' => 'draft',
            'locale' => 'de',
            'fields' => ['title' => 'Entwurf', 'lead' => 'Lead DE'],
        ], $token));

        $this->assertSame('de', $result['entry']['locale']);
        $this->assertSame('draft', $result['entry']['status'], 'a locale variant is born draft');
        $this->assertFileExists($this->entryPath('2026-01-01.draft.de.md'));

        // The variant reads back in its locale: the module's locale view
        // resolves listings to the base entry (pinned — MCP-03's read test),
        // so the variant is proven at the bytes the write seam produced.
        $this->assertSame('Entwurf', $result['entry']['title']);
        $this->assertFileExists($this->entryPath('2026-01-01.draft.de.md'));
        $variantBytes = (string) file_get_contents($this->entryPath('2026-01-01.draft.de.md'));
        $this->assertStringContainsString('title: Entwurf', $variantBytes);
        $this->assertStringContainsString('status: draft', $variantBytes);
    }

    public function testSetTranslationDraftUpsertsADraftVariant(): void
    {
        $token = $this->mintWriteToken();
        $this->resultOf($this->call('set_translation_draft', [
            'collection' => 'news', 'slug' => 'draft', 'locale' => 'de',
            'fields' => ['title' => 'Entwurf', 'lead' => 'L1'],
        ], $token));
        $second = $this->resultOf($this->call('set_translation_draft', [
            'collection' => 'news', 'slug' => 'draft', 'locale' => 'de',
            'fields' => ['title' => 'Entwurf Zwei', 'lead' => 'L2'],
        ], $token));

        $this->assertSame('draft', $second['entry']['status']);
        $this->assertSame('Entwurf Zwei', $second['entry']['title']);
        $variantBytes = (string) file_get_contents($this->entryPath('2026-01-01.draft.de.md'));
        $this->assertStringContainsString('title: Entwurf Zwei', $variantBytes);
        $this->assertStringContainsString('lead: L2', $variantBytes);
        // The base rides untouched — revising a variant never touches it.
        $baseBytes = (string) file_get_contents($this->entryPath('2026-01-01.draft.md'));
        $this->assertStringContainsString('title: Drafty', $baseBytes);
    }

    public function testUpdateEntryDraftWithLocaleTargetsTheVariantNotTheBase(): void
    {
        // The regression pin: the module's locale view answers the BASE for
        // any locale — a variant-targeted update must load the variant
        // directly, or it would silently overwrite the base.
        $token = $this->mintWriteToken();
        $this->resultOf($this->call('set_translation_draft', [
            'collection' => 'news', 'slug' => 'draft', 'locale' => 'de',
            'fields' => ['title' => 'Entwurf', 'lead' => 'L'],
        ], $token));
        $baseBefore = hash_file('sha256', $this->entryPath('2026-01-01.draft.md'));

        $result = $this->resultOf($this->call('update_entry_draft', [
            'collection' => 'news', 'slug' => 'draft', 'locale' => 'de',
            'fields' => ['lead' => 'Lead DE Updated'],
        ], $token));

        $this->assertSame('de', $result['entry']['locale']);
        $this->assertSame('draft', $result['entry']['status']);
        $variantBytes = (string) file_get_contents($this->entryPath('2026-01-01.draft.de.md'));
        $this->assertStringContainsString('lead: Lead DE Updated', $variantBytes);
        // The base is byte-identical — a variant target never touches it.
        $this->assertSame($baseBefore, hash_file('sha256', $this->entryPath('2026-01-01.draft.md')));
    }

    public function testUpdateEntryDraftRefusesAMissingVariant(): void
    {
        // A locale target naming a variant that does not exist is not found
        // by name — never silently applied to the base, never writing a file.
        $token = $this->mintWriteToken();
        $baseBefore = hash_file('sha256', $this->entryPath('2026-01-01.draft.md'));
        $response = $this->call('update_entry_draft', [
            'collection' => 'news', 'slug' => 'draft', 'locale' => 'de',
            'fields' => ['lead' => 'no variant here'],
        ], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $result = $response['body']['result'] ?? [];
        $this->assertTrue($result['isError'] ?? false);
        $this->assertStringContainsString('not found: draft.de', $result['message'] ?? '');
        $this->assertFileDoesNotExist($this->entryPath('2026-01-01.draft.de.md'));
        $this->assertSame($baseBefore, hash_file('sha256', $this->entryPath('2026-01-01.draft.md')));
    }

    public function testSetTranslationDraftLeavesAPublishedBaseUntouched(): void
    {
        // The invariant holds for the translation too: the base file (the
        // published content) is byte-identical; the variant is born draft.
        $token = $this->mintWriteToken();
        $before = hash_file('sha256', $this->entryPath('2026-01-02.pub.md'));
        $result = $this->resultOf($this->call('set_translation_draft', [
            'collection' => 'news', 'slug' => 'pub', 'locale' => 'de',
            'fields' => ['title' => 'Pubby DE', 'lead' => 'Lead DE'],
        ], $token));

        $this->assertSame('draft', $result['entry']['status']);
        $this->assertSame($before, hash_file('sha256', $this->entryPath('2026-01-02.pub.md')));
    }

    public function testSetTranslationDraftRefusesABadLocale(): void
    {
        $token = $this->mintWriteToken();

        $unavailable = $this->call('set_translation_draft', [
            'collection' => 'news', 'slug' => 'draft', 'locale' => 'fr',
        ], $token);
        $this->assertSame(400, $unavailable['status'], $unavailable['raw']);

        $default = $this->call('set_translation_draft', [
            'collection' => 'news', 'slug' => 'draft', 'locale' => 'en',
        ], $token);
        $this->assertSame(400, $default['status'], 'the default locale carries the base entry');
    }

    public function testSetTranslationDraftRefusesInvalidFields(): void
    {
        // Criterion 1 for the translation path too: the blueprint validates
        // exactly as the panel path — and the refusal lands BEFORE the clone
        // seam writes, so a refused variant leaves no file behind.
        $token = $this->mintWriteToken();
        $response = $this->call('set_translation_draft', [
            'collection' => 'news', 'slug' => 'draft', 'locale' => 'de',
            'fields' => ['title' => ''], // the required field, emptied
        ], $token);

        $this->assertSame(422, $response['status'], $response['raw']);
        $this->assertFileDoesNotExist(
            $this->entryPath('2026-01-01.draft.de.md'),
            'the refused variant wrote no file'
        );
    }

    public function testSetTranslationDraftRefusesAPublishedVariant(): void
    {
        // The published-target rule holds for variants too: an EXISTING
        // published variant is a published target — refused by name, its
        // bytes byte-identical. (The base being published is a different
        // matter — the new variant is born draft, proven elsewhere.)
        $token = $this->mintWriteToken();
        $this->write($this->entryPath('2026-01-01.draft.de.md'), "---\ntitle: Pub DE\nlead: L\nstatus: published\n---\n\nSECRET-DE-BODY\n");
        $before = hash_file('sha256', $this->entryPath('2026-01-01.draft.de.md'));

        $response = $this->call('set_translation_draft', [
            'collection' => 'news', 'slug' => 'draft', 'locale' => 'de',
            'fields' => ['title' => 'Hijacked'],
        ], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $result = $response['body']['result'] ?? [];
        $this->assertTrue($result['isError'] ?? false, 'the published variant refuses as a tool result');
        $this->assertStringContainsString('publish in the panel', $result['message'] ?? '');
        $this->assertSame($before, hash_file('sha256', $this->entryPath('2026-01-01.draft.de.md')));
        $results = array_column($this->auditRecords(), 'result');
        $this->assertContains('published_target', $results);
    }

    // ── the page tools ──────────────────────────────────

    public function testPageDraftCreateAndUpdateRoundTrip(): void
    {
        $token = $this->mintWriteToken();
        $created = $this->resultOf($this->call('create_page_draft', [
            'slug' => 'agent-page',
            'title' => 'Agent Page',
        ], $token));
        $this->assertSame('agent-page', $created['page']['slug']);
        // Pages declare no publish state (measured: no status in the model,
        // the panel or the frontend) — the result says null, not a fiction.
        $this->assertArrayHasKey('status', $created['page']);

        // MCP-08 — the actual return pairs with the catalogue's row: the
        // row is complete (no "…"), so its keys ARE the result's keys, and
        // the status is null as the row now says.
        $catalog = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/mcp-tool-catalog.md');
        $this->assertMatchesRegularExpression(
            '/^\|\s*`create_page_draft`\s*\|[^|]*\|\s*`\{ page: \{ .+? \} \}`/m',
            $catalog,
            'the catalogue\'s create_page_draft row moved — re-tell this pairing'
        );
        preg_match('/^\|\s*`create_page_draft`\s*\|[^|]*\|\s*`\{ page: \{ (.+?) \} \}`/m', $catalog, $cm);
        $promised = array_map(
            static fn (string $part): string => trim(preg_split('/\s*:\s*/', trim($part))[0]),
            array_filter(array_map('trim', explode(',', $cm[1])))
        );
        sort($promised);
        $actual = array_keys($created['page']);
        sort($actual);
        $this->assertSame($promised, $actual, 'the create_page_draft result pairs with the catalogue row');
        $this->assertNull($created['page']['status'], 'no publish state — null, not a fiction');

        $updated = $this->resultOf($this->call('update_page_draft', [
            'slug' => 'agent-page',
            'title' => 'Renamed Page',
        ], $token));
        $this->assertSame('agent-page', $updated['page']['slug']);

        // The read path sees both acts.
        $read = $this->resultOf($this->call('get_page', ['slug' => 'agent-page'], $token));
        $this->assertSame('Renamed Page', $read['title']);
    }

    public function testCreatePageDraftRefusesALeftoverDirectory(): void
    {
        // The panel create path's duplicate gate (409), mirrored seam for
        // seam: a numbered directory already in the tree refuses the create
        // rather than nesting or overwriting it. A leftover (no content file)
        // is invisible to the page scan — which requires one — so the prefix
        // collides and the gate answers. The panel path carries the identical
        // gate (api/pages/create.php: is_dir on the computed prefix).
        $token = $this->mintWriteToken();
        mkdir($this->dir . '/content/02.dup-page', 0777, true);
        $response = $this->call('create_page_draft', [
            'slug' => 'dup-page', 'title' => 'Dup Two',
        ], $token);

        $this->assertSame(409, $response['status'], $response['raw']);
        $this->assertStringContainsString('already exists', $response['raw']);
        $this->assertFileDoesNotExist($this->dir . '/content/02.dup-page/index.md');
    }

    // ── set_media_metadata ──────────────────────────────

    public function testSetMediaMetadataLeavesFileBytesUntouched(): void
    {
        $token = $this->mintWriteToken();
        $before = hash_file('sha256', $this->dir . '/uploads/sample.png');
        $result = $this->resultOf($this->call('set_media_metadata', [
            'file' => 'sample.png',
            'alt' => 'A sunset over the harbour',
            'title' => 'Sunset',
        ], $token));

        $this->assertSame('sample.png', $result['media']['file']);
        $this->assertSame('A sunset over the harbour', $result['media']['alt']);
        $this->assertSame('Sunset', $result['media']['title']);
        // Metadata-only change: the file bytes are untouched.
        $this->assertSame($before, hash_file('sha256', $this->dir . '/uploads/sample.png'));

        // And the alt report now knows the image has its alt.
        $report = $this->resultOf($this->call('report_missing_alt_texts', [], $token));
        $this->assertSame([], $report['missing'], 'the image with alt is no longer missing');
    }

    public function testSetMediaMetadataRefusesAnUnknownFile(): void
    {
        $token = $this->mintWriteToken();
        $response = $this->call('set_media_metadata', ['file' => 'nope.png', 'alt' => 'x'], $token);

        $this->assertSame(200, $response['status'], $response['raw']);
        $result = $response['body']['result'] ?? [];
        $this->assertTrue($result['isError'] ?? false);
        $this->assertStringContainsString('nope.png', $result['message'] ?? '');
    }

    public function testSetMediaMetadataRefusesASymlinkEscapingUploads(): void
    {
        // The house path gate behind the cheap checks: a symlinked name that
        // resolves outside the uploads tree is refused, never written.
        $token = $this->mintWriteToken();
        symlink('/etc/hostname', $this->dir . '/uploads/escape.png');

        $response = $this->call('set_media_metadata', ['file' => 'escape.png', 'alt' => 'x'], $token);
        $this->assertSame(400, $response['status'], $response['raw']);
        $this->assertStringNotContainsString('escape.png', (string) @file_get_contents($this->dir . '/content/.media-meta.json'));
    }

    // ── criterion 4: the audit ──────────────────────────

    public function testAuditRecordsCallsWithoutBodies(): void
    {
        $token = $this->mintWriteToken();
        $this->resultOf($this->call('create_entry_draft', [
            'collection' => 'news',
            'fields' => ['title' => 'Audited', 'lead' => 'L', 'body' => 'not-a-body'],
            'body' => 'AUDIT-SECRET-BODY-TEXT',
        ], $token));
        $this->call('update_entry_draft', [
            'collection' => 'news', 'slug' => 'pub', 'fields' => ['lead' => 'x'],
        ], $token); // refused: published_target
        // A read call is audited too (criterion 4: read tools included).
        $this->resultOf($this->call('list_entries', ['collection' => 'news'], $this->mintReadToken()));

        $records = $this->auditRecords();
        $this->assertNotEmpty($records, 'the audit store carries records');

        $tools = array_column($records, 'tool');
        $this->assertContains('create_entry_draft', $tools);
        $this->assertContains('update_entry_draft', $tools);
        $this->assertContains('list_entries', $tools);

        foreach ($records as $record) {
            // The catalog §8 shape: actor, tool, target, result, timestamp.
            $this->assertArrayHasKey('ts', $record);
            $this->assertArrayHasKey('actor', $record);
            $this->assertArrayHasKey('tool', $record);
            $this->assertArrayHasKey('target', $record);
            $this->assertArrayHasKey('result', $record);
            $this->assertSame('admin', $record['actor'], 'the actor is the token user id');
            // Never bodies: the planted body text appears nowhere.
            $this->assertStringNotContainsString('AUDIT-SECRET-BODY-TEXT', json_encode($record));
        }

        $byTool = [];
        foreach ($records as $record) {
            $byTool[$record['tool']][] = $record['result'];
        }
        $this->assertContains('ok', $byTool['create_entry_draft']);
        $this->assertContains('published_target', $byTool['update_entry_draft']);
        $this->assertContains('ok', $byTool['list_entries']);
    }

    public function testAuditRecordsAPermissionRefusal(): void
    {
        // A call refused at the domain gate is audited with the refusal name.
        $token = $this->mintToken(['mcp.draft.write']); // no entry.create
        $this->call('create_entry_draft', ['collection' => 'news', 'fields' => []], $token);

        $results = array_column($this->auditRecords(), 'result');
        $this->assertContains('permission', $results);
    }

    // ── criterion 5: the permission rule ────────────────

    public function testAReadOnlyTokenSeesNoWriteTools(): void
    {
        $token = $this->mintReadToken();
        $response = $this->list($token);
        $this->assertSame(200, $response['status'], $response['raw']);
        $names = array_column($response['body']['result']['tools'] ?? [], 'name');
        foreach (['create_entry_draft', 'update_entry_draft', 'create_page_draft',
                  'update_page_draft', 'set_translation_draft', 'set_media_metadata'] as $writeTool) {
            $this->assertNotContains($writeTool, $names, $writeTool . ' is absent from a read-only list');
        }

        // And refused if called by name.
        $refused = $this->call('create_entry_draft', [
            'collection' => 'news', 'fields' => ['title' => 'x', 'lead' => 'y'],
        ], $token);
        $this->assertSame(403, $refused['status'], $refused['raw']);
    }

    public function testWriteToolsCheckTheirDomainPermission(): void
    {
        // mcp.draft.write alone does not write: the tool's domain permission
        // (entry.create here) gates the call through the same intersection.
        $token = $this->mintToken(['mcp.draft.write']);
        $response = $this->call('create_entry_draft', [
            'collection' => 'news', 'fields' => ['title' => 'x', 'lead' => 'y'],
        ], $token);

        $this->assertSame(403, $response['status'], $response['raw']);
        $this->assertStringContainsString('entry.create', $response['raw']);
    }

    public function testTheSurfaceGateRefusesBeforeTheDomainGate(): void
    {
        // 9a in front of 9b: a token holding the DOMAIN permission but not
        // the surface name (mcp.draft.write) never reaches a write tool —
        // the domain gate alone is not a write pass.
        $token = $this->mintToken(['mcp.read', 'entry.create']);
        $response = $this->call('create_entry_draft', [
            'collection' => 'news',
            'fields' => ['title' => 'Surface Gate', 'lead' => 'L', 'slug' => 'surface-gate'],
        ], $token);

        $this->assertSame(403, $response['status'], $response['raw']);
        $this->assertStringContainsString('mcp.draft.write', $response['raw']);
        $files = glob($this->entryPath('2026-*surface-gate*')) ?: [];
        $this->assertSame([], $files, 'the refused call wrote no file');
    }

    public function testAToolsListTokenSeesTheFullSlice(): void
    {
        $token = $this->mintWriteToken();
        $response = $this->list($token);
        $this->assertSame(200, $response['status'], $response['raw']);
        $names = array_column($response['body']['result']['tools'] ?? [], 'name');
        sort($names);
        $this->assertSame([
            'collection_overview', 'create_entry_draft', 'create_page_draft', 'get_entry',
            'get_globals', 'get_page', 'list_collections', 'list_entries', 'list_media',
            'list_pages', 'read_blueprint', 'report_duplicates', 'report_locale_gaps',
            'report_missing_alt_texts', 'report_missing_fields', 'report_stale_entries',
            'set_media_metadata', 'set_translation_draft', 'update_entry_draft', 'update_page_draft',
        ], $names);
    }

    // ── §9: the absent-tools list is unchanged ──────────

    public function testTheAbsentToolsListIsUnchangedAfterThisRow(): void
    {
        $token = $this->mintWriteToken();
        foreach (['publish_entry', 'delete_entry', 'trash_entry', 'restore_entry',
                  'upload_file', 'delete_file', 'create_collection', 'edit_blueprint'] as $absent) {
            $response = $this->call($absent, [], $token);
            $this->assertSame(400, $response['status'], $absent . ' refuses at -32602');
            $this->assertStringContainsString('-32602', $response['raw']);
        }
    }
}