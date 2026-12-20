<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\mcp;

use PHPUnit\Framework\TestCase;

/**
 * extensions/mcp/panel-audit.php — the panel's audit read surface (MCP-06,
 * criterion 3): the MCP-05 audit records, filterable by actor and tool,
 * newest first, paginated under the house cap — the same record a human
 * reviewer needs before publishing an agent's draft.
 *
 * The gate is user.manage: MCP access administration is user management,
 * and the audit is the review record of that access (named in the PR). The
 * switch contract holds: deactivated = inert (404), as the protocol endpoint
 * answers it.
 *
 * Child-process mechanics as McpDraftWriteTest: BASE_PATH points at a scratch
 * instance root (symlink mirror) before the bootstrap's guarded define, and
 * the audit store is seeded straight into the scratch CONTENT_DIR — the
 * reader's job is read, filter and paginate, not the recording (which
 * McpDraftWriteTest pins at the write seam).
 */
final class McpPanelAuditTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-mcp-panel-audit-' . uniqid('', true);
        mkdir($this->dir . '/extensions', 0777, true);
        mkdir($this->dir . '/content', 0777, true);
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

        $this->activate();
        $this->seedConfig();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function activate(): void
    {
        file_put_contents(
            $this->dir . '/extensions/.settings.json',
            json_encode(['mcp' => ['activated' => true]])
        );
    }

    private function seedConfig(): void
    {
        $hash = password_hash('x', PASSWORD_DEFAULT);
        file_put_contents($this->dir . '/site-config.php', '<?php return ' . var_export([
            'site' => ['title' => 'Audit', 'debug' => false],
            'users' => [
                ['username' => 'admin', 'password' => $hash, 'role' => 'admin', 'password_changed_at' => time()],
                ['username' => 'mio', 'password' => $hash, 'role' => 'mitarbeiter', 'password_changed_at' => time()],
            ],
            'locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'en'],
            'cache' => ['enabled' => false],
        ], true) . ';');
    }

    /**
     * Seed the audit store: one record per line, in append order.
     *
     * @param list<array{actor:string, tool:string, result:string}> $rows
     */
    private function seedAudit(array $rows): void
    {
        $lines = '';
        foreach ($rows as $i => $row) {
            $lines .= json_encode([
                'ts' => date('c', time() - (count($rows) - $i) * 60),
                'actor' => $row['actor'],
                'tool' => $row['tool'],
                'target' => ['collection' => 'news', 'slug' => 'draft-' . $i],
                'result' => $row['result'],
            ]) . "\n";
        }
        file_put_contents($this->dir . '/content/mcp_audit.jsonl', $lines);
        @chmod($this->dir . '/content/mcp_audit.jsonl', 0600);
    }

    /**
     * @param array<string,string> $query
     * @return array{status:int, body:array<string,mixed>}
     */
    private function get(string $query, ?string $role = 'admin'): array
    {
        $child = $this->dir . '/child.php';
        $sessionLine = $role === null
            ? ''
            : "\$_SESSION['auth_user'] = ['username' => '" . $role . "', 'role' => '" . $role . "', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n";
        file_put_contents(
            $child,
            "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', \$argv[1]);\n"
            . "define('CONTENT_DIR', \$argv[1] . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('UPLOADS_DIR', \$argv[1] . '/uploads');\n"
            . "define('SITE_CONFIG_FILE', \$argv[1] . '/site-config.php');\n"
            . "session_start();\n"
            . $sessionLine
            . "parse_str(ltrim(\$argv[2] ?? '', '?'), \$_GET);\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'GET';\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/extensions/mcp/panel-audit.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/extensions/mcp/panel-audit.php' . (\$argv[2] ?? '');\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[1] . '/extensions/mcp/panel-audit.php';\n"
        );

        $cmd = array_map('escapeshellarg', ['php', $child, $this->dir, $query]);
        $out = (string) shell_exec(implode(' ', $cmd) . ' 2>/dev/null');

        if (!preg_match('/\nSTATUS:(\d+)\s*$/', $out, $m)) {
            $this->fail("the child produced no STATUS line: {$out}");
        }
        $json = substr($out, 0, -strlen($m[0]));

        return ['status' => (int) $m[1], 'body' => json_decode($json, true) ?: []];
    }

    // ── the records ──────────────────────────────────────

    public function testTheEndpointAnswersTheRecordsNewestFirst(): void
    {
        $this->seedAudit([
            ['actor' => 'admin', 'tool' => 'list_entries', 'result' => 'ok'],
            ['actor' => 'anna', 'tool' => 'get_entry', 'result' => 'ok'],
            ['actor' => 'admin', 'tool' => 'create_entry_draft', 'result' => 'validation'],
        ]);

        $response = $this->get('');

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $records = $response['body']['records'] ?? [];
        $this->assertCount(3, $records);
        // Newest first: the last appended line leads.
        $this->assertSame('create_entry_draft', $records[0]['tool']);
        $this->assertSame('validation', $records[0]['result']);
        $this->assertSame('list_entries', $records[2]['tool']);
        // The catalog §8 shape rides verbatim — and nothing else does.
        foreach ($records as $record) {
            $this->assertSame(
                ['ts', 'actor', 'tool', 'target', 'result'],
                array_keys($record)
            );
        }
        $this->assertSame(3, $response['body']['pagination']['total']);
    }

    public function testAHandEditedLineDoesNotTakeTheSurfaceDown(): void
    {
        // The store is append-only; a hand-edit or a truncated write must
        // not break the review surface — the reader skips what is not a
        // record and answers the rest (the token store's own stance).
        $valid = json_encode([
            'ts' => date('c'),
            'actor' => 'admin',
            'tool' => 'list_entries',
            'target' => [],
            'result' => 'ok',
        ]);
        file_put_contents(
            $this->dir . '/content/mcp_audit.jsonl',
            "{not json at all\n" . $valid . "\n\n"
        );

        $response = $this->get('');

        $this->assertSame(200, $response['status']);
        $records = $response['body']['records'] ?? [];
        $this->assertCount(1, $records);
        $this->assertSame('list_entries', $records[0]['tool']);
    }

    public function testTheActorFilterNarrowsTheList(): void
    {
        $this->seedAudit([
            ['actor' => 'admin', 'tool' => 'list_entries', 'result' => 'ok'],
            ['actor' => 'anna', 'tool' => 'get_entry', 'result' => 'ok'],
            ['actor' => 'anna.agent', 'tool' => 'get_entry', 'result' => 'ok'],
        ]);

        $response = $this->get('?actor=anna');

        $this->assertSame(200, $response['status']);
        $this->assertCount(2, $response['body']['records'] ?? []);
        $this->assertSame(2, $response['body']['pagination']['total']);
    }

    public function testTheToolFilterIsACaseInsensitiveSubstring(): void
    {
        $this->seedAudit([
            ['actor' => 'admin', 'tool' => 'list_entries', 'result' => 'ok'],
            ['actor' => 'admin', 'tool' => 'report_stale_entries', 'result' => 'ok'],
        ]);

        $response = $this->get('?tool=REPORT');

        $this->assertSame(200, $response['status']);
        $records = $response['body']['records'] ?? [];
        $this->assertCount(1, $records);
        $this->assertSame('report_stale_entries', $records[0]['tool']);
    }

    // ── pagination ───────────────────────────────────────

    public function testThePaginationDisclosesAndTheLimitCaps(): void
    {
        $rows = [];
        for ($i = 0; $i < 60; $i++) {
            $rows[] = ['actor' => 'admin', 'tool' => 'list_entries', 'result' => 'ok'];
        }
        $this->seedAudit($rows);

        $response = $this->get('');
        $this->assertSame(50, $response['body']['pagination']['per_page']);
        $this->assertSame(60, $response['body']['pagination']['total']);
        $this->assertSame(2, $response['body']['pagination']['total_pages']);
        $this->assertCount(50, $response['body']['records']);

        $second = $this->get('?page=2');
        $this->assertCount(10, $second['body']['records']);

        $capped = $this->get('?limit=200');
        $this->assertSame(100, $capped['body']['pagination']['per_page'], 'the house cap holds');
    }

    // ── the gate and the switch ──────────────────────────

    public function testTheGateRefusesWithoutThePermission(): void
    {
        $this->seedAudit([['actor' => 'admin', 'tool' => 'list_entries', 'result' => 'ok']]);

        $anonymous = $this->get('', null);
        $this->assertSame(401, $anonymous['status'], 'no session: the house 401');

        $reader = $this->get('', 'mio');
        $this->assertSame(403, $reader['status'], 'a role without user.manage: the house 403');
    }

    public function testTheEndpointIsInertWhenDeactivated(): void
    {
        @unlink($this->dir . '/extensions/.settings.json');
        $this->seedAudit([['actor' => 'admin', 'tool' => 'list_entries', 'result' => 'ok']]);

        $response = $this->get('');

        $this->assertSame(404, $response['status'], 'deactivated = inert, as the protocol endpoint answers it');
        $this->assertArrayHasKey('errors', $response['body'], 'the inert 404 answers the house envelope');
    }

    public function testTheEndpointRefusesWrites(): void
    {
        $child = $this->dir . '/child.php';
        file_put_contents(
            $child,
            "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', \$argv[1]);\n"
            . "define('CONTENT_DIR', \$argv[1] . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('UPLOADS_DIR', \$argv[1] . '/uploads');\n"
            . "define('SITE_CONFIG_FILE', \$argv[1] . '/site-config.php');\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = ['username' => 'admin', 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/extensions/mcp/panel-audit.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/extensions/mcp/panel-audit.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[1] . '/extensions/mcp/panel-audit.php';\n"
        );
        $cmd = array_map('escapeshellarg', ['php', $child, $this->dir]);
        $out = (string) shell_exec(implode(' ', $cmd) . ' 2>/dev/null');

        $this->assertMatchesRegularExpression('/\nSTATUS:405\s*$/', $out, "the read surface refuses writes: {$out}");
        $this->assertStringContainsString('"errors"', $out, 'the 405 refuses through the house envelope');
    }
}
