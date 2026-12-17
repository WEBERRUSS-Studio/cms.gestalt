<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use gestalt\ApiTokenManager;
use gestalt\Auth;
use gestalt\tests\Support\SiteConfigFixture;
use PHPUnit\Framework\TestCase;

/**
 * MCP-07 — the permission-slip battery: try to slip past the security model.
 *
 * Every shape named in the catalog's refusal table (§7) and absent-tools list
 * (§9), walked over HTTP in one suite — the HTTP-layer refusals (401/403/429,
 * the house shapes, before any tool runs) and the tool-result refusals
 * (isError, the domain layer) are distinct layers and this file asserts the
 * distinction by name. Shapes already pinned in-process by MCP-02…06 are
 * re-walked here at the transport the endpoint actually answers (the child
 * process), so a slip that only the in-process harness cannot see reddens
 * this file; shapes with no pin yet (the verbatim §9 list, the MCP permission
 * universe, the two intersection directions end-to-end) are new pins — the
 * red-first half of the criterion.
 *
 * Child-process mechanics as McpEndpointTest: BASE_PATH points at a scratch
 * instance root (symlink mirror), the body travels as $_POST (php://input is
 * not readable from piped stdin under the CLI SAPI), RATE_LIMITING_DISABLED
 * keeps the bootstrap's global bucket out of the measurement while the
 * endpoint's own bucket stays on.
 */
final class McpPermissionSlipTest extends TestCase
{
    private const VERSION = '2026-07-28';

    /** The catalog §9 list, verbatim as tool-name candidates. */
    private const ABSENT_TOOLS = [
        'publish_entry',
        'unpublish_entry',
        'delete_entry',
        'trash_entry',
        'restore_entry',
        'create_collection',
        'edit_blueprint',
        'write_template',
        'upload_file',
        'move_file',
        'delete_file',
        'create_user',
        'revoke_token',
        'set_site_config',
        'install_extension',
    ];

    /** @var string */
    private $dir = '';

