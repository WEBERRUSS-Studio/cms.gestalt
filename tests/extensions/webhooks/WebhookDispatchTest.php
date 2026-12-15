<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\webhooks;

use gestalt\ExtensionManager;
use PHPUnit\Framework\TestCase;
use Webhooks\Dispatcher;
use Webhooks\Store;
use Webhooks\UrlGuard;

require_once __DIR__ . '/../../../extensions/webhooks/lib/bootstrap.php';

/**
 * Delivery (v1.3 TASK-07, extensions/webhooks).
 *
 * The transport is the seam — the test replaces curl with a recorder, so
 * these pins run offline. What they hold:
 *   - only the subscribed event fires (a webhook on entry.deleted must not
 *     see an entry.updated);
 *   - the body carries {webhook_id, event, timestamp, data} with the object
 *     normalized (id/slug/collection/title for an entry — never the whole
 *     PHP object, never an absolute filesystem path);
 *   - X-Webhook-Signature is HMAC-SHA256 over the exact transmitted body,
 *     pinned against an independently computed vector;
 *   - Iron Loop: a throwing transport is contained and the OTHER webhooks
 *     still fire; a 5xx retries up to max_retries and then rests;
 *   - the per-request budget: when the wall clock runs out, the rest is
 *     skipped and logged — the row's own "delivery blocks the request"
 *     risk answered honestly (this product has no queue to defer to).
 */
final class WebhookDispatchTest extends TestCase
{
    /** @var string */
    private $stateFile;

    /** @var list<array{webhook: array<string,mixed>, body: string, headers: list<string>}> */
    private $sent = [];

    protected function setUp(): void
    {
        $dir = sys_get_temp_dir() . '/gestalt-wh-dispatch-' . uniqid('', true);
        mkdir($dir, 0777, true);
        $this->stateFile = $dir . '/webhooks.json';
        Store::useStateFileForTests($this->stateFile);
        Store::useConfigForTests(null);
        $this->sent = [];
        // SEC-11 / Decision 0090 §2: hostnames resolve-then-check at BOTH
        // doors — the suite never opens a socket either, so the resolver
        // seam answers a public address by default; the dispatch-door pins
        // below swap it mid-test (the rebinding shape).
        UrlGuard::useResolverForTests(static fn(string $host): array => ['93.184.216.34']);
    }

    protected function tearDown(): void
    {
        Store::useStateFileForTests(null);
        Store::useConfigForTests(null);
        Dispatcher::useTransportForTests(null);
        UrlGuard::useResolverForTests(null);
    }

    /** @return callable recording an ok delivery */
    private function okTransport(): callable
    {
        return function (array $webhook, string $body, array $headers): array {
            $this->sent[] = ['webhook' => $webhook, 'body' => $body, 'headers' => $headers];
            return ['status' => 200, 'error' => ''];
        };
    }

    public function testOnlyTheSubscribedEventFires(): void
    {
        $entry = Store::create('https://example.com/entry-hook', 'entry.updated')['webhook'];
        Store::create('https://example.com/delete-hook', 'entry.deleted');

        Dispatcher::useTransportForTests($this->okTransport());
        Dispatcher::fire('entry.updated', $this->entryDuck('note-1', 'my-note', 'notes', 'My note'));

        $this->assertCount(1, $this->sent);
        $this->assertSame($entry['id'], $this->sent[0]['webhook']['id']);
    }

    public function testTheBodyIsNormalizedJsonWithSignatureOverTheExactBytes(): void
    {
        $created = Store::create('https://example.com/entry-hook', 'entry.updated');
        $secret = $created['webhook']['secret'];

        Dispatcher::useTransportForTests($this->okTransport());
        Dispatcher::fire('entry.updated', $this->entryDuck('note-2', 'my-note', 'notes', 'My note'));

        $this->assertCount(1, $this->sent);
        $payload = json_decode($this->sent[0]['body'], true);
        $this->assertSame('entry.updated', $payload['event']);
        $this->assertSame($created['webhook']['id'], $payload['webhook_id']);
        $this->assertIsInt($payload['timestamp']);
        $this->assertSame(
            ['id' => 'note-2', 'slug' => 'my-note', 'collection' => 'notes', 'title' => 'My note'],
            $payload['data']['entry']
        );

        $signatureHeader = null;
        foreach ($this->sent[0]['headers'] as $header) {
            if (str_starts_with($header, 'X-Webhook-Signature: ')) {
                $signatureHeader = substr($header, strlen('X-Webhook-Signature: '));
            }
        }
        $this->assertNotNull($signatureHeader, 'the signature header must travel');
        $this->assertSame(
            hash_hmac('sha256', $this->sent[0]['body'], $secret),
            $signatureHeader,
            'the signature must verify against the exact transmitted bytes'
        );
    }

