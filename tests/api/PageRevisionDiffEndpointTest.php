<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * EDT-10 (issue #528) — the page half of the revision diff endpoint.
 *
 * EDT-06 gave the entry revision modal its diff view
 * (api/revisions/diff.php); the page modal stayed bare — the two revision
 * UIs disagreed inside one product. The recorded decision: the pattern
 * applies to pages. diff.php gains a type=page branch — the page shape of
 * api/revisions/index.php's own page branch (slug validation, the page
 * resource gate), both versions via Revision::getPageVersion, the diff via
 * RevisionDiff::between (the source-agnostic 0063 oracle). This test pins
 * the wire the page modal sees — the same child-process mechanics as
 * ContentBundleEndpointsTest (fake session, scratch config, scratch
 * content tree; everything past api/bootstrap.php is the production path).
 */
final class PageRevisionDiffEndpointTest extends TestCase
{
    private const SLUG = 'edt10page-diff';

    private string $dir = '';

    private string $configFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-edt10-' . uniqid('', true);
        mkdir($this->dir . '/content/revisions/pages/' . self::SLUG, 0777, true);

        // Two versions of one page: title First → Second.
        file_put_contents(
            $this->dir . '/content/revisions/pages/' . self::SLUG . '/v00001.json',
            json_encode([
                'collectionName' => 'pages',
                'entrySlug' => self::SLUG,
                'version' => 1,
                'fields' => ['title' => 'First', 'teaser' => 'Kept'],
                'changedBy' => 'admin',
                'changeSummary' => 'first save',
                'createdAt' => 1700000001,
            ])
        );
        file_put_contents(
            $this->dir . '/content/revisions/pages/' . self::SLUG . '/v00002.json',
            json_encode([
                'collectionName' => 'pages',
                'entrySlug' => self::SLUG,
                'version' => 2,
                'fields' => ['title' => 'Second', 'teaser' => 'Kept'],
                'changedBy' => 'editor',
                'changeSummary' => 'second save',
                'createdAt' => 1700000002,
            ])
        );

        $this->configFile = $this->dir . '/config.php';
        file_put_contents(
            $this->configFile,
            "<?php\n\nreturn " . var_export([
                'users' => [
                    ['username' => 'tester', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()],
                ],
                'locale' => [
                    'available_locales' => ['en', 'de'],
                    'default_locale' => 'en',
                    'display_names' => ['en' => 'English', 'de' => 'German'],
                ],
                'cache' => ['enabled' => false],
            ], true) . ";\n"
        );
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function testThePageDiffAnswersTheSameShapeAsTheEntryDiff(): void
    {
        $response = $this->spawn('GET', ['slug' => self::SLUG, 'type' => 'page', 'from' => 1, 'to' => 2]);

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);

        $data = $response['body']['data'];
        $this->assertSame(self::SLUG, $data['slug']);
        $this->assertSame(1, $data['from']);
        $this->assertSame(2, $data['to']);
        // Only the changed field appears, sorted; the kept field does not.
        $this->assertSame(['title'], array_keys($data['fields']));
        $this->assertSame('changed', $data['fields']['title']['status']);
    }

    public function testAMissingVersionIsA404WithTheEntryWording(): void
    {
        $response = $this->spawn('GET', ['slug' => self::SLUG, 'type' => 'page', 'from' => 1, 'to' => 9]);

        $this->assertSame(404, $response['status']);
        $this->assertFalse($response['body']['success']);
        $this->assertSame('revision version 9 not found.', $response['body']['message']);
    }

    public function testThePageBranchNeedsASlug(): void
    {
        $response = $this->spawn('GET', ['slug' => '', 'type' => 'page', 'from' => 1, 'to' => 2]);

        $this->assertSame(400, $response['status']);
        $this->assertSame('page slug is required.', $response['body']['message']);
    }

    public function testTheEntryPathKeepsItsOwnGate(): void
    {
        // No type — the entry path. The page branch must not shift the
        // entry validation: an entry request without a collection still
        // answers the collection gate.
        $response = $this->spawn('GET', ['slug' => self::SLUG, 'from' => 1, 'to' => 2]);

        $this->assertSame(400, $response['status']);
        $this->assertSame('A collection name is required.', $response['body']['errors']['collection'] ?? '');
    }

    /**
     * The child-process harness — ContentBundleEndpointsTest's mechanics:
     * fake session and CSRF pool, scratch config, scratch content tree, the
     * status line from a shutdown function (the endpoints decide the code
     * and then exit).
     */
    private function spawn(string $method, array $get = [], bool $authenticated = true): array
    {
        $child = $this->dir . '/child.php';
        $repo = dirname(__DIR__, 2);

        $code = "<?php\n"
            . "define('SITE_CONFIG_FILE', " . var_export($this->configFile, true) . ");\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "\$scratch = " . var_export($this->dir, true) . ";\n"
            . "define('CONTENT_DIR', \$scratch . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('MEDIA_DIR', \$scratch . '/media');\n"
            . "define('SITE_DIR', \$scratch . '/site');\n"
            . "define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');\n"
            . "define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');\n"
            . "session_start();\n"
            . ($authenticated
                ? "\$_SESSION['auth_user'] = " . var_export([
                    'username' => 'tester',
                    'role' => 'admin',
                    'logged_in_at' => time(),
                    'last_activity' => time(),
                    'password_changed_at' => time(),
                ], true) . ";\n"
                : '')
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = " . var_export($method, true) . ";\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/api/revisions/diff.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/api/revisions/diff.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_GET = " . var_export($get, true) . ";\n"
            . "\$_POST = [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require " . var_export($repo, true) . " . '/api/revisions/diff.php';\n";

        file_put_contents($child, $code);

        $cmd = array_map('escapeshellarg', ['php', $child]);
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