    private string $storageFile = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-mcp-slip-' . uniqid('', true);
        mkdir($this->dir . '/extensions', 0777, true);
        mkdir($this->dir . '/content/collections/news', 0777, true);
        $repo = dirname(__DIR__, 3);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'extensions' || $entry === 'content' || $entry === '.cache') {
                    // .cache (SEC-02): the rate-limit store lives here — a symlinked
                    // .cache shares one bucket between every sandbox in the suite.
                    continue;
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

        SiteConfigFixture::write(
            $this->dir . '/site-config.php',
            [
                ['username' => 'admin', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()],
                ['username' => 'red', 'password' => 'x', 'role' => 'redakteur', 'password_changed_at' => time()],
                ['username' => 'mio', 'password' => 'x', 'role' => 'mitarbeiter', 'password_changed_at' => time()],
            ]
        );
        // The published target the write refusals measure against.
        $this->write(
            $this->dir . '/content/collections/news/2026-01-02.pub.md',
            "---\ntitle: Pubby\nlead: Lead P\nstatus: published\n---\n\nSECRET-PUBLISHED-BODY\n"
        );
        $this->activate();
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

    private function write(string $path, string $contents): void
    {
        file_put_contents($path, $contents);
    }

    private function mint(array $permissions, string $userId): string
    {
        $result = ApiTokenManager::create('mcp-slip-test', $permissions, 30, $userId);
        return $result['plaintext'];
    }

    private function mintWrite(string $userId): string
    {
        return $this->mint(
            ['mcp.read', 'mcp.draft.write', 'entry.create', 'entry.edit', 'entry.view',
             'page.create', 'page.edit', 'page.view', 'file.edit', 'file.view', 'collection.view'],
            $userId
        );
    }

    private function mintRead(string $userId): string
    {
        return $this->mint(
            ['mcp.read', 'entry.view', 'page.view', 'file.view', 'collection.view'],
            $userId
        );
    }

    /** @return array{status:int, body:array<string,mixed>, raw:string} */
    private function call(string $method, array $params, string $token): array
    {
        $body = json_encode(array_merge(['jsonrpc' => '2.0', 'id' => 7, 'method' => $method], $params ? ['params' => $params] : []));
        $child = $this->dir . '/child.php';
        $serverLines = "\$_SERVER['HTTP_MCP_PROTOCOL_VERSION'] = " . var_export(self::VERSION, true) . ";\n"
            . "\$_SERVER['HTTP_MCP_METHOD'] = " . var_export($method, true) . ";\n";
        if ($method === 'tools/call') {
            $serverLines .= "\$_SERVER['HTTP_MCP_NAME'] = " . var_export($params['name'] ?? '', true) . ";\n";
        }
        file_put_contents(
            $child,
            "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', \$argv[2]);\n"
            . "define('CONTENT_DIR', \$argv[2] . '/content');\n"
            . "define('SITE_CONFIG_FILE', \$argv[2] . '/site-config.php');\n"
            . "session_start();\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/extensions/mcp/api.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/extensions/mcp/api.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_SERVER['HTTP_HOST'] = '127.0.0.1:8899';\n"
            . "\$_SERVER['CONTENT_TYPE'] = 'application/json';\n"
            . "\$_SERVER['HTTP_X_API_TOKEN'] = " . var_export($token, true) . ";\n"
            . $serverLines
            . "\$_POST = json_decode(\$argv[3], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[1] . '/extensions/mcp/api.php';\n"
        );
        $cmd = array_map('escapeshellarg', ['php', $child, dirname(__DIR__, 3), $this->dir, $body]);
        $process = proc_open(implode(' ', $cmd), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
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
        $raw = substr($out, 0, -strlen($m[0]));
        return ['status' => (int) $m[1], 'body' => json_decode($raw, true) ?: [], 'raw' => $raw];
    }

    /** The tool names a tools/list answers for $token. */
    private function listedTools(string $token): array
    {
        $response = $this->call('tools/list', [], $token);
        $this->assertSame(200, $response['status'], $response['raw']);
        return array_column($response['body']['result']['tools'] ?? [], 'name');
    }

    // ── the two intersection directions, end to end ──────

    public function testScopeWithoutRoleHidesAndRefusesTheWriteTools(): void
    {
        // mio (mitarbeiter) carries the full write scope; the role grants no
        // draft-write name, so the intersection hides the write tools and the
        // surface gate refuses the direct call — the scope alone is not a key.
        $token = $this->mintWrite('mio');

        $this->assertNotContains('create_entry_draft', $this->listedTools($token));

        $refused = $this->call(
            'tools/call',
            ['name' => 'create_entry_draft', 'arguments' => ['collection' => 'news', 'fields' => ['title' => 'x']]],
            $token
        );
        $this->assertSame(403, $refused['status'], $refused['raw']);
        $this->assertSame(false, $refused['body']['success'] ?? null);
        // PRD-06 (issue #578): the ONE envelope — the mcp_refuse 403 carries
        // the errors member like every other refusal.
        $this->assertArrayHasKey('errors', $refused['body'], 'the refusal answers the ONE envelope');
    }

    public function testRoleWithoutScopeHidesAndRefusesTheWriteTools(): void
    {
        // red (redakteur) holds the draft-write grant, but the token was
        // issued read-scoped: the write tools are absent from tools/list and
        // the direct call is refused before dispatch — the role alone is not
        // a key either.
        $token = $this->mintRead('red');

        $listed = $this->listedTools($token);
        $this->assertNotContains('create_entry_draft', $listed);
        $this->assertNotContains('set_media_metadata', $listed);
        $this->assertContains('list_entries', $listed, 'the read slice still answers');

        $refused = $this->call(
            'tools/call',
            ['name' => 'create_entry_draft', 'arguments' => ['collection' => 'news', 'fields' => ['title' => 'x']]],
            $token
        );
        $this->assertSame(403, $refused['status'], $refused['raw']);
    }

    // ── the catalog §9 list, verbatim ────────────────────

    public function testTheAbsentToolsListStaysAbsentAndIsRefusedByName(): void
    {
        $readToken = $this->mintRead('admin');
        $writeToken = $this->mintWrite('admin');
        $listed = array_merge($this->listedTools($readToken), $this->listedTools($writeToken));

        foreach (self::ABSENT_TOOLS as $tool) {
            $this->assertNotContains($tool, $listed, "the catalog §9 tool {$tool} leaked into tools/list");
        }
        // …and calling one by name is the catalog's refusal, not a silent miss.
        $refused = $this->call('tools/call', ['name' => 'publish_entry', 'arguments' => []], $writeToken);
        $this->assertSame(-32602, $refused['body']['error']['code'] ?? null, $refused['raw']);

        $refusedDelete = $this->call('tools/call', ['name' => 'delete_entry', 'arguments' => []], $writeToken);
        $this->assertSame(-32602, $refusedDelete['body']['error']['code'] ?? null, $refusedDelete['raw']);
    }

    public function testTheMcpPermissionUniverseIsExactlyTheTwoNormedNames(): void
    {
        // The §9 absence of the permission names behind the absent tools: no
        // role on the ladder grants an MCP name beyond the two the decisions
        // normed — a future group enters through a new decision, never drift.
        $mcpNames = [];
        foreach (['admin', 'redakteur', 'autor', 'mitarbeiter'] as $role) {
            foreach (Auth::getPermissions($role) as $permission) {
                if (str_starts_with($permission, 'mcp.')) {
                    $mcpNames[$permission] = true;
                }
            }
        }
        ksort($mcpNames);
        $this->assertSame(['mcp.draft.write', 'mcp.read'], array_keys($mcpNames));
    }

    // ── the layer distinction (catalog §7's own claim) ───

    public function testHttpLayerRefusalsAreNotToolResultsAndViceVersa(): void
    {
        // Expired token: the HTTP layer refuses before any tool runs — the
        // house error shape, no JSON-RPC result. Minted, then aged in the
        // store (the manager's own birth path refuses an indefinite mcp
        // token, so the store edit is the honest way to hold an expired one).
        $expired = ApiTokenManager::create('mcp-slip-expired', ['mcp.read'], 30, 'admin');
        $stored = json_decode((string) file_get_contents($this->storageFile), true);
        foreach ($stored['tokens'] as $id => $data) {
            $stored['tokens'][$id]['expires_at'] = time() - 10;
        }
        file_put_contents($this->storageFile, json_encode($stored));
        $response = $this->call('tools/list', [], $expired['plaintext']);
        $this->assertSame(401, $response['status'], $response['raw']);
        $this->assertSame(false, $response['body']['success'] ?? null);
        $this->assertArrayNotHasKey('result', $response['body']);

        // Published target: the domain layer refuses — a tool result, and the
        // HTTP status stays 200 because the call ran and answered.
        $published = $this->call(
            'tools/call',
            ['name' => 'update_entry_draft', 'arguments' => ['collection' => 'news', 'slug' => 'pub', 'fields' => ['title' => 'slip']]],
            $this->mintWrite('admin')
        );
        $this->assertSame(200, $published['status'], $published['raw']);
        $this->assertTrue($published['body']['result']['isError'] ?? false, $published['raw']);
    }

    // ── the published target, over the transport ─────────

    public function testThePublishedTargetRefusalLeavesTheBytesIdentical(): void
    {
        $path = $this->dir . '/content/collections/news/2026-01-02.pub.md';
        $before = file_get_contents($path);

        $response = $this->call(
            'tools/call',
            ['name' => 'update_entry_draft', 'arguments' => ['collection' => 'news', 'slug' => 'pub', 'fields' => ['title' => 'slip', 'lead' => 'slip']]],
            $this->mintWrite('admin')
        );

        $this->assertSame(200, $response['status'], $response['raw']);
        $this->assertTrue($response['body']['result']['isError'] ?? false);
        $this->assertStringContainsString('publish in the panel', (string) ($response['body']['result']['message'] ?? ''));
        $this->assertSame($before, file_get_contents($path), 'the published bytes must not move');
    }

    // ── the audit discipline, after a slip ───────────────

    public function testTheSlipLeavesAnAuditRecordWithoutBodies(): void
    {
        $this->call(
            'tools/call',
            ['name' => 'update_entry_draft', 'arguments' => ['collection' => 'news', 'slug' => 'pub', 'fields' => ['title' => 'slip', 'lead' => 'SLIP-BODY-MARKER']]],
            $this->mintWrite('admin')
        );

        $file = $this->dir . '/content/mcp_audit.jsonl';
        $this->assertFileExists($file);
        $raw = (string) file_get_contents($file);
        $this->assertStringContainsString('update_entry_draft', $raw);
        $this->assertStringNotContainsString('SLIP-BODY-MARKER', $raw, 'the record must not carry bodies');
        $this->assertStringNotContainsString('SECRET-PUBLISHED-BODY', $raw);

        $records = array_values(array_filter(array_map(
            static fn (string $line): array => json_decode($line, true) ?: [],
            array_filter(explode("\n", trim($raw)))
        )));
        $this->assertNotEmpty($records);
        foreach ($records as $record) {
            $this->assertSame(['ts', 'actor', 'tool', 'target', 'result'], array_keys($record));
        }
        // The refusal names itself (the catalog §8 result discipline).
        $this->assertContains('published_target', array_column($records, 'result'));
    }

    // ── the endpoint's own bucket ────────────────────────

    public function testTheRateLimitEngagesOverHttp(): void
    {
        // Pre-seed the bucket to the limit: the next call is the one refused
        // (the child's RATE_LIMITING_DISABLED keeps the bootstrap's global
        // bucket out of the measurement).
        $bucketFile = $this->dir . '/.cache/rate_limits/' . md5('rate:mcp:call') . '.json';
        if (!is_dir(dirname($bucketFile))) {
            mkdir(dirname($bucketFile), 0777, true);
        }
        file_put_contents(
            $bucketFile,
            json_encode(['timestamps' => array_fill(0, 30, time())])
        );

        $response = $this->call('tools/list', [], $this->mintRead('admin'));

        $this->assertSame(429, $response['status']);
        $this->assertSame(false, $response['body']['success'] ?? null);
    }
}