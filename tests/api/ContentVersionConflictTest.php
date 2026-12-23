<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * Decision 0063 (QUALITY-55): the wire contract at both content write doors —
 * `api/entries/update.php` and `api/pages/update.php`.
 *
 * The unit matrix (`FieldVersionTest`) proves the merge rule; this suite
 * proves the DOORS: a write without a well-formed claim is the defined 400,
 * a same-field divergence is the 409 carrying the current state and a fresh
 * claim — and that 409 writes nothing and records no revision — while the
 * C55 different-field merge stays silent and a saved token refreshes the
 * claim so consecutive saves do not self-conflict.
 *
 * Endpoints run in real child processes (the harness established by
 * tests/api/LocalesConfigLockTest.php and PageUpdatePreservesAbsentFieldsTest):
 * fake session, CSRF pool, request globals — everything past the require is
 * production code. Writes land in tests/tmp/. The child
 * cannot carry HTTP status codes (output precedes headers), so the bodies
 * are the assertions; they are distinct per refusal class.
 */
final class ContentVersionConflictTest extends TestCase
{
    private string $dir = '';

    private string $configFile = '';

    private string $collectionName = 'q55conflict';

    private string $entryFile = '';

    private string $globalsCollectionName = 'q55globals';

    private string $globalsFile = '';

    private string $pageDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = TESTS_DIR . '/tmp/version-conflict-' . uniqid('', true);
        $this->configFile = $this->dir . '/site-config.php';
        $this->entryFile = $this->dir . '/content/collections/' . $this->collectionName . '/story.md';
        $this->globalsFile = $this->dir . '/content/collections/' . $this->globalsCollectionName . '/globals.md';
        $this->pageDir = $this->dir . '/content/01.home';

        mkdir(dirname($this->entryFile), 0777, true);
        mkdir(dirname($this->globalsFile), 0777, true);
        mkdir($this->pageDir, 0777, true);

        file_put_contents(
            $this->dir . '/content/collections/' . $this->collectionName . '/_config.yml',
            "name: {$this->collectionName}\n"
            . "title: Version Conflict Test\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
            . "    body:\n"
            . "      type: markdown\n"
            . "    status:\n"
            . "      type: select\n"
            . "      options:\n"
            . "        draft: Draft\n"
            . "        published: Published\n"
        );
        file_put_contents($this->entryFile, "---\ntitle: Original title\nbody: Original body\nstatus: draft\n___id: stable-id\n---\n");

        file_put_contents(
            $this->dir . '/content/collections/' . $this->globalsCollectionName . '/_config.yml',
            "name: {$this->globalsCollectionName}\n"
            . "title: Globals Version Contract\n"
            . "type: globals\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
            . "    body:\n"
            . "      type: markdown\n"
        );
        file_put_contents($this->globalsFile, "---\ntitle: Original globals title\nbody: Original globals body\n___id: globals-id\n---\n");

        file_put_contents($this->pageDir . '/_fields.yml', <<<YAML
fields:
  subtitle:
    type: text
    label: Subtitle
YAML);
        file_put_contents($this->pageDir . '/index.md', "---\ntitle: Home\nsubtitle: Original subtitle\n___id: page-id\n---\n");

        $this->writeConfig();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    // --- the entry door ---------------------------------------------------

    public function testEntryWriteWithoutATokenIsTheDefined400(): void
    {
        $bytesBefore = (string) file_get_contents($this->entryFile);

        $out = $this->spawn('api/entries/update.php', [
            'collection' => $this->collectionName,
            'entryId' => 'story',
            'title' => 'No claim at all',
        ]);

        $this->assertStringContainsString('"success":false', $out);
        $this->assertStringContainsString('version token is required', $out);
        $this->assertSame($bytesBefore, file_get_contents($this->entryFile), 'the 400 writes nothing');
    }

    public function testEntryWriteWithAMalformedTokenIsTheDefined400(): void
    {
        $claim = $this->entryClaim();

        $out = $this->spawn('api/entries/update.php', [
            'collection' => $this->collectionName,
            'entryId' => 'story',
            'title' => 'Tampered claim',
            'version' => 'W/"' . substr($claim['token'], 0, 16) . '"', // an ETag is not a claim (0052)
            'field_versions' => $claim['fields'],
        ]);

        $this->assertStringContainsString('"success":false', $out);
        $this->assertStringContainsString('version token is required', $out);
    }

