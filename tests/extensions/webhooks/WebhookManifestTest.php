<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\webhooks;

use gestalt\ManifestValidator;
use PHPUnit\Framework\TestCase;
use Webhooks\Store;
use Webhooks\UrlGuard;

require_once __DIR__ . '/../../../extensions/webhooks/lib/bootstrap.php';

/**
 * The manifest half of v1.3 TASK-07: every event the product dispatches and
 * this package promises must be wired to a real hook file, and the manifest
 * must pass the installer's own gate. Drift shape this pins: a webhook
 * subscribed to an event whose listener was never declared — the panel
 * would offer a subscription that never fires.
 *
 * Also pinned: deactivation is inert by construction — every entry point of
 * this package is a manifest hook or an auth-gated endpoint file, so the
 * ExtensionManager's C46 unregister owns the listeners entirely (no
 * self-registered bootstrap listeners to leak).
 */
final class WebhookManifestTest extends TestCase
{
    /** @var array<string,mixed> */
    private $manifest;

    protected function setUp(): void
    {
        $this->manifest = json_decode(
            (string) file_get_contents(dirname(__DIR__, 3) . '/extensions/webhooks/extension.json'),
            true
        );
        // SEC-11 / Decision 0090 §2: the listener-firing test below creates
        // a subscription — hostnames resolve-then-check, and the suite never
        // opens a socket, so the resolver seam answers a public address.
        UrlGuard::useResolverForTests(static fn(string $host): array => ['93.184.216.34']);
    }

    protected function tearDown(): void
    {
        UrlGuard::useResolverForTests(null);
    }

    public function testTheManifestPassesTheInstallerGate(): void
    {
        $this->assertIsArray($this->manifest, 'extension.json must be valid JSON');
        $result = ManifestValidator::validateExtensionManifest($this->manifest);

        $this->assertTrue(
            (bool) ($result['valid'] ?? false),
            'manifest rejected: ' . implode('; ', $result['errors'] ?? [])
        );
    }

    public function testEveryOfferedEventHasADeclaredHookFile(): void
    {
        $hooks = $this->manifest['hooks'] ?? [];

        foreach (Store::events() as $event) {
            $this->assertArrayHasKey($event, $hooks, 'no hook declared for offered event: ' . $event);
            $file = dirname(__DIR__, 3) . '/extensions/webhooks/' . ltrim((string) $hooks[$event], './');
            $this->assertFileExists($file, 'declared hook file missing: ' . $hooks[$event]);
        }
    }

    public function testEachHookFileReturnsACallable(): void
    {
        $dir = dirname(__DIR__, 3) . '/extensions/webhooks';
        foreach (($this->manifest['hooks'] ?? []) as $event => $relative) {
            $callable = require $dir . '/' . ltrim((string) $relative, './');
            $this->assertIsCallable($callable, 'hook file for ' . $event . ' must return a closure');
        }
    }

    public function testTheSettingsPanelAndEndpointFilesExist(): void
    {
        $dir = dirname(__DIR__, 3) . '/extensions/webhooks';
        // panel_url discovery (api/extensions/index.php) keys on the file.
        $this->assertFileExists($dir . '/panel.php');
        $this->assertFileExists($dir . '/api.php');
    }

    public function testTheWiredListenerFiresAndTheUnwiredOneIsInert(): void
    {
        // The deactivation mechanism is the manager's (C46: it detaches
        // exactly what the manifest registered). This pins the two states
        // for THIS package's files: wired = delivery attempted, detached =
        // nothing happens — the ship checklist's non-vacuity requirement.
        $sent = 0;
        \Webhooks\Dispatcher::useTransportForTests(
            function () use (&$sent): array {
                $sent++;
                return ['status' => 200, 'error' => ''];
            }
        );
        $dir = dirname(__DIR__, 3) . '/extensions/webhooks';
        $listener = require $dir . '/hooks/entry-updated.php';
        \gestalt\Events::on('entry.updated', $listener);

        try {
            $stateFile = sys_get_temp_dir() . '/gestalt-wh-activation-' . uniqid('', true) . '.json';
            \Webhooks\Store::useStateFileForTests($stateFile);
            \Webhooks\Store::create('https://example.com/hook', 'entry.updated');

            \gestalt\Events::dispatch('entry.updated', null);
            $this->assertSame(1, $sent, 'wired: the manifest listener delivers');

            \gestalt\Events::removeListener('entry.updated', $listener);
            \gestalt\Events::dispatch('entry.updated', null);
            $this->assertSame(1, $sent, 'detached (the deactivation state): nothing is delivered');
        } finally {
            \gestalt\Events::removeListener('entry.updated', $listener);
            \Webhooks\Store::useStateFileForTests(null);
            \Webhooks\Dispatcher::useTransportForTests(null);
        }
    }
}
