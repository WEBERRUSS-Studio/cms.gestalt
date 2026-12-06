<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * PILLAR-07 wave 2 — the locales endpoint answers every action with the wire
 * shape it answered before the move.
 *
 * LocalesConfigLockTest pins the lock around the 'add' write; this test pins
 * the dispatch itself: each POST action reaches LocaleConfig with the right
 * parameters, and the response keeps its envelope — http_response_code from
 * result.status, the body verbatim, refusals included. The unit tests
 * (tests/core/i18n/LocaleConfigTest.php) prove the rules; this proves the
 * endpoint still calls them the way it called the handlers before — parameter
 * order included, which only an end-to-end call can catch.
 *
 * Same child-process mechanics as LocalesConfigLockTest: fake session and
 * CSRF pool, scratch config (decision 0016), everything past api/bootstrap.php
 * is the production code path. The status line comes from a shutdown function,
 * because the endpoint decides the code and then exits.
 */
final class LocalesEndpointActionsTest extends TestCase
{
    private string $dir = '';

    private string $configFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-locact-' . uniqid('', true);
        mkdir($this->dir, 0755, true);
        $this->configFile = $this->dir . '/config.php';
        $this->writeConfig();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function testGetAnswersTheLocaleListAndTheDetectedLocale(): void
    {
        $response = $this->spawn('GET', []);

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);
        $this->assertSame('en', $response['body']['data']['default_locale']);
        $this->assertSame('en', $response['body']['data']['locale'], 'no URL prefix, no session, no browser header -> the default');
        $this->assertSame(
            [['code' => 'en', 'name' => 'English', 'is_default' => true], ['code' => 'de', 'name' => 'German', 'is_default' => false]],
            $response['body']['data']['locales']
        );
    }

    public function testAddActionWritesTheLocale(): void
    {
        $response = $this->spawn('POST', ['action' => 'add', 'locale' => 'fr', 'name' => 'French', '_csrf_token' => 'testtoken']);

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);
        $this->assertSame('Locale added successfully.', $response['body']['message']);

        $config = include $this->configFile;
        $this->assertSame(['en', 'de', 'fr'], $config['locale']['available_locales']);
        $this->assertSame('French', $config['locale']['display_names']['fr']);
    }

    public function testAddActionRefusesAnInvalidCodeWith400(): void
    {
        $response = $this->spawn('POST', ['action' => 'add', 'locale' => 'Dutch', 'name' => '', '_csrf_token' => 'testtoken']);

        $this->assertSame(400, $response['status']);
        $this->assertFalse($response['body']['success']);
        $this->assertSame('Invalid locale code. Must be a valid language code (e.g., en, de, fr-CA).', $response['body']['message']);

        $config = include $this->configFile;
        $this->assertSame(['en', 'de'], $config['locale']['available_locales'], 'a refusal writes nothing');
    }

    public function testSetDefaultActionWritesTheKey(): void
    {
        $response = $this->spawn('POST', ['action' => 'set-default', 'locale' => 'de', '_csrf_token' => 'testtoken']);

        $this->assertSame(200, $response['status']);
        $this->assertSame('Default locale updated.', $response['body']['message']);

        $config = include $this->configFile;
        $this->assertSame('de', $config['locale']['default_locale']);
    }

    public function testSetFallbackActionWritesTheKey(): void
    {
        $response = $this->spawn('POST', ['action' => 'set-fallback', 'locale' => 'fr-add-first', '_csrf_token' => 'testtoken']);
        // 'fr-add-first' is not a valid code — the refusal must keep its shape:
        $this->assertSame(400, $response['status']);
        $this->assertSame('Locale not found. Add it first.', $response['body']['message']);

        $response = $this->spawn('POST', ['action' => 'add', 'locale' => 'fr', 'name' => 'French', '_csrf_token' => 'testtoken']);
        $this->assertTrue($response['body']['success']);

        $response = $this->spawn('POST', ['action' => 'set-fallback', 'locale' => 'fr', '_csrf_token' => 'testtoken']);
        $this->assertSame(200, $response['status']);
        $this->assertSame('Fallback locale updated.', $response['body']['message']);

        $config = include $this->configFile;
        $this->assertSame('fr', $config['locale']['fallback_locale']);
    }

    public function testReorderActionSyncsTheOrderRule(): void
    {
        // A wrong-length list is refused before unknown codes are looked at.
        $response = $this->spawn('POST', ['action' => 'reorder', 'order' => '["de","fr","en"]', '_csrf_token' => 'testtoken']);

        $this->assertSame(400, $response['status']);
        $this->assertSame('Order array must contain all locales.', $response['body']['message']);

        // Right length, unknown member: refused by name.
        $response = $this->spawn('POST', ['action' => 'reorder', 'order' => '["de","fr"]', '_csrf_token' => 'testtoken']);

        $this->assertSame(400, $response['status']);
        $this->assertSame('Unknown locale: fr', $response['body']['message']);

        $response = $this->spawn('POST', ['action' => 'reorder', 'order' => '["de","en"]', '_csrf_token' => 'testtoken']);
        $this->assertSame(200, $response['status']);
        $this->assertSame('Locale order updated.', $response['body']['message']);

        $config = include $this->configFile;
        $this->assertSame(['de', 'en'], $config['locale']['available_locales']);
        $this->assertSame('de', $config['locale']['default_locale'], 'first in list becomes the default');
        $this->assertSame('de', $config['locale']['fallback_locale']);
    }

    public function testUpdateAllActionReplacesTheBlock(): void
    {
        $payload = json_encode([
            ['code' => 'en', 'name' => 'English'],
            ['code' => 'de', 'name' => 'German'],
        ]);
        $response = $this->spawn('POST', [
            'action' => 'update-all',
            'locales' => $payload,
            'default_locale' => 'en',
            'fallback_locale' => 'de',
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(200, $response['status']);
        $this->assertSame('Locale configuration updated.', $response['body']['message']);

        $config = include $this->configFile;
        $this->assertSame(['en', 'de'], $config['locale']['available_locales']);
        $this->assertSame(['en' => 'English', 'de' => 'German'], $config['locale']['display_names']);
        $this->assertSame('en', $config['locale']['default_locale']);
        $this->assertSame('de', $config['locale']['fallback_locale']);
    }

    public function testRemoveActionTakesTheLocaleOut(): void
    {
        $response = $this->spawn('POST', ['action' => 'remove', 'locale' => 'de', '_csrf_token' => 'testtoken']);

        $this->assertSame(200, $response['status']);
        $this->assertSame('Locale removed successfully.', $response['body']['message']);

        $config = include $this->configFile;
        $this->assertSame(['en'], $config['locale']['available_locales']);
        $this->assertArrayNotHasKey('de', $config['locale']['display_names']);
    }

    public function testSetActionStoresTheUserPreference(): void
    {
        $response = $this->spawn('POST', ['action' => 'set', 'locale' => 'de', '_csrf_token' => 'testtoken']);

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);
        $this->assertSame('Locale updated successfully.', $response['body']['message']);
        $this->assertSame('de', $response['body']['data']['locale']);
    }

    public function testUnknownActionIsRefusedWithTheActionList(): void
    {
        $response = $this->spawn('POST', ['action' => 'frobnicate', '_csrf_token' => 'testtoken']);

        $this->assertSame(400, $response['status']);
        $this->assertFalse($response['body']['success']);
        $this->assertSame(
            'Invalid action. Must be: add, remove, set-default, set-fallback, update-all, set.',
            $response['body']['message']
        );
    }

    /**
     * Scratch config — never the real site/config.php (decision 0016).
     */
    private function writeConfig(): void
    {
        file_put_contents(
            $this->configFile,
            "<?php\n\nreturn " . var_export([
                'users' => [['username' => 'tester', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()]],
                'locale' => [
                    'available_locales' => ['en', 'de'],
                    'default_locale' => 'en',
                    'display_names' => ['en' => 'English', 'de' => 'German'],
                ],
            ], true) . ";\n"
        );
    }

    /**
     * Fork the real endpoint against the scratch config and answer
     * ['status' => int, 'body' => array] — the status from a shutdown function,
     * the body from stdout.
     */
    private function spawn(string $method, array $post): array
    {
        $child = $this->dir . '/child.php';
        file_put_contents(
            $child,
            "<?php\n"
            . "define('SITE_CONFIG_FILE', \$argv[1]);\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = ['username' => 'tester', 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[2];\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/api/locales/index.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_POST = json_decode(\$argv[3], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[4] . '/api/locales/index.php';\n"
        );

        $cmd = array_map('escapeshellarg', [
            'php', $child, $this->configFile, $method, json_encode($post), dirname(__DIR__, 2),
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