    public function testEntrySameFieldDivergenceIsA409WithStateAndNoWriteNoRevision(): void
    {
        $claim = $this->entryClaim(); // as if loaded before writer B moved in

        // Writer B: the token-less path (an import, a CLI save) — title moved.
        $this->setStoredTitle('Written by B');

        $out = $this->spawn('api/entries/update.php', [
            'collection' => $this->collectionName,
            'entryId' => 'story',
            'title' => 'Written by A',
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]);

        $body = $this->jsonBody($out);
        $this->assertNotNull($body, 'the endpoint must answer JSON: ' . $out);
        $this->assertFalse($body['success']);
        $this->assertStringContainsString('Save conflict', $body['message']);
        $this->assertSame(['title'], $body['conflict_fields']);
        $this->assertSame('Written by B', $body['current']['title'], 'the answer carries the current state');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $body['version'], 'and a fresh claim');

        $this->assertStringContainsString(
            'title: Written by B',
            (string) file_get_contents($this->entryFile),
            'the 409 writes nothing — B stands'
        );
        $this->assertStringNotContainsString('Written by A', (string) file_get_contents($this->entryFile));
        $this->assertSame(
            0,
            $this->revisionCount(),
            'the 409 records no revision (B wrote as a raw token-less writer; the collision adds none)'
        );
    }

    public function testEntryDifferentFieldStaysASilentMerge(): void
    {
        // C55 re-pinned through the new door: B moved `body`, A's claim is
        // stale, A changed only `title` — the write succeeds, B's body is
        // kept, no 409 anywhere.
        $claim = $this->entryClaim();
        file_put_contents(
            $this->entryFile,
            "---\ntitle: Original title\nbody: Body from B\nstatus: draft\n___id: stable-id\n---\n"
        );

        $out = $this->spawn('api/entries/update.php', [
            'collection' => $this->collectionName,
            'entryId' => 'story',
            'title' => 'Title from A',
            'body' => 'Original body', // carried unchanged by A's form
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]);

        $body = $this->jsonBody($out);
        $this->assertNotNull($body, $out);
        $this->assertTrue($body['success'], 'the disjoint merge must stay silent: ' . $out);

        $bytes = (string) file_get_contents($this->entryFile);
        $this->assertStringContainsString('title: Title from A', $bytes);
        $this->assertStringContainsString('Body from B', $bytes, "A's stale form value must not overwrite B");
    }

    public function testEntrySuccessCarriesAFreshTokenAndTheNextSavePasses(): void
    {
        $claim = $this->entryClaim();

        $out = $this->spawn('api/entries/update.php', [
            'collection' => $this->collectionName,
            'entryId' => 'story',
            'title' => 'First save',
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]);
        $body = $this->jsonBody($out);
        $this->assertTrue($body['success'] ?? false, $out);
        $fresh = $body['data']['data']['version'] ?? null;
        $freshMap = $body['data']['data']['field_versions'] ?? null;
        $this->assertNotNull($fresh, 'the success response must carry the post-write claim');
        $this->assertNotSame($claim['token'], $fresh, 'the token moved with the write');

        $second = $this->spawn('api/entries/update.php', [
            'collection' => $this->collectionName,
            'entryId' => 'story',
            'title' => 'Second save',
            'version' => $fresh,
            'field_versions' => $freshMap,
        ]);
        $secondBody = $this->jsonBody($second);
        $this->assertTrue($secondBody['success'] ?? false, 'a claim from the last save must not self-conflict: ' . $second);
        $this->assertStringContainsString('title: Second save', (string) file_get_contents($this->entryFile));
    }

    public function testGlobalsMarkerEditAndConsecutiveSaveUseTheFreshClaim(): void
    {
        $listed = $this->jsonBody($this->spawn('api/collections/show.php', [
            'name' => $this->globalsCollectionName,
        ]));
        $entry = $listed['data']['entries'][0] ?? null;
        $this->assertIsArray($entry, 'the singleton is loaded through the collection read');
        $this->assertNotEmpty($entry['version'] ?? null);
        $this->assertIsArray($entry['field_versions'] ?? null);

        $first = $this->jsonBody($this->spawn('api/entries/update.php', [
            'collection' => $this->globalsCollectionName,
            'entryId' => $entry['id'] ?? 'globals',
            'title' => 'Globals marker one',
            'version' => $entry['version'],
            'field_versions' => $entry['field_versions'],
        ]));
        $this->assertTrue($first['success'] ?? false, 'the loaded singleton claim must write');
        $this->assertStringContainsString('title: Globals marker one', (string) file_get_contents($this->globalsFile));

        $fresh = $first['data']['data']['version'] ?? null;
        $freshMap = $first['data']['data']['field_versions'] ?? null;
        $this->assertNotNull($fresh, 'the globals success carries the post-write claim');
        $second = $this->jsonBody($this->spawn('api/entries/update.php', [
            'collection' => $this->globalsCollectionName,
            'entryId' => $entry['id'] ?? 'globals',
            'title' => 'Globals marker two',
            'version' => $fresh,
            'field_versions' => $freshMap,
        ]));
        $this->assertTrue($second['success'] ?? false, 'the refreshed claim must not self-conflict');
        $this->assertStringContainsString('title: Globals marker two', (string) file_get_contents($this->globalsFile));
    }

    public function testGlobalsStaleClaimIsAConflictAndItsFreshClaimCanOverwrite(): void
    {
        $claim = $this->globalsClaim();
        file_put_contents($this->globalsFile, "---\ntitle: Written by B\nbody: Original globals body\n___id: globals-id\n---\n");

        $conflict = $this->jsonBody($this->spawn('api/entries/update.php', [
            'collection' => $this->globalsCollectionName,
            'entryId' => 'globals',
            'title' => 'Written by A',
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]));
        $this->assertFalse($conflict['success'] ?? true);
        $this->assertSame(['title'], $conflict['conflict_fields'] ?? null);
        $this->assertSame('Written by B', $conflict['current']['title'] ?? null);
        $this->assertNotEmpty($conflict['version'] ?? null);
        $this->assertStringContainsString('title: Written by B', (string) file_get_contents($this->globalsFile));

        $overwrite = $this->jsonBody($this->spawn('api/entries/update.php', [
            'collection' => $this->globalsCollectionName,
            'entryId' => 'globals',
            'title' => 'Written by A',
            'version' => $conflict['version'],
            'field_versions' => $conflict['field_versions'],
        ]));
        $this->assertTrue($overwrite['success'] ?? false, 'the 409 fresh claim must permit overwrite');
        $this->assertStringContainsString('title: Written by A', (string) file_get_contents($this->globalsFile));
    }

    public function testCollectionListClaimsDriveTwoIndependentStatusWrites(): void
    {
        $secondFile = dirname($this->entryFile) . '/second.md';
        file_put_contents(
            $secondFile,
            "---\ntitle: Second title\nbody: Second body\nstatus: draft\n___id: second-id\n---\n"
        );

        $listed = $this->jsonBody($this->spawn('api/collections/show.php', [
            'name' => $this->collectionName,
        ]));
        $entries = $listed['data']['entries'] ?? [];
        $this->assertCount(2, $entries, 'both records must come from the list read door');

        foreach ($entries as $entry) {
            $this->assertNotEmpty($entry['version'] ?? null);
            $this->assertIsArray($entry['field_versions'] ?? null);
            $updated = $this->jsonBody($this->spawn('api/entries/update.php', [
                'collection' => $this->collectionName,
                'entryId' => $entry['base_id'] ?? $entry['id'],
                'status' => 'published',
                'version' => $entry['version'],
                'field_versions' => $entry['field_versions'],
            ]));
            $this->assertTrue($updated['success'] ?? false, 'the list claim must write its own record');
        }

        $after = $this->jsonBody($this->spawn('api/collections/show.php', [
            'name' => $this->collectionName,
        ]));
        foreach ($after['data']['entries'] ?? [] as $entry) {
            $this->assertSame('published', $entry['status'] ?? $entry['fields']['status'] ?? null);
        }
    }

    public function testEntryRenameOntoAnOccupiedSlugIsA409AndWritesNothing(): void
    {
        $occupantFile = dirname($this->entryFile) . '/occupied.md';
        file_put_contents($occupantFile, "---\ntitle: Occupant\nbody: Keep me\n___id: occupant-id\n---\n");
        $sourceBefore = (string) file_get_contents($this->entryFile);
        $occupantBefore = (string) file_get_contents($occupantFile);
        $claim = $this->entryClaim();

        $out = $this->spawn('api/entries/update.php', [
            'collection' => $this->collectionName,
            'entryId' => 'story',
            'slug' => 'occupied',
            'title' => 'Renamed',
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]);

        $body = $this->jsonBody($out);
        $this->assertNotNull($body, $out);
        $this->assertFalse($body['success']);
        $this->assertStringContainsString('slug is already in use', $body['message']);
        $this->assertSame(['slug' => 'This slug belongs to another entry.'], $body['errors']);
        $this->assertSame($sourceBefore, file_get_contents($this->entryFile));
        $this->assertSame($occupantBefore, file_get_contents($occupantFile));
        $this->assertSame(0, $this->revisionCount());
    }

    // --- the page door (parity) --------------------------------------------

    public function testPageWriteWithoutATokenIsTheDefined400(): void
    {
        $bytesBefore = (string) file_get_contents($this->pageDir . '/index.md');

        $out = $this->spawn('api/pages/update.php', [
            '_slug' => 'home',
            'title' => 'No claim',
            'template' => 'default',
        ]);

        $this->assertStringContainsString('"success":false', $out);
        $this->assertStringContainsString('version token is required', $out);
        $this->assertSame($bytesBefore, file_get_contents($this->pageDir . '/index.md'));
    }

    public function testPageSameFieldDivergenceIsA409WithStateAndNoWriteNoRevision(): void
    {
        $claim = $this->pageClaim();

        // Writer B moves title on disk first.
        file_put_contents(
            $this->pageDir . '/index.md',
            "---\ntitle: Home from B\nsubtitle: Original subtitle\n___id: page-id\n---\n"
        );

        $out = $this->spawn('api/pages/update.php', [
            '_slug' => 'home',
            'title' => 'Home from A',
            'template' => 'default',
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]);

        $body = $this->jsonBody($out);
        $this->assertNotNull($body, $out);
        $this->assertFalse($body['success']);
        $this->assertStringContainsString('Save conflict', $body['message']);
        $this->assertSame(['title'], $body['conflict_fields']);
        $this->assertSame('Home from B', $body['current']['title']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $body['version']);

        $this->assertStringContainsString('title: Home from B', (string) file_get_contents($this->pageDir . '/index.md'));
        $this->assertSame(0, $this->revisionCount(), 'the page 409 records no revision either');
    }

    public function testPageSuccessCarriesAFreshTokenAndTheNextSavePasses(): void
    {
        $claim = $this->pageClaim();

        $out = $this->spawn('api/pages/update.php', [
            '_slug' => 'home',
            'title' => 'Saved once',
            'template' => 'default',
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]);
        $body = $this->jsonBody($out);
        $this->assertTrue($body['success'] ?? false, $out);
        $fresh = $body['data']['version'] ?? null;
        $this->assertNotNull($fresh, 'the page success carries the post-write claim');

        $second = $this->spawn('api/pages/update.php', [
            '_slug' => 'home',
            'title' => 'Saved twice',
            'template' => 'default',
            'version' => $fresh,
            'field_versions' => $body['data']['field_versions'],
        ]);
        $this->assertStringContainsString('"success":true', $second);
    }

    public function testLegacyPageWriteInitializesMissingIdentityAndRefreshesClaim(): void
    {
        file_put_contents(
            $this->pageDir . '/index.md',
            "---\ntitle: Legacy home\nsubtitle: Original subtitle\n---\n"
        );
        $claim = $this->pageClaim();

        $out = $this->spawn('api/pages/update.php', [
            '_slug' => 'home',
            'title' => 'Legacy home updated',
            'template' => 'default',
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]);
        $body = $this->jsonBody($out);

        $this->assertNotNull($body, $out);
        $this->assertTrue($body['success'] ?? false, 'the legacy page save must succeed: ' . $out);
        $bytes = (string) file_get_contents($this->pageDir . '/index.md');
        $this->assertMatchesRegularExpression('/^___id:\\s*[0-9a-f]{32}$/m', $bytes);
        $this->assertNotSame($claim['token'], $body['data']['version'] ?? null, 'the success response refreshes the claim');
        $this->assertArrayHasKey('___id', $body['data']['field_versions'] ?? []);
    }

    public function testLegacyPageConcurrentTitleConflictDoesNotReportIdentityConflict(): void
    {
        file_put_contents(
            $this->pageDir . '/index.md',
            "---\ntitle: Original home\nsubtitle: Original subtitle\n---\n"
        );
        $claim = $this->pageClaim();
        $writerB = "---\ntitle: Home from B\nsubtitle: Original subtitle\n---\n";
        file_put_contents($this->pageDir . '/index.md', $writerB);

        $out = $this->spawn('api/pages/update.php', [
            '_slug' => 'home',
            'title' => 'Home from A',
            'template' => 'default',
            'version' => $claim['token'],
            'field_versions' => $claim['fields'],
        ]);
        $body = $this->jsonBody($out);

        $this->assertNotNull($body, $out);
        $this->assertFalse($body['success'] ?? true);
        $this->assertSame(['title'], $body['conflict_fields'] ?? null, 'the identity is not a user-field conflict');
        $this->assertSame($writerB, file_get_contents($this->pageDir . '/index.md'), 'the 409 writes nothing');
        $this->assertSame(0, $this->revisionCount(), 'the 409 records no revision');
    }

    // --- harness -----------------------------------------------------------

    /**
     * @return array<string,mixed>|null
     */
    private function jsonBody(string $out): ?array
    {
        // The child echoes the response JSON and the DONE marker on the same
        // line boundary — take the outermost JSON object of the capture.
        $start = strpos($out, '{');
        $end = strrpos($out, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $decoded = json_decode(substr($out, $start, $end - $start + 1), true);

        return is_array($decoded) ? $decoded : null;
    }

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

    /** @return array{token:string, fields:array<string,string>} */
    private function globalsClaim(): array
    {
        $stored = \gestalt\utils\ContentReader::read((string) file_get_contents($this->globalsFile));
        $config = \gestalt\utils\YamlParser::parse(
            (string) file_get_contents($this->dir . '/content/collections/' . $this->globalsCollectionName . '/_config.yml')
        );
        $declared = \gestalt\utils\FieldVersion::declaredForEntry($config['blueprint']['fields'] ?? []);

        return \gestalt\utils\FieldVersion::compute($stored, $declared);
    }

    /** @return array{token:string, fields:array<string,string>} */
    private function pageClaim(): array
    {
        $stored = \gestalt\utils\ContentReader::read((string) file_get_contents($this->pageDir . '/index.md'));
        $bp = \gestalt\utils\YamlParser::parse((string) file_get_contents($this->pageDir . '/_fields.yml'));
        $declared = \gestalt\utils\FieldVersion::declaredForPage(array_keys($bp['fields'] ?? []));

        return \gestalt\utils\FieldVersion::compute($stored, $declared);
    }

    /** The token-less writer path (an import): rewrites the stored title. */
    private function setStoredTitle(string $title): void
    {
        file_put_contents(
            $this->entryFile,
            "---\ntitle: {$title}\nbody: Original body\nstatus: draft\n___id: stable-id\n---\n"
        );
    }

    private function revisionCount(): int
    {
        $found = 0;
        $base = $this->dir . '/content/revisions';
        if (!is_dir($base)) {
            return 0;
        }
        $stack = [$base];
        while ($stack !== []) {
            $dir = array_pop($stack);
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dir . '/' . $entry;
                if (is_dir($path)) {
                    $stack[] = $path;
                } else {
                    $found++;
                }
            }
        }

        return $found;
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
            ['php', $this->dir . '/child.php', $this->configFile, $this->dir . '/content', json_encode($post), dirname(__DIR__, 2), '/' . $endpoint],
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
