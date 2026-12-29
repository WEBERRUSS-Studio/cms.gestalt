<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;
use gestalt\utils\YamlParser;

/**
 * PILLAR-07 wave 3 — the five content-bundle endpoints answer every route
 * with the wire shape they answered before the move.
 *
 * The endpoints are thin by design: the URL, the gate, the request reading
 * and the response envelope stay; the domain moves behind module services
 * (PILLAR-07 wave 3). These tests pin the contract the panel actually sees —
 * envelope, status code, message wording, gate refusals — through the real
 * endpoint in a child process, so a move that changes a byte of the wire
 * fails here and not in the browser.
 *
 * Same child-process mechanics as LocalesEndpointActionsTest (wave 2): fake
 * session and CSRF pool, scratch config and scratch content tree (nothing here writes to the real content/), cache disabled so the
 * fixtures are what the endpoints see, everything past api/bootstrap.php is
 * the production code path. The status line comes from a shutdown function,
 * because the endpoints decide the code and then exit.
 */
final class ContentBundleEndpointsTest extends TestCase
{
    private string $dir = '';

    private string $configFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-wave3-' . uniqid('', true);
        mkdir($this->dir, 0755, true);
        $this->configFile = $this->dir . '/config.php';
        $this->writeConfig();
        $this->writeFixtures();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    // ========================
    // api/activity/index.php
    // ========================

    public function testActivityGetAnswersTheFeedShape(): void
    {
        $response = $this->spawn('api/activity/index.php', 'GET');

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);

        $data = $response['body']['data'];
        $this->assertSame(4, $data['pagination']['total']);
        $this->assertSame(1, $data['pagination']['current_page']);
        $this->assertSame(50, $data['pagination']['per_page']);
        $this->assertSame(1, $data['pagination']['total_pages']);
        $this->assertSame(
            ['pages' => 2, 'collections' => 1, 'entries' => 1, 'files' => 0, 'trash' => 1],
            $data['stats']
        );

