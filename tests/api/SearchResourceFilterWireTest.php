<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The search endpoint answers the resource layer like its siblings (SEC-17).
 *
 * api/search.php was the one endpoint reading across resources without the
 * filter: naming `?collection=legal` searched a blocked collection, and the
 * no-parameter search ran over every Collection::all(). The exposure armed
 * with the first resource-protected content — this pin arms the FIX with the
 * same fixture shape, so the filter is proven where it matters: the whole
 * door, spawned as the GateEnvelopeTest family spawns it, session planted,
 * query planted, the endpoint file itself under test.
 *
 * Three arms, red-first (all three answered wrong before the fix):
 *   1. cross-collection search for a restricted editor answers only their
 *      collections' hits — the legal hit is not in the list;
 *   2. naming a blocked collection answers 403, the same answer siblings
 *      show.php/index.php give for the same shape;
 *   3. an admin's cross-collection search still sees both collections — the
 *      filter is a filter, not a new default-deny.
 */
final class SearchResourceFilterWireTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-search-filter-' . uniqid('', true);
        mkdir($this->dir . '/content/collections/news', 0777, true);
        mkdir($this->dir . '/content/collections/legal', 0777, true);
        mkdir($this->dir . '/content/trash', 0777, true);
        mkdir($this->dir . '/content/revisions', 0777, true);

        // GateEnvelopeTest's mirror: the repo rides by symlink, content and
        // .cache stay the sandbox's own.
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
                ['username' => 'editor1', 'password' => $hash, 'role' => 'redakteur', 'password_changed_at' => time()],
            ],
            // The armed block: editor1 may only touch the news collection.
            'resource_permissions' => [
                'users' => ['editor1' => ['collection' => ['news']]],
            ],
            'cache' => ['enabled' => false],
        ], true) . ';');

        // No blueprint/fields block: the collection falls back to the house
        // default list (title, date, excerpt, content) and the search's
        // fallback fields reach the body — ContentReader:106 puts the body
        // under 'content'.
        foreach (['news', 'legal'] as $collection) {
            file_put_contents(
                $this->dir . "/content/collections/$collection/_config.yml",
                "name: " . ucfirst($collection) . "\ntemplate: $collection\n"
            );
        }
        // One hit per collection on the same term — before the fix the
        // restricted editor's search returned BOTH.
        file_put_contents(
            $this->dir . '/content/collections/news/aenderung.md',
            "---\ntitle: Aenderung\nstatus: published\n---\n\nDer Begriff Recherche steht hier.\n"
        );
        file_put_contents(
            $this->dir . '/content/collections/legal/vertrag.md',
            "---\ntitle: Vertrag\nstatus: published\n---\n\nAuch hier steht Recherche im Text.\n"
        );
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testTheCrossCollectionSearchAnswersOnlyPermittedCollections(): void
    {
        $response = $this->spawn('GET', 'api/search.php?q=recherche', 'editor1');

        $this->assertSame(200, $response['status']);
        $slugs = array_column($response['body']['data']['results'] ?? [], 'slug');
        $collections = array_column($response['body']['data']['results'] ?? [], 'collectionName');

        $this->assertContains('aenderung', $slugs, 'the permitted collection still answers');
        $this->assertNotContains('vertrag', $slugs, 'the blocked collection\'s entry is not in the list');
        $this->assertNotContains('Legal', $collections, 'no hit row names the blocked collection');
    }

    public function testNamingABlockedCollectionAnswersTheSiblingsAnswer(): void
    {
        $response = $this->spawn('GET', 'api/search.php?q=recherche&collection=legal', 'editor1');

        $this->assertSame(
            403,
            $response['status'],
            'the same shape entries show.php answers 403 for must not search here'
        );
    }

    public function testTheAdminCrossCollectionSearchStillSpansEveryCollection(): void
    {
        $response = $this->spawn('GET', 'api/search.php?q=recherche', 'admin1');

        $this->assertSame(200, $response['status']);
        $slugs = array_column($response['body']['data']['results'] ?? [], 'slug');

        $this->assertContains('aenderung', $slugs);
        $this->assertContains('vertrag', $slugs, 'the filter never becomes a default-deny for the unblocked role');
    }

    /**
     * @return array{status:int, body:array<string,mixed>}
     */
    private function spawn(string $method, string $endpoint, string $username): array
    {
        $child = $this->dir . '/child.php';
        $sessionLines = "\$_SESSION['auth_user'] = " . var_export([
            'username' => $username,
            'role' => $username === 'admin1' ? 'admin' : 'redakteur',
            'logged_in_at' => time(),
            'last_activity' => time(),
            'password_changed_at' => time(),
        ], true) . ";\n";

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
            . "ini_set('error_log', \$argv[2] . '/gate-error.log');\n"
            . $sessionLines
            . $queryLines
            . "\$_SERVER['REQUEST_METHOD'] = \$argv[1];\n"
            . "\$_SERVER['SCRIPT_NAME'] = \$argv[3];\n"
            . "\$_SERVER['REQUEST_URI'] = \$argv[3];\n"
            . "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 200); });\n"
            . "require \$argv[2] . \$argv[3];\n"
        );

        exec(
            sprintf(
                'php %s %s %s %s 2>&1',
                escapeshellarg($child),
                escapeshellarg($method),
                escapeshellarg($this->dir),
                escapeshellarg($path)
            ),
            $output
        );
        $raw = implode("\n", $output);

        $status = (int) preg_replace('/.*STATUS:/s', '', $raw);
        $body = json_decode(preg_replace('/\nSTATUS:\d+$/s', '', $raw), true);

        return ['status' => $status ?: 0, 'body' => is_array($body) ? $body : []];
    }
}
