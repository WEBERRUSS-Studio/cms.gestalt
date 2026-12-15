<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The REST list meta is ONE shape (API-04, Decision 0092 §2).
 *
 * The measured drift: entries/index and collections/show answer the house
 * meta `{current_page, per_page, total, total_pages, has_more, has_prev}`,
 * while pages/index answered the PageList's camelCase meta
 * `{current, limit, lastPage, hasPrev, hasNext, offset}` and search answered
 * the house meta MINUS `has_prev`. Three shapes on one wire, none of them
 * documented. The decision's premise is "REST list meta keeps
 * current_page/has_prev (the panel consumes the pair)" — for that premise to
 * be true tree-wide, the wire converges on the house shape; the MCP shape
 * (`page`/`has_more`, the catalog's normed shape) stays beside it, named in
 * the developer guide and the catalog.
 *
 * Child-process mechanics as GateEnvelopeTest.
 */
final class ListPaginationShapeTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-list-pagination-' . uniqid('', true);
        mkdir($this->dir . '/content/collections', 0777, true);
        mkdir($this->dir . '/content/trash', 0777, true);
        mkdir($this->dir . '/content/revisions', 0777, true);

        $repo = dirname(__DIR__, 2);
        foreach (scandir($repo) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'content' || $entry === '.cache') {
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

        $hash = password_hash('x', PASSWORD_DEFAULT);
        file_put_contents($this->dir . '/site-config.php', '<?php return ' . var_export([
            'site' => ['title' => 'Wire', 'debug' => false],
            'users' => [
                ['username' => 'admin1', 'password' => $hash, 'role' => 'admin', 'password_changed_at' => time()],
            ],
            'cache' => ['enabled' => false],
        ], true) . ';');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testThePagesListAnswersTheHouseMeta(): void
    {
        $response = $this->spawn('GET', '/api/pages/index.php', ['username' => 'admin1']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $meta = $response['body']['data']['pagination'] ?? null;
        $this->assertIsArray($meta);
        $this->assertSame(
            ['current_page', 'per_page', 'total', 'total_pages', 'has_more', 'has_prev'],
            array_keys($meta),
            'the pages list answers the house meta — one REST list shape'
        );
        $this->assertSame(
            (int) ceil($meta['total'] / $meta['per_page']),
            $meta['total_pages']
        );
        $this->assertSame($meta['current_page'] > 1, $meta['has_prev']);
    }

    public function testTheSearchListAnswersTheHouseMetaIncludingHasPrev(): void
    {
        $response = $this->spawn('GET', '/api/search.php?q=test', ['username' => 'admin1']);

        $this->assertSame(200, $response['status'], json_encode($response['body']));
        $meta = $response['body']['data']['pagination'] ?? null;
        $this->assertIsArray($meta);
        $this->assertSame(
            ['current_page', 'per_page', 'total', 'total_pages', 'has_more', 'has_prev'],
            array_keys($meta),
            'search answers the house meta — has_prev included'
        );
        $this->assertSame($meta['current_page'] > 1, $meta['has_prev']);
    }

    /**
     * @param array<string,mixed> $session
     * @return array{status:int, body:array<string,mixed>}
     */
    private function spawn(string $method, string $endpoint, array $session): array
    {
        $child = $this->dir . '/child.php';
        $sessionLines = '';
        foreach ($session as $username) {
            $sessionLines = "\$_SESSION['auth_user'] = " . var_export([
                'username' => $username,
                'role' => 'admin',
                'logged_in_at' => time(),
                'last_activity' => time(),
                'password_changed_at' => time(),
            ], true) . ";\n";
        }

        $path = '/' . ltrim($endpoint, '/');
        $queryLines = '';
        if (str_contains($path, '?')) {
            [$path, $query] = explode('?', $path, 2);
            parse_str($query, $params);
            foreach ($params as $key => $value) {
                $queryLines .= "\$_GET[" . var_export($key, true) . '] = ' . var_export($value, true) . ";\n";
            }
        }

        file_put_contents(
            $child,
            "<?php\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('BASE_PATH', \$argv[2]);\n"
            . "define('CONTENT_DIR', \$argv[2] . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('SITE_CONFIG_FILE', \$argv[2] . '/site-config.php');\n"
            . "session_start();\n"
            . "ini_set('error_log', \$argv[2] . '/pagination-error.log');\n"
            . $sessionLines
            . $queryLines
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[1];\n"
            . "\$_SERVER['SCRIPT_NAME'] = \$argv[3];\n"
            . "\$_SERVER['REQUEST_URI'] = \$argv[3];\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[2] . \$argv[3];\n"
        );

        $cmd = array_map('escapeshellarg', [
            'php', $child, $method, $this->dir, $path,
        ]);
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