    public function testTheKnownHmacVectorIsStable(): void
    {
        // Computed independently of the implementation (php -r on the same
        // string) — a sign() that "adapts" its input breaks here.
        $this->assertSame(
            'bf1e6501b7fa928ec2391fea9dd90af3c9ad1b7b1ef6ff319c25940cec746bf8',
            Dispatcher::sign('topsecret', '{"a":1}')
        );
    }

    public function testAThrowingTransportIsContainedAndTheChainContinues(): void
    {
        Store::create('https://boom.example/hook', 'entry.updated');
        $second = Store::create('https://fine.example/hook', 'entry.updated')['webhook'];

        $calls = 0;
        Dispatcher::useTransportForTests(
            function (array $webhook, string $body, array $headers) use (&$calls): array {
                $calls++;
                if ($webhook['url'] === 'https://boom.example/hook') {
                    throw new \RuntimeException('transport exploded');
                }
                $this->sent[] = ['webhook' => $webhook, 'body' => $body, 'headers' => $headers];
                return ['status' => 200, 'error' => ''];
            }
        );

        Dispatcher::fire('entry.updated', $this->entryDuck('n', 'n', 'notes', 'N'));

        $this->assertGreaterThanOrEqual(1, $calls, 'the boom one was attempted');
        $this->assertCount(1, $this->sent, 'the healthy one still fired');
        $this->assertSame($second['id'], $this->sent[0]['webhook']['id']);
    }

    public function testFiveXXRetriesUpToMaxRetriesThenRests(): void
    {
        Store::create('https://flaky.example/hook', 'entry.updated', ['max_retries' => 2]);

        $attempts = 0;
        Dispatcher::useTransportForTests(
            function (array $webhook, string $body, array $headers) use (&$attempts): array {
                $attempts++;
                return ['status' => 500, 'error' => ''];
            }
        );

        Dispatcher::fire('entry.updated', $this->entryDuck('n', 'n', 'notes', 'N'));
        $this->assertSame(3, $attempts, 'one attempt plus two retries, never more');
    }

    public function testTheRequestBudgetSkipsTheRestWhenItRunsOut(): void
    {
        Store::useConfigForTests(['delivery_budget_ms' => 100]);
        Store::create('https://slow.example/hook', 'entry.updated');
        Store::create('https://never.example/hook', 'entry.updated');

        Dispatcher::useTransportForTests(
            function (array $webhook, string $body, array $headers): array {
                if ($webhook['url'] === 'https://slow.example/hook') {
                    usleep(150000); // 150 ms against a 100 ms budget
                }
                $this->sent[] = ['webhook' => $webhook, 'body' => $body, 'headers' => $headers];
                return ['status' => 200, 'error' => ''];
            }
        );

        Dispatcher::fire('entry.updated', $this->entryDuck('n', 'n', 'notes', 'N'));
        $this->assertCount(1, $this->sent, 'the budget is a hard stop — the request stays alive');
    }

    public function testASuccessfulDeliveryStampsTheWebhook(): void
    {
        $created = Store::create('https://example.com/hook', 'entry.updated');
        $this->assertSame(0, $created['webhook']['last_triggered_at']);

        Dispatcher::useTransportForTests($this->okTransport());
        Dispatcher::fire('entry.updated', $this->entryDuck('n', 'n', 'notes', 'N'));

        $rows = Store::all();
        $this->assertGreaterThan(0, $rows[0]['last_triggered_at']);
    }

    public function testFileEventsNeverCarryAnAbsolutePath(): void
    {
        Store::create('https://example.com/file-hook', 'file.afterUpload');

        Dispatcher::useTransportForTests($this->okTransport());
        Dispatcher::fire('file.afterUpload', [
            'file' => new class {
                public function path(): string { return '/var/www/private/secret.png'; }
            },
            'originalName' => 'secret.png',
        ]);

        $this->assertCount(1, $this->sent);
        $payload = json_decode($this->sent[0]['body'], true);
        $this->assertSame('secret.png', $payload['data']['file']['name']);
        $this->assertStringNotContainsString('/var/www', $this->sent[0]['body']);
    }

