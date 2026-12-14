<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\Application;
use gestalt\utils\EditClaims;
use PHPUnit\Framework\TestCase;

/**
 * Editing claims (EDT-01, Decision 0074): advisory presence with a TTL.
 *
 * The promise under test is the decision's arithmetic: a claim that keeps
 * heartbeating lives, a claim that stops is gone at TTL, a takeover breaks
 * the OTHER users' claims only, and the store can never litter — one file,
 * pruned on every touch, never a sidecar in the content tree. Nothing here
 * touches a save: that half belongs to FieldVersionTest (Decision 0063).
 *
 * Config rides the Application's config property (the ClientIpTest seam);
 * the store rides CACHE_DIR, which tests/bootstrap.php already isolates
 * under tests/tmp/.
 */
final class EditClaimsTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $configBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->configBackup = $this->config();
        $this->clearStore();
    }

    protected function tearDown(): void
    {
        $this->setConfig($this->configBackup);
        $this->clearStore();
        parent::tearDown();
    }

    public function testAClaimIsVisibleToTheNextEditorAndCarriesItsTimes(): void
    {
        $claims = EditClaims::claim('entry', 'abc123', 'redakteur');

        $this->assertSame(['redakteur'], array_keys($claims));
        $this->assertGreaterThan(0, $claims['redakteur']['since']);
        $this->assertLessThanOrEqual(time(), $claims['redakteur']['seen']);
    }

    public function testTwoEditorsSeeEachOtherAndNeitherIsRefused(): void
    {
        // 0074 § 1: advisory presence — a second claim never blocks the first.
        EditClaims::claim('entry', 'abc123', 'admin');
        $claims = EditClaims::claim('entry', 'abc123', 'redakteur');

        $this->assertEqualsCanonicalizing(['admin', 'redakteur'], array_keys($claims));
    }

    public function testAReleaseTakesTheSeatOutOfTheWindow(): void
    {
        EditClaims::claim('page', 'about', 'admin');
        EditClaims::claim('page', 'about', 'redakteur');

        $claims = EditClaims::release('page', 'about', 'admin');

        $this->assertSame(['redakteur'], array_keys($claims));
    }

    public function testAStoppedHeartbeatDiesAtTtl(): void
    {
        $this->setConfig(['editClaim' => ['ttl' => 1]]);
        EditClaims::claim('entry', 'gone', 'redakteur');

        sleep(2);

        $this->assertSame([], EditClaims::view('entry', 'gone'));
    }

    public function testAHeartbeatMovesTheExpiry(): void
    {
        $this->setConfig(['editClaim' => ['ttl' => 2]]);
        EditClaims::claim('entry', 'alive', 'redakteur');
        sleep(1);
        EditClaims::claim('entry', 'alive', 'redakteur'); // heartbeat
        sleep(1);

        // Two seconds on the clock — past the first claim's expiry, well
        // inside the heartbeat's.
        $this->assertSame(['redakteur'], array_keys(EditClaims::view('entry', 'alive')));
    }

    public function testATakeoverBreaksEveryOtherClaimAndKeepsItsOwn(): void
    {
        EditClaims::claim('entry', 'busy', 'redakteur');
        EditClaims::claim('entry', 'busy', 'admin');

        $claims = EditClaims::claim('entry', 'busy', 'admin', true);

        $this->assertSame(['admin'], array_keys($claims), 'takeover keeps the taker, breaks the rest');
    }

    public function testExpiredClaimsAreDeletedNotMerelyHidden(): void
    {
        // 0074 § 2: the read is the sweep — dead claims leave no rows behind.
        // (The raw-store read tolerates a foreign cache flush — the scratch
        // CACHE_DIR is shared with the cache suite: no row is the promise,
        // a missing file is an even emptier answer to it.)
        $this->setConfig(['editClaim' => ['ttl' => 1]]);
        EditClaims::claim('entry', 'dead', 'redakteur');
        sleep(2);

        $this->assertSame([], EditClaims::view('entry', 'dead'));

        $decoded = json_decode((string) @file_get_contents($this->storePath()), true);
        $this->assertTrue(
            !is_array($decoded) || ($decoded['entry:dead'] ?? []) === [],
            'the store row is swept, not flagged'
        );
    }

    public function testAPathShapedIdIsRefusedAndTheStoreStaysClean(): void
    {
        $this->assertSame([], EditClaims::claim('entry', '../evil', 'redakteur'));
        $this->assertSame([], EditClaims::claim('entry', '', 'redakteur'));
        $this->assertSame([], EditClaims::claim('widget', 'ok-id', 'redakteur'));

        $this->assertSame([], EditClaims::view('entry', '../evil'));
        $this->assertFileDoesNotExist($this->storePath(), 'a refused door does not even open the store');
    }

    public function testTheWholeStoreIsOneFileHoweverManyDocumentsAreClaimed(): void
    {
        // The `.md.lock` litter lesson, pinned: the mechanism creates no
        // per-document sidecar. (The scratch CACHE_DIR carries other tests'
        // cache files — the claim's own footprint is what this measures.)
        EditClaims::claim('entry', 'one', 'admin');
        EditClaims::claim('entry', 'two', 'admin');
        EditClaims::claim('page', 'three', 'admin');

        $decoded = json_decode((string) file_get_contents($this->storePath()), true);
        $this->assertCount(3, $decoded, 'three documents, one store file');

        $this->assertSame(
            [$this->storePath()],
            glob(dirname($this->storePath()) . '/*claim*'),
            'the claim mechanism adds exactly one file to the cache root'
        );
        $litter = [];
        $walk = static function (string $dir) use (&$walk, &$litter): void {
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dir . '/' . $entry;
                if (is_dir($path)) {
                    $walk($path);
                } elseif (str_contains($entry, 'claim')) {
                    $litter[] = $path;
                }
            }
        };
        $walk(CONTENT_DIR);
        $this->assertSame([], $litter, 'claims never enter the content tree');
    }

    private function storePath(): string
    {
        return (defined('CACHE_DIR') ? CACHE_DIR : BASE_PATH . '/.cache') . '/edit-claims.json';
    }

    private function clearStore(): void
    {
        if (is_file($this->storePath())) {
            unlink($this->storePath());
        }
    }

    /** @return array<string,mixed> */
    private function config(): array
    {
        $property = new \ReflectionProperty(Application::class, 'config');

        return (array) $property->getValue(Application::instance());
    }

    /** @param array<string,mixed> $config */
    private function setConfig(array $config): void
    {
        $property = new \ReflectionProperty(Application::class, 'config');
        $property->setValue(Application::instance(), $config);
    }
}