        // Newest first, deterministically: the home edit (now), the demo edit
        // an hour earlier (mtimes pinned in writeFixtures), then the trash
        // event (2026-01-02), then the revision (2026-01-01). The page title
        // is the directory slug — the endpoint never reads frontmatter.
        $this->assertSame('page', $data['activities'][0]['type']);
        $this->assertSame('home', $data['activities'][0]['title']);
        $this->assertSame('page', $data['activities'][1]['type']);
        $this->assertSame('trash', $data['activities'][2]['type']);
        $this->assertSame('hello', $data['activities'][2]['title']);
        $this->assertSame('revision', $data['activities'][3]['type']);
        $this->assertSame('initial revision', $data['activities'][3]['description']);
    }

    public function testActivityPaginationSlicesAndEchoesTheRequestedPage(): void
    {
        $response = $this->spawn('api/activity/index.php', 'GET', ['page' => '2', 'limit' => '2']);

        $this->assertSame(200, $response['status']);
        $data = $response['body']['data'];
        $this->assertSame(2, $data['pagination']['per_page']);
        $this->assertSame(2, $data['pagination']['current_page']);
        $this->assertSame(2, $data['pagination']['total_pages']);
        $this->assertCount(2, $data['activities']);

        // A page beyond the end is echoed, not clamped: the slice comes back
        // empty and current_page keeps the requested number (pinning the wire
        // as it is — the panel never asks for page 99, and a move must not
        // quietly improve behavior).
        $response = $this->spawn('api/activity/index.php', 'GET', ['page' => '99', 'limit' => '2']);

        $this->assertSame(99, $response['body']['data']['pagination']['current_page']);
        $this->assertCount(0, $response['body']['data']['activities']);
    }

    public function testActivityRefusesNonGet(): void
    {
        $response = $this->spawn('api/activity/index.php', 'POST');

        $this->assertSame(405, $response['status']);
        $this->assertSame(
            ['success' => false, 'message' => 'method not allowed.', 'errors' => []],
            $response['body']
        );
    }

    public function testActivityRefusesAnonymous(): void
    {
        $response = $this->spawn('api/activity/index.php', 'GET', [], [], false);

        $this->assertSame(401, $response['status']);
        $this->assertFalse($response['body']['success']);
        $this->assertSame('Authentication required.', $response['body']['message']);
        $this->assertStringEndsWith('/panel/', $response['body']['redirect']);
    }

    // ========================
    // api/pages/blueprint.php
    // ========================

    public function testPageBlueprintGetRequiresASlug(): void
    {
        $response = $this->spawn('api/pages/blueprint.php', 'GET');

        $this->assertSame(400, $response['status']);
        $this->assertSame(
            [
                'success' => false,
                'message' => 'page slug is required.',
                'errors' => ['slug' => 'A page slug is required.'],
            ],
            $response['body']
        );
    }

    public function testPageBlueprintGetAnswersTheRawFieldsAndSchema(): void
    {
        $response = $this->spawn('api/pages/blueprint.php', 'GET', ['slug' => 'demo']);

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);

        $data = $response['body']['data'];
        $this->assertSame('demo', $data['slug']);
        $this->assertSame(
            ['title' => ['type' => 'text', 'label' => 'Title', 'required' => true],
             'body' => ['type' => 'markdown', 'label' => 'Body']],
            $data['fields'],
            'GET answers the raw stored fields — the endpoint never expands them'
        );
        $this->assertArrayHasKey('title', $data['formSchema']);
        $this->assertArrayHasKey('body', $data['formSchema']);
        $this->assertSame(
            ['text', 'textarea', 'markdown', 'email', 'url', 'number', 'date', 'time',
             'checkbox', 'select', 'multiselect', 'tags', 'image', 'file', 'structure',
             'blocks', 'section'],
            $data['allowedTypes']
        );
    }

    public function testPageBlueprintGetUnknownSlugIs404(): void
    {
        $response = $this->spawn('api/pages/blueprint.php', 'GET', ['slug' => 'ghost']);

        $this->assertSame(404, $response['status']);
        $this->assertSame(
            ['success' => false, 'message' => 'page not found.', 'errors' => []],
            $response['body']
        );
    }

    public function testPageBlueprintPostRejectsInvalidJson(): void
    {
        $response = $this->spawn('api/pages/blueprint.php', 'POST', [], [
            'slug' => 'demo',
            'fields' => 'not-json',
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertSame(
            [
                'success' => false,
                'message' => 'Invalid fields JSON.',
                'errors' => ['fields' => 'fields must be valid JSON.'],
            ],
            $response['body']
        );
    }

    public function testPageBlueprintPostRefusesAMissingTitle(): void
    {
        $response = $this->spawn('api/pages/blueprint.php', 'POST', [], [
            'slug' => 'demo',
            'fields' => '{}',
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(422, $response['status']);
        $this->assertFalse($response['body']['success']);
        $this->assertSame('Blueprint validation failed.', $response['body']['message']);
        $this->assertSame(
            ['title' => 'The title field is required and cannot be removed.'],
            $response['body']['errors']
        );
    }

    public function testPageBlueprintPostRefusesAnUnknownType(): void
    {
        $response = $this->spawn('api/pages/blueprint.php', 'POST', [], [
            'slug' => 'demo',
            'fields' => json_encode([
                'title' => ['type' => 'text', 'label' => 'T'],
                'bogus' => ['type' => 'xyz', 'label' => 'B'],
            ]),
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(422, $response['status']);
        $this->assertSame(
            ['bogus' => 'Unknown field type: xyz'],
            $response['body']['errors']
        );
    }

    public function testPageBlueprintPostWritesAndReloads(): void
    {
        $fields = [
            'title' => ['type' => 'text', 'label' => 'T', 'required' => true],
            'lead' => ['type' => 'text', 'label' => 'L'],
        ];
        $response = $this->spawn('api/pages/blueprint.php', 'POST', [], [
            'slug' => 'demo',
            'fields' => json_encode($fields),
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);
        $this->assertSame('demo', $response['body']['data']['slug']);
        $this->assertSame($fields, $response['body']['data']['fields']);
        $this->assertArrayHasKey('formSchema', $response['body']['data']);

        // The write landed in the scratch tree — the endpoint's own reload
        // answered from disk, not from the request payload.
        $written = $this->parseYamlFile($this->dir . '/content/02.demo/_fields.yml');
        $this->assertSame('text', $written['fields']['title']['type'] ?? null);
        $this->assertSame('text', $written['fields']['lead']['type'] ?? null);
    }

    public function testPageBlueprintPostRefusesAWrongMethod(): void
    {
        $response = $this->spawn('api/pages/blueprint.php', 'PUT', ['slug' => 'demo']);

        $this->assertSame(405, $response['status']);
        $this->assertFalse($response['body']['success']);
    }

    // ========================
    // api/collections/update.php
    // ========================

    public function testCollectionsUpdateRefusesGet(): void
    {
        $response = $this->spawn('api/collections/update.php', 'GET');

        $this->assertSame(405, $response['status']);
        $this->assertFalse($response['body']['success']);
    }

    public function testCollectionsUpdateRequiresAName(): void
    {
        $response = $this->spawn('api/collections/update.php', 'POST', [], [
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertSame(
            [
                'success' => false,
                'message' => 'Collection name is required.',
                'errors' => ['name' => 'A collection name is required.'],
            ],
            $response['body']
        );
    }

    public function testCollectionsUpdateUnknownCollectionIs404(): void
    {
        $response = $this->spawn('api/collections/update.php', 'POST', [], [
            'name' => 'ghost',
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(404, $response['status']);
        $this->assertSame(
            ['success' => false, 'message' => 'collection not found.'],
            $response['body'],
            'this endpoint predates the envelope — the manual wire has no errors key'
        );
    }

    public function testCollectionsUpdateWritesAndPreservesTheBaseConfig(): void
    {
        $response = $this->spawn('api/collections/update.php', 'POST', [], [
            'name' => 'news',
            'title' => 'News!',
            'fields' => 'a, b',
            'softDeletes' => 'true',
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(200, $response['status']);
        $this->assertSame(
            ['success' => true, 'message' => 'collection updated successfully.'],
            array_intersect_key($response['body'], array_flip(['success', 'message']))
        );
        $this->assertArrayHasKey('data', $response['body']);

        // C44: a config-only update must not drop what it does not carry —
        // softDeletes and revisions survive a payload that never mentions them.
        $config = $this->parseYamlFile($this->dir . '/content/collections/news/_config.yml');
        $this->assertSame('News!', $config['name'] ?? null, 'the title input is written as the collection name');
        $this->assertTrue($config['softDeletes'] ?? null, 'softDeletes survives an absent key');
        $this->assertFalse($config['revisions'] ?? null, 'revisions survives an absent key');
        $this->assertSame('text', $config['blueprint']['fields']['title']['type'] ?? null);
    }

    public function testCollectionsUpdateKeepsSoftDeletesWhenAbsent(): void
    {
        $response = $this->spawn('api/collections/update.php', 'POST', [], [
            'name' => 'news',
            'title' => 'Nur Titel',
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(200, $response['status']);

        $config = $this->parseYamlFile($this->dir . '/content/collections/news/_config.yml');
        $this->assertTrue(
            $config['softDeletes'] ?? null,
            'absent softDeletes means "keep", never "remove" (C44)'
        );
    }

    // ========================
    // api/blueprints/update.php
    // ========================

    public function testBlueprintsUpdateRefusesGet(): void
    {
        $response = $this->spawn('api/blueprints/update.php', 'GET');

        $this->assertSame(405, $response['status']);
        $this->assertSame(
            ['success' => false, 'message' => 'method not allowed.', 'errors' => []],
            $response['body']
        );
    }

    public function testBlueprintsUpdateRequiresCollectionAndBlueprint(): void
    {
        $response = $this->spawn('api/blueprints/update.php', 'POST', [], [
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertSame(
            [
                'success' => false,
                'message' => 'Collection name is required.',
                'errors' => ['collection' => 'A collection name is required.'],
            ],
            $response['body']
        );

        $response = $this->spawn('api/blueprints/update.php', 'POST', [], [
            'collection' => 'news',
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertSame(
            [
                'success' => false,
                'message' => 'Blueprint data is required.',
                'errors' => ['blueprint' => 'Blueprint JSON is required.'],
            ],
            $response['body']
        );
    }

    public function testBlueprintsUpdateRejectsInvalidJson(): void
    {
        $response = $this->spawn('api/blueprints/update.php', 'POST', [], [
            'collection' => 'news',
            'blueprint' => 'nope',
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertSame(
            [
                'success' => false,
                'message' => 'Invalid blueprint JSON.',
                'errors' => ['blueprint' => 'Blueprint must be valid JSON.'],
            ],
            $response['body']
        );
    }

    public function testBlueprintsUpdateUnknownCollectionIs404(): void
    {
        $response = $this->spawn('api/blueprints/update.php', 'POST', [], [
            'collection' => 'ghost',
            'blueprint' => '{}',
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(404, $response['status']);
        $this->assertSame(
            ['success' => false, 'message' => 'Collection not found.', 'errors' => []],
            $response['body']
        );
    }

    public function testBlueprintsUpdateWritesTheFieldsFile(): void
    {
        $blueprint = [
            'fields' => [
                'title' => ['type' => 'text', 'label' => 'T'],
                'body' => ['type' => 'markdown', 'label' => 'B'],
            ],
        ];
        $response = $this->spawn('api/blueprints/update.php', 'POST', [], [
            'collection' => 'news',
            'blueprint' => json_encode($blueprint),
            '_csrf_token' => 'testtoken',
        ]);

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);
        $this->assertSame('News', $response['body']['data']['collection'], 'the reloaded collection answers its config name');
        $this->assertSame(2, $response['body']['data']['fieldCount']);

        $written = $this->parseYamlFile($this->dir . '/content/collections/news/_fields.yml');
        $this->assertSame('text', $written['fields']['title']['type'] ?? null);
    }

    // ========================
    // api/components/index.php
    // ========================

    public function testComponentsListAnswersTheShape(): void
    {
        $response = $this->spawn('api/components/index.php', 'GET');

        $this->assertSame(200, $response['status']);
        $this->assertTrue($response['body']['success']);

        $data = $response['body']['data'];
        $this->assertSame(2, $data['count']);
        $this->assertSame(['card', 'hero'], array_column($data['components'], 'name'));

        $hero = $data['components'][1];
        $this->assertSame('site/components/hero.php', $hero['file']);
        $this->assertGreaterThan(0, $hero['size']);
        $this->assertGreaterThan(0, $hero['lastModified']);
        $this->assertSame(['home'], $hero['usedBy'], 'the usage scan finds the template calling component()');
        $this->assertSame([], $data['components'][0]['usedBy']);
    }

    public function testComponentsListRefusesANonAdmin(): void
    {
        $response = $this->spawn('api/components/index.php', 'GET', [], [], true, 'eddie', 'editor');

        $this->assertSame(403, $response['status']);
       // API-04 : the permission gate answers the one error
        // envelope — errors present, empty.
        $this->assertSame(
            ['success' => false, 'message' => 'Insufficient privileges.', 'errors' => []],
            $response['body']
        );
    }

    // QUALITY-124: broken trash metadata is an error response, not an empty
    // listing or a missing-entry 404. The non-debug body must not leak the
    // metadata path carried by the model exception.
    public function testTrashReadsReportInvalidMetadataAsAnError(): void
    {
        $this->write($this->dir . '/content/trash/news/hello.trash.json', '{not valid json');

        $listing = $this->spawn('api/trash/index.php', 'GET', ['collection' => 'news']);
        $this->assertSame(500, $listing['status'], json_encode($listing['body']));
        $this->assertFalse($listing['body']['success']);
        $this->assertSame('An internal error occurred.', $listing['body']['message']);
        $this->assertNull($listing['body']['error']);
        $this->assertStringNotContainsString('hello.trash.json', json_encode($listing['body']));

        $show = $this->spawn('api/trash/show.php', 'GET', ['collection' => 'news', 'slug' => 'hello']);
        $this->assertSame(500, $show['status'], json_encode($show['body']));
        $this->assertFalse($show['body']['success']);
        $this->assertSame('Failed to retrieve trashed entry.', $show['body']['message']);
        $this->assertNull($show['body']['error']);
        $this->assertStringNotContainsString('hello.trash.json', json_encode($show['body']));
    }

    // ========================
    // Harness
    // ========================

    /**
     * Scratch config — never the real site/config.php. Cache
     * off: the fixtures are what the endpoints see, and nothing here may
     * write to the shared .cache/.
     */
    private function writeConfig(): void
    {
        file_put_contents(
            $this->configFile,
            "<?php\n\nreturn " . var_export([
                'users' => [
                    ['username' => 'tester', 'password' => 'x', 'role' => 'admin', 'password_changed_at' => time()],
                    ['username' => 'eddie', 'password' => 'x', 'role' => 'editor', 'password_changed_at' => time()],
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

    /**
     * The fixture tree every endpoint reads from: two pages (one with a
     * blueprint), one collection with an entry, one revision, one trash item,
     * two components and one template that uses the second.
     */
    private function writeFixtures(): void
    {
        $content = $this->dir . '/content';

        $this->write($content . '/01.home/index.md', "---\ntitle: Home\n---\n\nHome.\n");
        $this->write($content . '/02.demo/index.md', "---\ntitle: Demo Page\n---\n\nDemo.\n");
        // Deterministic mtimes for the two page-edit activities. The feed
        // sorts by timestamp with a STABLE usort, so equal mtimes fall back
        // to discovery order — and whether the two fixture writes share a
        // second is a timing accident. Under CI load the boundary was crossed
        // and the feed answered demo-first (measured 2026-12-09, PR #87 run
        // 5303; reproduced locally by a one-second pause between the writes).
        // Pinning the order removes the accident: home is edited an hour
        // after demo, both far newer than the trash/revision fixtures.
        touch($content . '/02.demo/index.md', time() - 3600);
        touch($content . '/01.home/index.md', time());
        // Production shape: dumpFields() writes, and the endpoint reads, a
        // `fields:`-wrapped map (the round-trip guard proves it on write).
        $this->write($content . '/02.demo/_fields.yml', implode("\n", [
            'fields:',
            '  title:',
            '    type: text',
            '    label: Title',
            '    required: true',
            '  body:',
            '    type: markdown',
            '    label: Body',
            '']),
        );

        $this->write($content . '/collections/news/_config.yml', implode("\n", [
            'name: News',
            'template: news',
            'entryTemplate: news-item.php',
            'blueprint:',
            '  fields:',
            '    title:',
            '      type: text',
            '      label: Title',
            '    body:',
            '      type: markdown',
            '      label: Body',
            'softDeletes: true',
            'revisions: false',
            '']),
        );
        $this->write($content . '/collections/news/2026-01-01.hello.md', "---\ntitle: Hello\n---\n\nFirst.\n");

        // Int timestamps: the endpoint formats with date(), and production
        // stores them as ints (Revision casts (int)$data['createdAt']).
        $this->write($content . '/trash/news/hello.trash.json', json_encode([
            'originalSlug' => 'hello',
            'deletedBy' => 'tester',
            'deletedAt' => strtotime('2026-01-02T00:00:00Z'),
        ]));
        $this->write($content . '/trash/news/hello.md', "---\ntitle: Hello\n---\n\nTrashed.\n");

        $this->write($content . '/revisions/news/hello/2026-01-01T00-00-00.json', json_encode([
            'version' => 1,
            'entrySlug' => 'hello',
            'changeSummary' => 'initial revision',
            'collectionName' => 'news',
            'changedBy' => 'tester',
            'createdAt' => strtotime('2026-01-01T00:00:00Z'),
        ]));

        $site = $this->dir . '/site';
        $this->write($site . '/components/card.php', "<?php // card component\n");
        $this->write($site . '/components/hero.php', "<?php // hero component\n");
        $this->write($site . '/templates/home.php', "<?php\n\ncomponent('hero', ['title' => 'Hi']);\n");
    }

    /**
     * The project's own parser — the pecl yaml extension is not a dependency.
     */
    private function parseYamlFile(string $path): array
    {
        return YamlParser::parse((string) file_get_contents($path));
    }

    private function write(string $path, string $contents): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($path, $contents);
    }

    /**
     * Fork the real endpoint against the scratch tree and answer
     * ['status' => int, 'body' => array] — the status from a shutdown
     * function, the body from stdout.
     */
    private function spawn(
        string $endpoint,
        string $method,
        array $get = [],
        array $post = [],
        bool $authenticated = true,
        string $username = 'tester',
        string $role = 'admin'
    ): array {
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
                    'username' => $username,
                    'role' => $role,
                    'logged_in_at' => time(),
                    'last_activity' => time(),
                    'password_changed_at' => time(),
                ], true) . ";\n"
                : '')
            . "\$_SESSION['_csrf_token_pool'] = ['testtoken'];\n"
            . "\$_SERVER['REQUEST_METHOD'] = " . var_export($method, true) . ";\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/' . " . var_export($endpoint, true) . ";\n"
            . "\$_SERVER['REQUEST_URI'] = '/' . " . var_export($endpoint, true) . ";\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "\$_GET = " . var_export($get, true) . ";\n"
            . "\$_POST = " . var_export($post, true) . ";\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require " . var_export($repo, true) . " . '/' . " . var_export($endpoint, true) . ";\n";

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