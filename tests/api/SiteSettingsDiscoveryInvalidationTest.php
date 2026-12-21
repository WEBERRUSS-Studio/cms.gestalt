<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * QUALITY-114 — a successful site-settings write rotates discovery bodies.
 *
 * The endpoint and the discovery router run in separate PHP processes so the
 * test exercises the same file-backed cache boundary as the HTTP application.
 */
final class SiteSettingsDiscoveryInvalidationTest extends TestCase
{
    private string $dir = '';
    private string $child = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-site-discovery-' . uniqid('', true);
        mkdir($this->dir . '/site/templates', 0777, true);
        mkdir($this->dir . '/content/collections/news', 0777, true);
        mkdir($this->dir . '/cache', 0777, true);
        $this->writeConfig();
        $this->writeCollection();
        $this->child = $this->dir . '/child.php';
        $this->writeChild();
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->dir);
        parent::tearDown();
    }

    public function testSuccessfulPostInvalidatesWarmDiscoveryAndPreservesContracts(): void
    {
        $warm = $this->json('warm');
        $this->assertStringContainsString('Before Site', $warm['body']);
        $this->assertSame('keep', $warm['unrelated']);
        $this->assertSame($warm['body'], $this->json('warm')['body'], 'the first read must warm the body');

        $post = $this->json('post');
        $this->assertSame([
            'success' => true,
            'message' => 'Site settings saved successfully.',
            'data' => [
                'site' => [
                    'title' => 'After Site',
                    'description' => 'After description',
                    'language' => 'en',
                ],
            ],
        ], $post);

        $after = $this->json('read');
        $this->assertStringContainsString('After Site', $after['body']);
        $this->assertStringNotContainsString('Before Site', $after['body']);
        $this->assertSame('keep', $after['unrelated']);

        $cold = $this->json('cold');
        $this->assertStringContainsString('After Site', $cold['body']);
        $this->assertStringNotContainsString('Before Site', $cold['body']);
    }

    private function writeConfig(): void
    {
        file_put_contents($this->dir . '/site/config.php', "<?php\n\nreturn " . var_export([
            'site' => ['title' => 'Before Site', 'description' => 'Before description', 'language' => 'en'],
            'users' => [['username' => 'tester', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()]],
            'locale' => ['available_locales' => ['en'], 'default_locale' => 'en'],
            'cache' => ['enabled' => true],
            'update_notifications' => false,
        ], true) . ";\n");
    }

    private function writeCollection(): void
    {
        file_put_contents($this->dir . '/content/collections/news/_config.yml', "name: News\ntemplate: news\nrevisions: false\n");
        file_put_contents($this->dir . '/content/collections/news/first.md', "---\ntitle: First\nstatus: published\ndate: 2026-12-01\nexcerpt: First excerpt\n---\nBody.\n");
    }

    private function writeChild(): void
    {
        $repo = var_export(dirname(__DIR__, 2), true);
        $scratch = var_export($this->dir, true);
        $code = "<?php\n"
            . "define('BASE_PATH', {$repo});\n"
            . "define('SITE_CONFIG_FILE', {$scratch} . '/site/config.php');\n"
            . "define('SITE_MANAGED_FILE', {$scratch} . '/site/managed.php');\n"
            . "define('SITE_UPDATE_TRUST_FILE', {$scratch} . '/site/update-trust.php');\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "define('CONTENT_DIR', {$scratch} . '/content');\n"
            . "define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');\n"
            . "define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');\n"
            . "define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');\n"
            . "define('CACHE_DIR', {$scratch} . '/cache');\n"
            . "define('SITE_DIR', {$scratch} . '/site');\n"
            . "define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');\n"
            . "define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');\n"
            . "define('MEDIA_DIR', {$scratch} . '/media');\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = ['username' => 'tester', 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[1] === 'post' ? 'POST' : 'GET';\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/api/site.php';\n"
            . "\$_SERVER['REQUEST_URI'] = '/api/site.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_POST = \$argv[1] === 'post' ? ['title' => 'After Site', 'description' => 'After description', 'language' => 'en', '_csrf_token' => 'testtoken'] : [];\n"
            . "if (\$argv[1] === 'post') { require BASE_PATH . '/api/site.php'; exit; }\n"
            . "require BASE_PATH . '/api/bootstrap.php';\n"
            . "if (\$argv[1] === 'warm') { cache()->set('q114:unrelated', 'keep'); }\n"
            . "if (\$argv[1] === 'cold') { cache()->flush(); }\n"
            . "\$response = gestalt\\Discovery::route('/news/feed.xml', new gestalt\\ContentDomainProvider());\n"
            . "echo json_encode(['body' => \$response === null ? null : (string) \$response->body(), 'unrelated' => cache()->get('q114:unrelated')], JSON_THROW_ON_ERROR);\n";
        file_put_contents($this->child, $code);
    }

    /** @return array<string,mixed> */
    private function json(string $mode): array
    {
        $command = 'php ' . escapeshellarg($this->child) . ' ' . escapeshellarg($mode) . ' 2>&1';
        $output = (string) shell_exec($command);
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, "the {$mode} child did not answer JSON: {$output}");
        return $decoded;
    }

    private function removeTree(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }
}
