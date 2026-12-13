<?php

declare(strict_types=1);

namespace gestalt\tests\api\pages;

use PHPUnit\Framework\TestCase;

/**
 * PANELUI-08 — api/pages/update.php must not save blueprint fields that the
 * request did not submit as empty.
 *
 * The endpoint collected every blueprint field from the POST body
 * (`$rawData[$name] = $request->post($name)`), so a field absent from the
 * request arrived as null and Page::save() wrote it back empty. The page
 * editor never renders a `structure` field's stored value into the form
 * (panel/js/app.js read it with Array.isArray() and a JSON string fails that
 * test), so any save — including the autosave, which nobody pressed — wrote
 * the populated repeater back empty. Measured on content/01.home/index.md,
 * 2026-11-26: `principles_items` (3 items, 656 bytes) came back empty from a
 * save that edited nothing.
 *
 * The fix (decision recorded in the task file, Option A): a field ABSENT from
 * the request keeps the value the page already holds. An explicit empty
 * submission still clears — merging must not break the one behaviour that is
 * correct.
 *
 * The endpoint is exercised through a real child process (the harness
 * established by tests/api/LocalesConfigLockTest.php): fake session, CSRF
 * pool and request globals, then require the production endpoint. Everything
 * past api/bootstrap.php is the production code path. Writes land in
 * tests/tmp/ (Decision 0016), never in tracked content/.
 */
final class PageUpdatePreservesAbsentFieldsTest extends TestCase
{
    private string $dir = '';

    private string $configFile = '';

    private string $pageDir = '';

    private string $itemsJson = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = TESTS_DIR . '/tmp/page-update-merge-' . uniqid('', true);
        $this->pageDir = $this->dir . '/content/01.home';
        mkdir($this->pageDir, 0777, true);
        $this->configFile = $this->dir . '/site-config.php';
        $this->itemsJson = json_encode([
            ['name' => 'The Interval', 'text' => 'In der Musik ist die Pause alles.'],
            ['name' => 'The Form', 'text' => 'Typografie, Layout, Hierarchie.'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // Fixture: the blueprint the endpoint collects fields from.
        file_put_contents($this->pageDir . '/_fields.yml', <<<YAML
fields:
  subtitle:
    type: text
    label: Subtitle
  principles_items:
    type: structure
    label: Principles
    fields:
      name:
        type: text
      text:
        type: text
  closing_text:
    type: text
    label: Closing
YAML);

        // Stored state, written through the production Content/Save path.
        $page = new \gestalt\Page($this->pageDir, 'home');
        $saved = $page->save([
            'title' => 'Home',
            'subtitle' => 'Original subtitle',
            'principles_items' => $this->itemsJson,
            'closing_text' => 'Keep me',
        ]);
        $this->assertTrue($saved, 'the fixture page must save');

        $this->writeConfig();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function testSavingASubsetOfFieldsPreservesTheAbsentOnes(): void
    {
        // The autosave scenario: title changed, everything else not submitted.
        $this->postUpdate([
            'title' => 'Renamed',
            'template' => 'default',
        ]);

        $this->assertSame('Renamed', $this->storedField('title'));
        $this->assertSame(
            'Keep me',
            $this->storedField('closing_text'),
            'a blueprint field absent from the request must keep its stored value (PANELUI-08)'
        );
        $this->assertSame(
            $this->itemsJson,
            $this->storedField('principles_items'),
            'a structure field absent from the request must keep its stored JSON (PANELUI-08)'
        );
    }

    public function testAnExplicitEmptySubmissionStillClearsTheField(): void
    {
        // The merge must not break the correct half of the contract: a field
        // the form DID submit as empty is an explicit clear.
        $this->postUpdate([
            'title' => 'Home',
            'template' => 'default',
            'subtitle' => '',
        ]);

        $this->assertSame('', $this->storedField('subtitle'), 'an explicit empty submission must clear');
        $this->assertSame('Keep me', $this->storedField('closing_text'), 'absent fields stay untouched next to it');
    }

    public function testASubmittedStructureFieldIsStillUpdated(): void
    {
        $newItems = json_encode([['name' => 'Only', 'text' => 'One block.']], JSON_UNESCAPED_SLASHES);

        $this->postUpdate([
            'title' => 'Home',
            'template' => 'default',
            'principles_items' => $newItems,
        ]);

        $this->assertSame($newItems, $this->storedField('principles_items'), 'a submitted value must win over the stored one');
        $this->assertSame('Keep me', $this->storedField('closing_text'));
    }

    /**
     * @param array<string, string> $post
     */
    private function postUpdate(array $post): void
    {
        // Decision 0063: the endpoint refuses writes that carry no version
        // claim. The harness claims the CURRENT stored state (the equivalent
        // of a client that just loaded the page), which is the honest happy
        // path for these PANELUI-08 merge claims — staleness has its own
        // suite (ContentVersionConflictTest).
        //
        // Deliberately NOT via new Page(): Page's constructor runs
        // loadContent(), which populates the mtime-keyed page_content cache —
        // and a child write inside the same second keeps the same mtime, so
        // the later read would serve stale fields. ContentReader over the raw
        // bytes is the same canonical map (fieldsOnDisk uses exactly this),
        // and the blueprint names are read from _fields.yml directly.
        $stored = \gestalt\utils\ContentReader::read(
            (string) file_get_contents($this->pageDir . '/index.md')
        );
        $bpRaw = \gestalt\utils\YamlParser::parse((string) file_get_contents($this->pageDir . '/_fields.yml'));
        $declared = \gestalt\utils\FieldVersion::declaredForPage(array_keys($bpRaw['fields'] ?? []));
        $version = \gestalt\utils\FieldVersion::compute($stored, $declared);

        $post = array_merge([
            '_slug' => 'home',
            '_csrf_token' => 'testtoken',
            'version' => $version['token'],
            'field_versions' => $version['fields'],
        ], $post);

        file_put_contents(
            $this->dir . '/child.php',
            "<?php\n"
            . "define('SITE_CONFIG_FILE', \$argv[1]);\n"
            . "define('CONTENT_DIR', \$argv[2]);\n"
            . "define('RATE_LIMITING_DISABLED', true);\n"
            . "session_start();\n"
            . "\$_SESSION['auth_user'] = ['username' => 'tester', 'role' => 'admin', 'logged_in_at' => time(), 'last_activity' => time(), 'password_changed_at' => time()];\n"
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/api/pages/update.php';\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_POST = json_decode(\$argv[3], true) ?: [];\n"
            . "register_shutdown_function(function () { echo \"DONE\\n\"; });\n"
            . "echo \"STARTED\\n\"; flush();\n"
            . "require \$argv[4] . '/api/pages/update.php';\n"
        );

        $pipes = [];
        $proc = proc_open(
            ['php', $this->dir . '/child.php', $this->configFile, $this->dir . '/content', json_encode($post), dirname(__DIR__, 3)],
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

        $err = @file_get_contents($this->dir . '/child.err');
        $errSuffix = ($err !== false && $err !== '') ? ' child stderr: ' . trim($err) : '';
        $this->assertStringContainsString('"success":true', $out, 'the endpoint must accept the save. child: ' . $out . $errSuffix);
    }

    private function storedField(string $name): ?string
    {
        clearstatcache(true, $this->pageDir . '/index.md');
        $page = new \gestalt\Page($this->pageDir, 'home');

        return $page->content($name);
    }

    /**
     * Scratch config — never the real site/config.php (Decision 0016).
     */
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