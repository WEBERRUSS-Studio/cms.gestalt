<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use gestalt\ApiTokenManager;
use gestalt\tests\Support\SiteConfigFixture;
use PHPUnit\Framework\TestCase;

/**
 * extensions/mcp/api.php — the MCP endpoint skeleton, gated (MCP-02).
 *
 * Child-process mechanics as WebhookApiEndpointTest: BASE_PATH points at a
 * scratch instance root (symlink mirror) before the bootstrap's guarded
 * define, so nothing the request writes lands in the repository.
 * Two overrides the MCP endpoint needs and webhooks
 * did not: CONTENT_DIR (the token storage lives under it) and
 * SITE_CONFIG_FILE (the scratch config carries the token's bound user).
 *
 * What these pins measure, per the catalog's refusal-shapes table
 * (docs/mcp-tool-catalog.md §7): expired/revoked/unknown tokens fail with the
 * house error shape BEFORE any tool dispatch; a deactivated extension is
 * inert (404); the protocol version is refused by name; the permission gate
 * is the token-scope ∩ role intersection (MCP-03 widened the surface to any
 * MCP name — the per-tool gate is McpReadToolsTest's); the endpoint's own
 * rate-limit bucket answers 429. The registry landed with MCP-03: tools/list
 * answers the read slice, tools/call refuses unknown tools (-32602).
 */
final class McpEndpointTest extends TestCase
{
    private const VERSION = '2026-07-28';

    /** @var string */
    private $dir = '';