    public function testTheWiringCarriesTheRealExtensionEndToEnd(): void
    {
        // QUALITY-71 — the bypass retold: the same delivery, proven through
        // the real wiring (facade → manifest hook → registered listener →
        // Dispatcher::fire) instead of Dispatcher::fire called directly. The
        // write doors ride this seam from Decision 0085 on, so the pin holds
        // the seam itself honest: the REAL webhooks extension, activated on
        // disk, hears the event dispatched through the manager and delivers
        // the normalized body.
        $dir = sys_get_temp_dir() . '/gestalt-wh-wiring-' . uniqid('', true);
        mkdir($dir . '/extensions', 0777, true);
        mkdir($dir . '/.data', 0777, true);
        symlink(BASE_PATH . '/extensions/webhooks', $dir . '/extensions/webhooks');
        file_put_contents($dir . '/extensions/.settings.json', json_encode(['webhooks' => ['activated' => true]]));

        Store::create('https://example.com/entry-hook', 'entry.updated');
        Dispatcher::useTransportForTests($this->okTransport());

        $reflection = new \ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();
        foreach ([
            'extensionsDir' => $dir . '/extensions',
            'settingsFile' => $dir . '/extensions/.settings.json',
            'userStateFile' => $dir . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        $manager->dispatchEvent('entry.updated', $this->entryDuck('wiring-1', 'my-note', 'notes', 'My note'));

        $this->assertCount(1, $this->sent, 'the wiring must carry the delivery end to end');
        $payload = json_decode($this->sent[0]['body'], true);
        $this->assertSame('entry.updated', $payload['event']);
        $this->assertSame(
            ['id' => 'wiring-1', 'slug' => 'my-note', 'collection' => 'notes', 'title' => 'My note'],
            $payload['data']['entry']
        );

        // C46 — detach the listener; the bus has no removeListener and a
        // leaked one would fire in every later test of the process.
        $manager->deactivate('webhooks');
        exec('rm -rf ' . escapeshellarg($dir));
    }

    /** A duck-typed entry: the normalizer decides by capability, not class. */
    private function entryDuck(string $id, string $slug, string $collection, string $title): object
    {
        return new class ($id, $slug, $collection, $title) {
            public function __construct(
                private string $id,
                private string $slug,
                private string $collection,
                private string $title
            ) {
            }
            public function id(): string { return $this->id; }
            public function slug(): string { return $this->slug; }
            public function collection(): object
            {
                $name = $this->collection;
                return new class ($name) {
                    public function __construct(private string $n) {}
                    public function slug(): string { return $this->n; }
                };
            }
            public function get(string $key): mixed { return $key === 'title' ? $this->title : null; }
        };
    }

    // ── SEC-11 / Decision 0090 §2: the dispatch door ────────────────────────

    /**
     * The rebinding shape, measured: the name passed the create-time door
     * (public answer), then the answer changed — at dispatch the re-
     * resolution refuses. The transport is never reached.
     */
    public function testAReboundTargetIsRefusedAtDispatch(): void
    {
        $created = Store::create('https://rebind.example/hook', 'entry.updated');
        $this->assertTrue($created['success'], $created['message'] ?? '');

        // The create-time answer was public; the dispatch-time answer is not.
        UrlGuard::useResolverForTests(static fn(string $host): array => ['127.0.0.1']);
        Dispatcher::useTransportForTests($this->okTransport());
        Dispatcher::fire('entry.updated', $this->entryDuck('note-1', 'my-note', 'notes', 'My note'));

        $this->assertSame([], $this->sent, 'the rebound target reached the transport');
        $this->assertSame(0, Store::get((string) $created['webhook']['id'])['last_triggered_at']);
    }

    /**
     * Fail-closed at dispatch: a resolver failure refuses the delivery —
     * the budget wall's degradation voice, never a silent pass-through.
     */
    public function testAResolverFailureRefusesTheDelivery(): void
    {
        $created = Store::create('https://flaky-dns.example/hook', 'entry.updated');
        $this->assertTrue($created['success'], $created['message'] ?? '');

        UrlGuard::useResolverForTests(static fn(string $host): bool => false);
        Dispatcher::useTransportForTests($this->okTransport());
        Dispatcher::fire('entry.updated', $this->entryDuck('note-1', 'my-note', 'notes', 'My note'));

        $this->assertSame([], $this->sent, 'the unresolvable target reached the transport');
    }
}
