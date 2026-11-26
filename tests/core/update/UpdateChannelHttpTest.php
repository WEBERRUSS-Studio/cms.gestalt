<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\ArtifactVerifier;
use gestalt\PlatformClient;
use gestalt\tests\TestCase;
use gestalt\UpdateChannel;

/**
 * The update path against a real socket: a fixture platform
 * (tests/fixtures/update-platform.php) answering the documented runtime API,
 * driven by the production client, resolved by the production channel logic,
 * and judged by the production verifier.
 *
 * The fixture is a faithful answer shape and an honest counterparty — it signs
 * digests with a real ed25519 key and it will happily serve tampered bytes.
 * What the installation must still do with those bytes is the point of this
 * suite, and no mock proves it: the file has to be hashed and the digest has to
 * verify against a key this installation pinned itself.
 */
class UpdateChannelHttpTest extends TestCase
{
    /** @var resource|null */
    private $server = null;

    private string $dir = '';
    private string $baseUrl = '';

    /** @var array<string, array{secret: string, public: string}> key_id => key material (base64) */
    private array $keys = [];

    private const CURRENT = '0.1.0';

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('sodium_crypto_sign_keypair') || !function_exists('proc_open')) {
            $this->markTestSkipped('sodium and proc_open are required for the fixture platform');
        }

        $this->keys['ws-pinned'] = $this->makeKey();
        $this->keys['ws-foreign'] = $this->makeKey();

        $this->dir = BASE_PATH . '/tests/tmp/update-platform-' . uniqid();
        mkdir($this->dir, 0777, true);

        $this->publish('0.2.0', 'stable', 'ws-pinned');
        $this->publish('0.3.0-beta.1', 'beta', 'ws-pinned');
        $this->writeReleaseFile();

        $this->startServer();
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
            $this->server = null;
        }

        $this->removeDir($this->dir);
        parent::tearDown();
    }

    // ── the check ────────────────────────────────────────────────────────

    public function testStableInstallationSeesTheStableRelease(): void
    {
        $result = $this->channel('stable')->check();

        $this->assertTrue($result['ok'], (string) $result['error']);
        $this->assertSame('0.2.0', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertSame('rel-0.2.0', $result['release_id']);
        $this->assertSame('gestalt-0.2.0.zip', $result['filename']);
        $this->assertSame(hash_file('sha256', $this->dir . '/gestalt-0.2.0.zip'), $result['sha256']);
        // The release list carries no signature — only the download response does
        // (agents/API.md there). A check therefore never knows the signing key yet;
        // nothing may be trusted on the strength of a key id it did not see.
        $this->assertNull($result['key_id']);
    }

    public function testBetaInstallationSeesThePreReleaseAndStableDoesNot(): void
    {
        $stable = $this->channel('stable')->check();
        $beta = $this->channel('beta')->check();

        $this->assertSame('0.2.0', $stable['latest_version']);
        $this->assertSame('0.3.0-beta.1', $beta['latest_version']);
    }

    public function testCheckIsAnonymousWithoutALicenseKey(): void
    {
        $this->channel('stable')->check();

        $request = $this->lastRequest();

        $this->assertSame('GET', $request['method']);
        $this->assertStringContainsString('/products/cms-gestalt/releases', $request['path']);
        $this->assertNull($request['authorization'], 'an installation without a license must not send one');
        $this->assertStringStartsWith('gestalt/', (string) $request['user_agent']);
    }

    public function testLicenseKeyIsSentWhenConfigured(): void
    {
        $channel = new UpdateChannel(
            new PlatformClient($this->baseUrl, 'wls_abc123', 'gestalt/test'),
            'cms-gestalt',
            self::CURRENT,
            'stable',
            ['php' => PHP_VERSION]
        );

        $this->assertTrue($channel->check()['ok']);
        $this->assertSame('Bearer wls_abc123', $this->lastRequest()['authorization']);
    }

    // ── the download and its verification ────────────────────────────────

    public function testDownloadedArtifactVerifiesAgainstThePinnedKey(): void
    {
        $check = $this->channel('stable')->check();
        $target = $this->dir . '/download.zip';

        $result = $this->download($check, $target);

        $this->assertTrue($result['valid'], (string) $result['message']);
        $this->assertSame($check['sha256'], $result['sha256']);
        $this->assertStringContainsString('ws-pinned', (string) $result['message']);
    }

    public function testTamperedArtifactIsRefused(): void
    {
        // The platform is not trusted: it serves different bytes than the
        // release it published. The installation must notice on its own.
        file_put_contents($this->dir . '/gestalt-0.2.0.zip', "PK\x03\x04" . '<?php echo 1;');

        $check = $this->channel('stable')->check();
        $this->assertSame(self::CURRENT, $check['current_version']);

        $target = $this->dir . '/download.zip';
        $result = $this->download($check, $target);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('SHA-256', (string) $result['message']);
    }

    public function testArtifactSignedWithAnUnpinnedKeyIsRefused(): void
    {
        // A valid signature by a key this installation never pinned — the
        // platform published it, and that is not enough.
        $this->keys['ws-pinned'] = $this->keys['ws-foreign'];
        $this->writeReleaseFile();

        $check = $this->channel('stable')->check();
        $target = $this->dir . '/download.zip';

        $result = $this->download($check, $target);

        $this->assertFalse($result['valid']);
    }

    public function testDownloadUrlOnAnotherHostIsRefused(): void
    {
        $client = new PlatformClient($this->baseUrl, null, 'gestalt/test');

        $result = $client->downloadToFile('http://10.0.0.8/artifacts/file/evil.zip', $this->dir . '/evil.zip');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('not the update platform', (string) $result['error']);
        $this->assertFileDoesNotExist($this->dir . '/evil.zip');
    }

    public function testPlatformRefusalIsReportedAndNotInventedAway(): void
    {
        $client = new PlatformClient($this->baseUrl, null, 'gestalt/test');

        $download = $client->requestDownload('rel-does-not-exist');

        $this->assertFalse($download['ok']);
        $this->assertNotNull($download['error']);
        $this->assertNull($download['signed_url']);
    }

    // ── fixture plumbing ─────────────────────────────────────────────────

    private function channel(string $channel): UpdateChannel
    {
        return new UpdateChannel(
            new PlatformClient($this->baseUrl, null, 'gestalt/test'),
            'cms-gestalt',
            self::CURRENT,
            $channel,
            ['php' => PHP_VERSION]
        );
    }

    /**
     * @param array<string, mixed> $check
     * @return array{valid: bool, message: string, sha256: string|null}
     */
    private function download(array $check, string $target): array
    {
        $client = new PlatformClient($this->baseUrl, null, 'gestalt/test');

        $download = $client->requestDownload((string) $check['release_id'], $check['artifact_id'] ?? null);
        $this->assertTrue($download['ok'], (string) $download['error']);

        // The two answers must agree before a byte is trusted.
        $this->assertSame($check['sha256'], $download['sha256']);
        $this->assertSame('ws-pinned', $download['key_id']);

        $transfer = $client->downloadToFile((string) $download['signed_url'], $target);
        $this->assertTrue($transfer['ok'], (string) $transfer['error']);

        return ArtifactVerifier::verify(
            $target,
            $download['sha256'],
            ['key_id' => $download['key_id'], 'signature' => $download['signature']],
            ['ws-pinned' => $this->keys['ws-pinned']['public']]
        );
    }

    /** @return array<string, string> */
    private function makeKey(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [
            'secret' => base64_encode(sodium_crypto_sign_secretkey($pair)),
            'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
        ];
    }

    /**
     * Write one release: an artifact file plus its digest, published with the
     * signature the platform would have stored for it.
     */
    private function publish(string $version, string $channel, string $keyId): void
    {
        $filename = 'gestalt-' . $version . '.zip';
        file_put_contents(
            $this->dir . '/' . $filename,
            "PK\x03\x04" . str_repeat($version, 64)
        );

        $sha256 = (string) hash_file('sha256', $this->dir . '/' . $filename);
        $signature = base64_encode(
            sodium_crypto_sign_detached($sha256, (string) base64_decode($this->keys[$keyId]['secret'], true))
        );

        $this->releases[] = [
            'id' => 'rel-' . $version,
            'version' => $version,
            'channel' => $channel,
            'status' => 'published',
            'published_at' => '2026-11-26T12:00:00Z',
            'release_notes' => '### ' . $version,
            'minimum_requirements' => ['php' => '>=8.1'],
            'artifacts' => [[
                'id' => 'art-' . $version,
                'filename' => $filename,
                'sha256' => $sha256,
                'size_bytes' => (int) filesize($this->dir . '/' . $filename),
                'created_at' => '2026-11-26T12:00:00Z',
            ]],
            'signature' => ['key_id' => $keyId, 'signature' => $signature],
        ];
    }

    /** @var array<int, array<string, mixed>> */
    private array $releases = [];

    private function writeReleaseFile(): void
    {
        file_put_contents($this->dir . '/release.json', json_encode(['releases' => $this->releases]));
    }

    private function startServer(): void
    {
        $port = $this->freePort();
        $this->baseUrl = 'http://127.0.0.1:' . $port;

        $env = getenv();
        $env['FAKE_PLATFORM_DIR'] = $this->dir;
        $env['FAKE_PLATFORM_SECRET'] = $this->keys['ws-pinned']['secret'];

        $log = $this->dir . '/server.log';

        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, BASE_PATH . '/tests/fixtures/update-platform.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
            BASE_PATH,
            $env
        );

        $this->assertIsResource($this->server, 'the fixture platform could not be started');
        $this->waitForServer();
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($socket, 'no free port for the fixture platform');

        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    private function waitForServer(): void
    {
        $address = 'tcp://' . substr($this->baseUrl, strlen('http://'));

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $socket = @stream_socket_client($address, $errno, $errstr, 0.2);

            if ($socket !== false) {
                fclose($socket);
                return;
            }

            usleep(50_000);
        }

        $log = is_file($this->dir . '/server.log') ? (string) file_get_contents($this->dir . '/server.log') : '';

        $this->fail('the fixture platform never answered on ' . $this->baseUrl . "\nserver log:\n" . $log);
    }

    /** @return array<string, mixed> */
    private function lastRequest(): array
    {
        $file = $this->dir . '/last-request.json';
        $this->assertFileExists($file, 'the fixture platform recorded no request');

        return (array) json_decode((string) file_get_contents($file), true);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
