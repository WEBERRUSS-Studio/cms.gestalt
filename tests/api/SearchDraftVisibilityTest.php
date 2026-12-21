<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * EDT-11 (issue #530) — the draft-visibility boundary of the search.
 *
 * The audit measured the structural exclusion (UX-FS-10): the search
 * defaulted publishedOnly(true), the flipper was never called from the
 * endpoint, and an authenticated author searching their own scheduled/draft
 * content got a neutral empty state. The recorded decision: the
 * authenticated search path flips publishedOnly(false), scoped to the
 * caller's permissions — the resource model's own boundary (the gate the
 * entries API enforces): a caller sees the unpublished entries of the
 * collections they may edit. SEC-17 (#570) closed the scoping half's wrong
 * reading: a collection outside the caller's permissions does not stay
 * "published-only" in the list — it is filtered out before the scan, the
 * same boundary the sibling listings apply.
 *
 * This test pins both halves of the boundary through the real endpoint in
 * a child process (ContentBundleEndpointsTest's mechanics): the flip works
 * for the unrestricted caller, and the boundary holds for the
 * resource-restricted one. The original flip/boundary pins reddened against
 * the shipped exclusion; the status DTO pin (issue #620) reddened separately
 * when the publication-status presentation residual was opened.
 */
final class SearchDraftVisibilityTest extends TestCase
{
    private const TERM = 'edterm11';

    private string $dir = '';

    private string $configFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-edt11-' . uniqid('', true);
        mkdir($this->dir . '/content/collections', 0777, true);

        // Two collections, three entries each: published, draft, scheduled —
        // the draft and the scheduled are the audit's own shapes (the CLI
        // probe measured the scheduled entry excluded).
        foreach (['news', 'legal'] as $collection) {
            mkdir($this->dir . "/content/collections/{$collection}", 0777, true);
            file_put_contents($this->dir . "/content/collections/{$collection}/_config.yml", implode("\n", [
                "name: " . ucfirst($collection),
                'blueprint:',
                '  fields:',
                '    title:',
                '      type: text',
                '    status:',
                '      type: select',
                '      default: published',
            ]));
            foreach (['published', 'draft', 'scheduled'] as $status) {
                $slug = "{$collection}-{$status}";
                file_put_contents(
                    $this->dir . "/content/collections/{$collection}/{$slug}.md",
                    "---\n"
                    . "title: {$slug} " . self::TERM . "\n"
                    . "slug: {$slug}\n"
                    . "date: 2026-01-15\n"
                    . "status: {$status}\n"
                    . "excerpt: The " . self::TERM . " appears in the excerpt.\n"
                    . "---\n"
                    . "Body of the {$status} {$collection} entry. The " . self::TERM . " appears here too.\n"
                );
            }
        }

        $this->configFile = $this->dir . '/config.php';
        file_put_contents(
            $this->configFile,
            "<?php\n\nreturn " . var_export([
                'users' => [
                    ['username' => 'tester', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()],
                    ['username' => 'eddie', 'password' => 'x', 'role' => 'redakteur', 'password_changed_at' => time()],
                ],
                // The resource model's own boundary: eddie may touch `news`
                // only; `legal` stays closed (a type the block names, a name
                // it does not list).
                'resource_permissions' => [
                    'users' => [
                        'eddie' => ['collection' => ['news']],
                    ],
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

    public function testTheUnrestrictedCallerSeesTheDraftsAndTheScheduledEntry(): void
    {
        // No resource block (the admin's wildcard, the shipped default's
        // "not restricted"): every collection is editable — the flip shows
        // the unpublished entries.
        $response = $this->spawn('tester', 'admin');

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);

        $slugs = array_column($response['body']['data']['results'], 'slug');
        sort($slugs);
        $this->assertSame(
            [
                'legal-draft',
                'legal-published',
                'legal-scheduled',
                'news-draft',
                'news-published',
                'news-scheduled',
            ],
            $slugs,
            'the unrestricted caller sees all six — the flip works'
        );
        $this->assertSame(6, $response['body']['data']['total_hits']);
    }

    public function testResultsCarryTheRawPublicationStatus(): void
    {
        $response = $this->spawn('tester', 'admin');

        $this->assertSame(200, $response['status']);
        $results = array_column($response['body']['data']['results'], null, 'slug');
        foreach (['news', 'legal'] as $collection) {
            foreach (['published', 'draft', 'scheduled'] as $status) {
                $slug = "{$collection}-{$status}";
                $this->assertArrayHasKey($slug, $results);
                $this->assertSame($status, $results[$slug]['status'] ?? null);
            }
        }
    }

    public function testTheRestrictedCallerSeesTheirOwnDraftsAndNoOneElses(): void
    {
        // eddie: `news` open, `legal` closed. The boundary: the unpublished
        // entries of `news` ride the flip; `legal` contributes nothing at
        // all — the resource layer filters before the scan (SEC-17 #570;
        // this pin carried `legal-published` until that row closed the
        // cross-collection read like the sibling listings do).
        $response = $this->spawn('eddie', 'redakteur');

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);

        $slugs = array_column($response['body']['data']['results'], 'slug');
        sort($slugs);
        $this->assertSame(
            [
                'news-draft',
                'news-published',
                'news-scheduled',
            ],
            $slugs,
            'the restricted caller sees their own drafts — and no one else\'s, in any status'
        );
        $this->assertSame(3, $response['body']['data']['total_hits']);
    }

    public function testTheLockedCollectionContributesNothing(): void
    {
        // The other half of the boundary, restated by SEC-17 (issue #570):
        // this pin used to assert `legal-published` WAS in the list — the
        // published floor for locked collections. That half of EDT-11 read
        // its own boundary wrong: the gate it cites (the entries API) 403s
        // the whole collection, it does not degrade it to published-only.
        // Naming the shape at a sibling answers 403; the search list now
        // agrees: no row, no excerpt, no title.
        $response = $this->spawn('eddie', 'redakteur');

        $slugs = array_column($response['body']['data']['results'], 'slug');
        $this->assertNotContains('legal-draft', $slugs);
        $this->assertNotContains('legal-scheduled', $slugs);
        $this->assertNotContains('legal-published', $slugs, 'a blocked collection is absent from search, not published-only');
    }

    /**
     * The child-process harness — ContentBundleEndpointsTest's mechanics:
     * fake session and CSRF pool, scratch config, scratch content tree, the
     * status line from a shutdown function (the endpoints decide the code
     * and then exit).
     */
    private function spawn(string $username, string $role): array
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
            . "\$_SESSION['auth_user'] = " . var_export([
                'username' => $username,
                'role' => $role,
                'logged_in_at' => time(),
                'last_activity' => time(),
                'password_changed_at' => time(),
            ], true) . ";\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'GET';\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/api/search.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/api/search.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_GET = ['q' => " . var_export(self::TERM, true) . "];\n"
            . "\$_POST = [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require " . var_export($repo, true) . " . '/api/search.php';\n";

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