    private string $storageFile = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-mcp-api-' . uniqid('', true);
        mkdir($this->dir . '/extensions', 0777, true);
        mkdir($this->dir . '/content', 0777, true);
        $repo = dirname(__DIR__, 3);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.cache') {
                    // .cache (SEC-02): the rate-limit store lives here — a symlinked
                    // .cache shares one bucket between every sandbox in the suite.
                    continue;
            }
            if ($entry === 'extensions' || $entry === 'content') {
                continue; // real dirs created above (settings file / token storage)
            }
            if ($entry === 'core') {
                // Real dir with symlinked children, cache/ the one real leaf:
                // the endpoint's rate-limit bucket lives under BASE_PATH/core/
                // and must never write through a symlink into the repository
                // (scratch only).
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
        // The endpoint package is discovered from the scratch tree; the file
        // itself stays the repository's (the child requires it by path).
        symlink($repo . '/extensions/mcp', $this->dir . '/extensions/mcp');

        $this->storageFile = $this->dir . '/content/api_tokens.json';
        ApiTokenManager::setStoragePath($this->storageFile);
    }

    protected function tearDown(): void
    {
        ApiTokenManager::setStoragePath(null);
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    // ── harness ──────────────────────────────────────────

    /** Activates the mcp extension in the scratch settings file. */
    private function activate(bool $active = true): void
    {
        file_put_contents(
            $this->dir . '/extensions/.settings.json',
            json_encode(['mcp' => ['activated' => $active]])
        );
    }

    /** Seeds the scratch config and mints a token for $userId; returns the plaintext. */
    private function mintToken(array $permissions, string $userId = 'admin', int $days = 30): string
    {
        // password_changed_at: the bootstrap's forced-password-change gate
        // blocks every POST for a user without it (measured: the gate treats
        // a missing field as "default password") — token auth included.
        SiteConfigFixture::write(
            $this->dir . '/site-config.php',
            [[
                'username' => $userId,
                'password' => 'irrelevant-for-token-auth',
                'role' => $userId === 'admin' ? 'admin' : 'mitarbeiter',
                'password_changed_at' => time(),
            ]]
        );
        $result = ApiTokenManager::create('mcp-endpoint-test', $permissions, $days, $userId);
        return $result['plaintext'];
    }

    /**
     * Spawn one request at the endpoint.
     *
     * The body travels as $_POST, not STDIN: php://input is not readable
     * from a piped stdin under the CLI SAPI (measured) — the same transport
     * WebhookApiEndpointTest uses. The endpoint's form-transport fallback
     * reads it; a real SAPI's JSON body arrives through json() instead.
     *
     * @param array<string,mixed>|null $body JSON-RPC body
     * @param array<string,string> $server extra $_SERVER lines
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
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200) . \"\\nHEADERS:\" . json_encode(headers_list()); });\n"
            . "require \$argv[1] . '/extensions/mcp/api.php';\n"
        );

        $cmd = array_map('escapeshellarg', [
            'php', $child, dirname(__DIR__, 3), $this->dir, $body ?? '',
        ]);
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

        if (!preg_match('/\nSTATUS:(\d+)/', $out, $m, PREG_OFFSET_CAPTURE)) {
            $this->fail("the child produced no STATUS line: {$out}");
        }
        $rawBody = substr($out, 0, $m[0][1]);
        $headers = [];
        if (preg_match('/\nHEADERS:(.*)$/', $out, $hm) === 1) {
            $headers = json_decode($hm[1], true) ?: [];
        }
        return [
            'status' => (int) $m[1][0],
            'body' => json_decode($rawBody, true) ?: [],
            'raw' => $rawBody,
            'headers' => $headers,
        ];
    }

    /** A well-formed discover request as an MCP client sends it. */
    private function discoverBody(): string
    {
        return json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'server/discover',
        ]);
    }

    /** The version header every well-formed request carries. */
    private function versionHeader(): array
    {
        return ['HTTP_MCP_PROTOCOL_VERSION' => self::VERSION, 'HTTP_MCP_METHOD' => 'server/discover'];
    }

    // ── the gate chain, in catalog order ─────────────────

    public function testAnAnonymousRequestIsRefusedBeforeAnyDispatch(): void
    {
        $this->activate();
        $response = $this->spawn($this->discoverBody(), null, $this->versionHeader());

        $this->assertSame(401, $response['status']);
        $this->assertSame(false, $response['body']['success'] ?? null);
        $this->assertArrayNotHasKey(
            'jsonrpc',
            $response['body'],
            'a refusal at the HTTP layer never carries a JSON-RPC envelope — no dispatch happened'
        );
    }

    public function testAnExpiredTokenIsRefusedBeforeAnyDispatch(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read', 'mcp.draft.write']);
        $stored = json_decode(file_get_contents($this->storageFile), true);
        foreach ($stored['tokens'] as $id => $data) {
            $stored['tokens'][$id]['expires_at'] = time() - 10;
        }
        file_put_contents($this->storageFile, json_encode($stored));

        $response = $this->spawn($this->discoverBody(), $token, $this->versionHeader());

        $this->assertSame(401, $response['status']);
        $this->assertArrayNotHasKey('jsonrpc', $response['body']);
    }

    public function testARevokedTokenIsRefused(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read']);
        $stored = json_decode(file_get_contents($this->storageFile), true);
        $id = array_key_first($stored['tokens']);
        ApiTokenManager::revoke((string) $id);

        $response = $this->spawn($this->discoverBody(), $token, $this->versionHeader());

        $this->assertSame(401, $response['status']);
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $this->activate();
        $this->mintToken(['mcp.read']); // a real token exists — this is not it

        $response = $this->spawn($this->discoverBody(), str_repeat('0', 64), $this->versionHeader());

        $this->assertSame(401, $response['status']);
    }

    public function testADeactivatedExtensionIsInert(): void
    {
        // No settings file at all: discovered but never activated — the switch
        // contract (Decision 0019): deactivated = inert, 404, no hints.
        $token = $this->mintToken(['mcp.read']);

        $response = $this->spawn($this->discoverBody(), $token, $this->versionHeader());

        $this->assertSame(404, $response['status']);
    }

    public function testDiscoverAnswersTheCapabilityDocument(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read', 'mcp.draft.write']);

        $response = $this->spawn($this->discoverBody(), $token, $this->versionHeader());

        $this->assertSame(200, $response['status'], $response['raw']);
        $this->assertSame('2.0', $response['body']['jsonrpc'] ?? null);
        $result = $response['body']['result'] ?? [];
        $this->assertSame(self::VERSION, $result['protocolVersion'] ?? null);
        $this->assertArrayHasKey('tools', $result['capabilities'] ?? []);
        $this->assertNotEmpty($result['serverInfo']['name'] ?? '');
    }

    public function testToolsListAnswersTheReadToolgroup(): void
    {
        // The registry landed with MCP-03 (catalog §4) and grew the analysis
        // slice with MCP-04 (catalog §5): a read-scoped caller is answered the
        // catalog's full mcp.read slice. The scope-filter direction (a
        // write-only token sees no read tools) is McpReadToolsTest's.
        $this->activate();
        $token = $this->mintToken(['mcp.read']);
        $server = ['HTTP_MCP_PROTOCOL_VERSION' => self::VERSION, 'HTTP_MCP_METHOD' => 'tools/list'];
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']);

        $response = $this->spawn($body, $token, $server);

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

    public function testToolsCallRefusesUnknownTools(): void
    {
        // Catalog §7: a tool absent from the catalog answers -32602, by name.
        // publish_entry is §9's absent-tools list, verbatim in spirit — no
        // write tool ships in this campaign's read row.
        $this->activate();
        $token = $this->mintToken(['mcp.read', 'mcp.draft.write']);
        $server = [
            'HTTP_MCP_PROTOCOL_VERSION' => self::VERSION,
            'HTTP_MCP_METHOD' => 'tools/call',
            'HTTP_MCP_NAME' => 'publish_entry',
        ];
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => ['name' => 'publish_entry', 'arguments' => []],
        ]);

        $response = $this->spawn($body, $token, $server);

        $this->assertSame(-32602, $response['body']['error']['code'] ?? null, $response['raw']);
        $this->assertStringContainsString('publish_entry', (string) ($response['body']['error']['message'] ?? ''));
    }

    public function testAnUnknownMethodIsRefused(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read']);
        $server = ['HTTP_MCP_PROTOCOL_VERSION' => self::VERSION, 'HTTP_MCP_METHOD' => 'prompts/list'];
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'prompts/list']);

        $response = $this->spawn($body, $token, $server);

        $this->assertSame(404, $response['status']);
        $this->assertSame(-32601, $response['body']['error']['code'] ?? null);
    }

    // ── the transport gates ──────────────────────────────

    public function testAMissingProtocolVersionHeaderIsRefused(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read']);

        $response = $this->spawn($this->discoverBody(), $token, ['HTTP_MCP_METHOD' => 'server/discover']);

        $this->assertSame(400, $response['status']);
        $this->assertStringContainsString(
            'UnsupportedProtocolVersionError',
            (string) ($response['body']['error']['message'] ?? '')
        );
        $this->assertSame(
            [self::VERSION],
            $response['body']['error']['data']['supported'] ?? null
        );
    }

    public function testAnUnsupportedProtocolVersionIsRefusedByName(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read']);
        $server = ['HTTP_MCP_PROTOCOL_VERSION' => '2025-03-26', 'HTTP_MCP_METHOD' => 'server/discover'];

        $response = $this->spawn($this->discoverBody(), $token, $server);

        $this->assertSame(400, $response['status']);
        $this->assertStringContainsString(
            'UnsupportedProtocolVersionError',
            (string) ($response['body']['error']['message'] ?? '')
        );
    }

    public function testAMismatchedMethodHeaderIsRefused(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read']);
        // The header says tools/list, the body says server/discover.
        $server = ['HTTP_MCP_PROTOCOL_VERSION' => self::VERSION, 'HTTP_MCP_METHOD' => 'tools/list'];

        $response = $this->spawn($this->discoverBody(), $token, $server);

        $this->assertSame(400, $response['status']);
        $this->assertSame(-32020, $response['body']['error']['code'] ?? null);
    }

    public function testAMismatchedToolNameHeaderIsRefused(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read', 'mcp.draft.write']);
        // The body calls list_entries, the Mcp-Name header says something
        // else — the gate chain refuses before dispatch.
        $server = [
            'HTTP_MCP_PROTOCOL_VERSION' => self::VERSION,
            'HTTP_MCP_METHOD' => 'tools/call',
            'HTTP_MCP_NAME' => 'some_other_tool',
        ];
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'tools/call',
            'params' => ['name' => 'list_entries', 'arguments' => []],
        ]);

        $response = $this->spawn($body, $token, $server);

        $this->assertSame(400, $response['status']);
        $this->assertSame(-32020, $response['body']['error']['code'] ?? null);
    }

    public function testAForeignOriginIsRefused(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read']);
        $server = $this->versionHeader() + ['HTTP_ORIGIN' => 'https://evil.example'];

        $response = $this->spawn($this->discoverBody(), $token, $server);

        $this->assertSame(403, $response['status']);
        $this->assertSame('2.0', $response['body']['jsonrpc'] ?? null);
        $this->assertArrayNotHasKey(
            'id',
            $response['body'],
            'the catalog: a foreign Origin answers a JSON-RPC error without id'
        );
    }

    // ── the permission gate: scope ∩ role at the surface ──

    public function testATokenWithoutTheReadPermissionIsRefused(): void
    {
        // An admin token scoped to content permissions only — the MCP surface
        // asks for mcp.read and the token does not carry it.
        $this->activate();
        $token = $this->mintToken(['entry.view', 'entry.edit']);

        $response = $this->spawn($this->discoverBody(), $token, $this->versionHeader());

        $this->assertSame(403, $response['status']);
        $this->assertSame(false, $response['body']['success'] ?? null);
        $this->assertArrayHasKey('errors', $response['body'], 'the HTTP permission refusal answers the house envelope');
    }

    public function testARoleWithoutTheGrantIsRefused(): void
    {
        // The endpoint-level direction of criterion 2 after MCP-03's widening:
        // every rung of the role ladder holds mcp.read, so the intersection
        // that still refuses is the read-only rung's missing draft-write
        // name — a mitarbeiter user carrying an mcp.draft.write token holds
        // no effective MCP name and is refused at the surface.
        $this->activate();
        $token = $this->mintToken(['mcp.draft.write'], 'editor-one');

        $response = $this->spawn($this->discoverBody(), $token, $this->versionHeader());

        $this->assertSame(403, $response['status']);
    }

    // ── the endpoint's own bucket + the legacy hole ──────

    public function testTheEndpointRateLimitsCalls(): void
    {
        $this->activate();
        $token = $this->mintToken(['mcp.read']);

        // Pre-seed the endpoint's bucket to the limit: the next call is the
        // one that must be refused (RATE_LIMITING_DISABLED in the child keeps
        // the bootstrap's global bucket out of the measurement).
        $bucketFile = $this->dir . '/.cache/rate_limits/' . md5('rate:mcp:call') . '.json';
        $bucketDir = dirname($bucketFile);
        if (!is_dir($bucketDir)) {
            mkdir($bucketDir, 0777, true);
        }
        $now = time();
        file_put_contents(
            $bucketFile,
            json_encode(['timestamps' => array_fill(0, 30, $now)])
        );

        $response = $this->spawn($this->discoverBody(), $token, $this->versionHeader());

        $this->assertSame(429, $response['status']);
        $this->assertSame(false, $response['body']['success'] ?? null);

        // PRD-06 (issue #578): the catalogue §7 sentence "the house shape"
        // now holds on the wire — the ONE envelope body. (The header leg of
        // the same sentence is pinned at source level in
        // LimiterEnvelopeGateTest: this harness is the CLI SAPI, where
        // header()/headers_list() carry nothing to measure.)
        $this->assertArrayHasKey('errors', $response['body'], 'the 429 answers the ONE envelope');
        $this->assertSame([], $response['body']['errors']);
    }

    public function testAnIndefiniteMcpTokenIsRefusedAtTheEndpoint(): void
    {
        // Defense in depth for the legacy store: a token minted before the
        // seam (or hand-edited) that carries an MCP permission but no finite
        // expiry is refused here, by name — the endpoint enforces the rule
        // its own namespace owns, whatever the store holds.
        $this->activate();
        $token = $this->mintToken(['mcp.read', 'mcp.draft.write']);
        $stored = json_decode(file_get_contents($this->storageFile), true);
        foreach ($stored['tokens'] as $id => $data) {
            $stored['tokens'][$id]['expires_at'] = 0;
        }
        file_put_contents($this->storageFile, json_encode($stored));

        $response = $this->spawn($this->discoverBody(), $token, $this->versionHeader());

        $this->assertSame(403, $response['status']);
        $this->assertArrayHasKey('errors', $response['body'], 'the finite-expiry refusal answers the house envelope');
        $this->assertStringContainsString(
            'finite expiry',
            (string) ($response['body']['message'] ?? ''),
            'the refusal names the rule'
        );
    }
}