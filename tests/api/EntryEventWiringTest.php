<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * QUALITY-71 / Decision 0085 — the API entry door rides the wiring facade.
 *
 * Red first on main (measured): the door dispatched on the bare bus, and an
 * API process registers no extension listener — `loadActivated()` runs only
 * in the frontend bootstrap. An activated extension never heard an entry
 * saved through the API; of the ten events the webhooks manifest declares,
 * only the file events could fire. The pin: an activated stub with an
 * `entry.updated` hook fires on a real entry save through
 * `api/entries/update.php` — the save succeeds AND the marker rides.
 *
 * The child defines BASE_PATH at the scratch root so the endpoint's
 * ExtensionManager::instance() scans the scratch extensions/ — the repo's
 * extensions/ and its .settings.json are never touched (the same
 * discipline as ExtensionHookLoadOnceTest). The code under test IS the
 * repo's: the endpoint is required from the repo tree, and the autoloader
 * resolves classes and modules through its own tree regardless of BASE_PATH.
 */
final class EntryEventWiringTest extends TestCase
{
    private string $dir = '';

    private string $configFile = '';

    private string $marker = '';

    private string $collectionName = 'q71wiring';

    private string $entryFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = TESTS_DIR . '/tmp/entry-wiring-' . uniqid('', true);
        $this->configFile = $this->dir . '/site-config.php';
        $this->entryFile = $this->dir . '/content/collections/' . $this->collectionName . '/story.md';
        $this->marker = $this->dir . '/hook-marker.log';

        mkdir(dirname($this->entryFile), 0777, true);
        mkdir($this->dir . '/extensions/wiring-stub/hooks', 0777, true);

        // The installation data lives in the scratch; the code tree (core/,
        // modules/) resolves through the repo the endpoint is required from.
        symlink(dirname(__DIR__, 2) . '/core', $this->dir . '/core');

        file_put_contents(
            $this->dir . '/content/collections/' . $this->collectionName . '/_config.yml',
            "name: {$this->collectionName}\n"
            . "title: Event Wiring Test\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
            . "    body:\n"
            . "      type: markdown\n"
        );
        file_put_contents($this->entryFile, "---\ntitle: Original title\nbody: Original body\n___id: stable-id\n---\n");

        file_put_contents(
            $this->dir . '/extensions/wiring-stub/extension.json',
            json_encode([
                'name' => 'Wiring Stub',
                'slug' => 'wiring-stub',
                'version' => '1.0.0',
                'gestalt_min_version' => '0.1.0',
                'hooks' => ['entry.updated' => 'hooks/entry-updated.php'],
            ], JSON_PRETTY_PRINT)
        );
        // The marker path is baked in: the hook runs in the child process,
        // where the only channel back is the filesystem.
        file_put_contents(
            $this->dir . '/extensions/wiring-stub/hooks/entry-updated.php',
            "<?php\n\ndeclare(strict_types=1);\n\n"
            . "return static function (mixed \$payload = null): void {\n"
            . "    @file_put_contents(" . var_export($this->marker, true) . ", \"entry.updated\\n\", FILE_APPEND | LOCK_EX);\n"
            . "};\n"
        );
        file_put_contents(
            $this->dir . '/extensions/.settings.json',
            json_encode(['wiring-stub' => ['activated' => true]])
        );

        $this->writeConfig();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function testEntrySaveThroughTheApiFiresTheActivatedExtensionHook(): void
    {
        $claim = $this->entryClaim();

        $out = $this->spawn('api/entries/update.php', [
            'collection' => $this->collectionName,
            'entryId' => 'story',
            'title' => 'A wired save',
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]);

        $body = $this->jsonBody($out);
        $this->assertNotNull($body, 'the endpoint must answer JSON: ' . $out);
        $this->assertTrue($body['success'] ?? false, 'the save itself must succeed: ' . $out);

        $this->assertStringContainsString(
            'entry.updated',
            (string) @file_get_contents($this->marker),
            'the activated extension must hear the entry.updated the API door dispatches'
        );
    }

    // --- the harness (the ContentVersionConflictTest pattern) -------------

    /** @return array{token:string, fields:array<string,string>} */
    private function entryClaim(): array
    {
        $stored = \gestalt\utils\ContentReader::read((string) file_get_contents($this->entryFile));
        $config = \gestalt\utils\YamlParser::parse(
            (string) file_get_contents($this->dir . '/content/collections/' . $this->collectionName . '/_config.yml')
        );
        $declared = \gestalt\utils\FieldVersion::declaredForEntry($config['blueprint']['fields'] ?? []);

        return \gestalt\utils\FieldVersion::compute($stored, $declared);
    }

    /**
     * @param array<string,mixed> $post
     */
    private function spawn(string $endpoint, array $post): string
    {
        $post = array_merge(['_csrf_token' => 'testtoken'], $post);

        file_put_contents(
            $this->dir . '/child.php',
            "<?php\n"
            . "define('BASE_PATH', \$argv[6]);\n"
            . "define('SITE_CONFIG_FILE', \$argv[1]);\n"
            . "define('CONTENT_DIR', \$argv[2]);\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = ['username' => 'tester', 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
            . "\$_SERVER['SCRIPT_NAME'] = \$argv[5];\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_POST = json_decode(\$argv[3], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"DONE\\n\"; });\n"
            . "echo \"STARTED\\n\"; flush();\n"
            . "require \$argv[4] . \$argv[5];\n"
        );

        $pipes = [];
        $proc = proc_open(
            ['php', $this->dir . '/child.php', $this->configFile, $this->dir . '/content', json_encode($post), dirname(__DIR__, 2), '/' . $endpoint, $this->dir],
            [1 => ['pipe', 'w'], 2 => ['file', $this->dir . '/child.err', 'w']],
            $pipes
        );
        $this->assertIsArray($pipes);

        $out = '';
        $deadline = microtime(true) + 30;
        while (microtime(true) < $deadline) {
            $read = [$pipes[1]];
            $write = null;
            $except = null;
            if (@stream_select($read, $write, $except, 0, 200000) > 0) {
                $chunk = fread($pipes[1], 8192);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $out .= $chunk;
                if (str_contains($out, 'DONE')) {
                    break;
                }
            }
        }
        fclose($pipes[1]);
        proc_close($proc);

        return $out;
    }

    private function jsonBody(string $out): ?array
    {
        $start = strpos($out, '{');
        $end = strrpos($out, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $decoded = json_decode(substr($out, $start, $end - $start + 1), true);

        return is_array($decoded) ? $decoded : null;
    }

    private function writeConfig(): void
    {
        file_put_contents(
            $this->configFile,
            "<?php\n\nreturn " . var_export([
                'users' => [['username' => 'tester', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()]],
                'locale' => ['available_locales' => ['en'], 'default_locale' => 'en'],
                'cache' => ['enabled' => false],
            ], true) . ";\n"
        );
    }
}
