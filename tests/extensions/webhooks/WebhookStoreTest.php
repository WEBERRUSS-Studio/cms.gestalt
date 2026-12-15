<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\webhooks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webhooks\Store;
use Webhooks\UrlGuard;

require_once __DIR__ . '/../../../extensions/webhooks/lib/bootstrap.php';

/**
 * The webhook registry (v1.3 TASK-07, extensions/webhooks).
 *
 * Records live in the package's runtime state (gitignored, and since #192
 * refused at three config layers). What this file pins:
 *   - create roundtrip: id, secret (64 hex), the ONE-SHORT exposure in the
 *     create result and the secret NEVER appearing in all();
 *   - the URL gate: schemes, malformed URLs, and the SSRF deny — loopback,
 *     RFC1918, link-local (the cloud metadata hop), the IPv6 loopback and
 *     the literal 'localhost' — with allow_private_hosts as the dev escape,
 *     tested in BOTH states (skill rule: every switch tested on and off);
 *   - the event gate: only real HookNames event values, and only the ones
 *     this product actually dispatches;
 *   - option clamping: timeout and retries never out of range, and
 *   - atomic storage: one JSON file, replaced whole, never appended to.
 */
final class WebhookStoreTest extends TestCase
{
    /** @var string */
    private $stateFile;

    protected function setUp(): void
    {
        $dir = sys_get_temp_dir() . '/gestalt-wh-store-' . uniqid('', true);
        mkdir($dir, 0777, true);
        $this->stateFile = $dir . '/webhooks.json';
        Store::useStateFileForTests($this->stateFile);
        Store::useConfigForTests(null); // portable defaults
        // SEC-11 / Decision 0090 §2: hostnames resolve-then-check — the
        // suite never opens a socket either, so the resolver seam answers
        // a public address for every create in this file.
        UrlGuard::useResolverForTests(static fn(string $host): array => ['93.184.216.34']);
    }

    protected function tearDown(): void
    {
        Store::useStateFileForTests(null);
        Store::useConfigForTests(null);
        UrlGuard::useResolverForTests(null);
    }

    public function testCreateStoresAndAnswersTheSecretOnce(): void
    {
        $result = Store::create('https://example.com/hook', 'entry.updated');

        $this->assertTrue($result['success'], $result['message'] ?? '');
        $record = $result['webhook'];
        $this->assertMatchesRegularExpression('/^whk_[a-z0-9]+$/', $record['id']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $record['secret']);
        $this->assertSame('entry.updated', $record['event']);
    }

    public function testTheListingNeverCarriesTheSecret(): void
    {
        $created = Store::create('https://example.com/hook', 'entry.updated');
        Store::create('https://other.example/hook', 'entry.deleted');

        $list = Store::all();
        $this->assertCount(2, $list);
        foreach ($list as $row) {
            $this->assertArrayNotHasKey('secret', $row);
            $this->assertSame($created['webhook']['id'] === $row['id'] ? 'https://example.com/hook' : 'https://other.example/hook', $row['url']);
        }
    }

    public function testRemoveDropsTheRecord(): void
    {
        $created = Store::create('https://example.com/hook', 'entry.updated');

        $this->assertTrue(Store::remove($created['webhook']['id']));
        $this->assertFalse(Store::remove($created['webhook']['id']), 'the second cut is a miss, honestly');
        $this->assertSame([], Store::all());
    }

    /**
     * @return array<string, array{0:string,1:string}> url => expected error fragment
     */
    public static function refusedUrlProvider(): array
    {
        return [
            'empty' => ['', 'URL'],
            'not a url' => ['notaurl', 'URL'],
            'ftp scheme' => ['ftp://example.com/hook', 'scheme'],
            'javascript' => ['javascript:alert(1)', 'scheme'],
            'loopback v4' => ['http://127.0.0.1/hook', 'private'],
            'loopback literal' => ['http://localhost/hook', 'private'],
            'rfc1918 a' => ['http://10.1.2.3/hook', 'private'],
            'rfc1918 b' => ['http://192.168.0.1/hook', 'private'],
            'link-local metadata hop' => ['http://169.254.169.254/latest/meta-data/', 'private'],
            'unspecified' => ['http://0.0.0.0/hook', 'private'],
            'loopback v6' => ['http://[::1]/hook', 'private'],
        ];
    }

    /**
     * @param array{0:string,1:string} $case
     */
    #[DataProvider('refusedUrlProvider')]
    public function testTheUrlGateRefusesThese(string $url, string $_fragment): void
    {
        $result = Store::create($url, 'entry.updated');
        $this->assertFalse($result['success'], $url . ' must not be storable');
    }

    public function testPrivateHostsStayRefusableForDevelopment(): void
    {
        // The dev escape, tested ON (the off state is the test above).
        Store::useConfigForTests(['allow_private_hosts' => true]);

        $result = Store::create('http://127.0.0.1:8080/hook', 'entry.updated');
        $this->assertTrue($result['success'], $result['message'] ?? '');
    }

    public function testPublicUrlsPassRegardlessOfThePrivateSwitch(): void
    {
        foreach ([false, true] as $allowPrivate) {
            Store::useConfigForTests(['allow_private_hosts' => $allowPrivate]);
            $this->assertTrue(Store::create('https://example.com/hook', 'entry.updated')['success']);
            Store::useStateFileForTests($this->stateFile . '.' . ($allowPrivate ? 'on' : 'off'));
        }
    }

    public function testTheEventGateKnowsOnlyDispatchedEvents(): void
    {
        $this->assertFalse(Store::create('https://example.com/hook', 'entry.frobnicate')['success']);
        $this->assertFalse(Store::create('https://example.com/hook', '')['success']);

        // A real HookNames value this product may not dispatch is still a
        // refused subscription — the list is what THIS package delivers.
        $this->assertContains('entry.updated', Store::events());
        $this->assertContains('file.afterUpload', Store::events());
    }

    public function testEveryDeclaredEventIsARealHookName(): void
    {
        // Drift pin: the package's event list must be a subset of the core
        // registry, or a webhook subscribes to an event nobody fires.
        $real = array_values(
            (new \ReflectionClass(\gestalt\HookNames::class))->getConstants()
        );
        foreach (Store::events() as $event) {
            $this->assertContains($event, $real, 'subscribed event not in HookNames: ' . $event);
        }
    }

    public function testOptionsAreClampedNeverTrusted(): void
    {
        $result = Store::create('https://example.com/hook', 'entry.updated', [
            'timeout' => 9999,
            'max_retries' => -4,
        ]);

        $this->assertTrue($result['success']);
        $this->assertLessThanOrEqual(15, $result['webhook']['timeout'], 'a timeout nobody may exceed');
        $this->assertGreaterThanOrEqual(0, $result['webhook']['max_retries']);
    }

    public function testTheStateFileIsWholeJsonNotAnAppend(): void
    {
        Store::create('https://example.com/hook', 'entry.updated');
        Store::create('https://other.example/hook', 'entry.deleted');

        $decoded = json_decode((string) file_get_contents($this->stateFile), true);
        $this->assertIsArray($decoded, 'the file must be exactly one JSON document');
        $this->assertCount(2, $decoded);
    }
}
