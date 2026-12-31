<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\ArtifactVerifier;
use gestalt\GitHubReleasesClient;
use gestalt\tests\TestCase;
use gestalt\UpdateChannel;

/**
 * The update path against a real socket: a GitHub Releases fixture answering
 * the API and asset routes, driven by the production client and channel logic,
 * and judged by the production verifier. The fixture signs real metadata and
 * can serve tampered bytes; the installation must still verify both proofs.
 */
class UpdateChannelHttpTest extends TestCase
{
    /** @var resource|null */
    private $server = null;

    private string $dir = '';
    private string $baseUrl = '';

    /** @var array<string, array{secret: string, public: string}> */
    private array $keys = [];

    /** @var array<int, array<string, mixed>> */
    private array $releases = [];

    private int $nextReleaseId = 200;
    private const CURRENT = '0.1.0';

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('sodium_crypto_sign_keypair') || !function_exists('proc_open')) {
            $this->markTestSkipped('sodium and proc_open are required for the fixture');
        }

        $this->keys['ws-pinned'] = $this->makeKey();
        $this->keys['ws-foreign'] = $this->makeKey();
        $this->dir = BASE_PATH . '/tests/tmp/github-releases-' . uniqid();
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

    public function testStableInstallationSeesTheSignedStableRelease(): void
    {
        $result = $this->channel('stable')->check();

        $this->assertTrue($result['ok'], (string) $result['error']);
        $this->assertSame('0.2.0', $result['latest_version']);
        $this->assertTrue($result['update_available']);
        $this->assertSame('200', $result['release_id']);
        $this->assertSame('gestalt-0.2.0.zip', $result['filename']);
        $this->assertSame(hash_file('sha256', $this->dir . '/gestalt-0.2.0.zip'), $result['sha256']);
        $this->assertSame('ws-pinned', $result['key_id']);
        $this->assertSame(['php' => '>=8.1'], $result['requirements']);
    }

    public function testBetaInstallationSeesThePreReleaseAndStableDoesNot(): void
    {
        $stable = $this->channel('stable')->check();
        $beta = $this->channel('beta')->check();

        $this->assertSame('0.2.0', $stable['latest_version']);
        $this->assertSame('0.3.0-beta.1', $beta['latest_version']);
    }

    public function testCheckIsAnonymousWithoutAToken(): void
    {
        $this->channel('stable')->check();
        $request = $this->lastRequest();

        $this->assertSame('GET', $request['method']);
        $this->assertSame('/repos/owner/repo/releases', $request['path']);
        $this->assertNull($request['authorization']);
        $this->assertStringStartsWith('gestalt/', (string) $request['user_agent']);
    }

    public function testTokenIsSentOnlyToTheConfiguredApi(): void
    {
        $channel = new UpdateChannel(
            new GitHubReleasesClient($this->baseUrl, 'owner/repo', 'github-test-token', 'gestalt/test'),
            'owner/repo',
            self::CURRENT,
            'stable',
            ['php' => PHP_VERSION]
        );

        $this->assertTrue($channel->check()['ok']);
        $this->assertSame('Bearer github-test-token', $this->lastRequest()['authorization']);
        $apiAssetRequest = json_decode((string) file_get_contents($this->dir . '/last-api-asset-request.json'), true);
        $this->assertSame('Bearer github-test-token', $apiAssetRequest['authorization']);
        $assetRequest = json_decode((string) file_get_contents($this->dir . '/last-asset-request.json'), true);
        $this->assertNull($assetRequest['authorization'], 'asset CDN/browser requests must not carry the API token');
    }

    public function testDownloadedArtifactVerifiesAgainstThePinnedKey(): void
    {
        $check = $this->channel('stable')->check();
        $result = $this->download($check, $this->dir . '/download.zip');

        $this->assertTrue($result['valid'], (string) $result['message']);
        $this->assertSame($check['sha256'], $result['sha256']);
        $this->assertStringContainsString('ws-pinned', (string) $result['message']);
    }

    public function testTamperedArtifactIsRefused(): void
    {
        file_put_contents($this->dir . '/gestalt-0.2.0.zip', "PK\x03\x04" . '<?php echo 1;');
        $check = $this->channel('stable')->check();
        $result = $this->download($check, $this->dir . '/download.zip');

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('SHA-256', (string) $result['message']);
    }

    public function testArtifactSignedWithAnUnpinnedKeyIsRefused(): void
    {
        $this->keys['ws-pinned'] = $this->keys['ws-foreign'];
        $check = $this->channel('stable')->check();
        $result = $this->download($check, $this->dir . '/download.zip');

        $this->assertFalse($result['valid']);
    }

    public function testForeignDownloadUrlIsRefused(): void
    {
        $client = $this->client();
        $target = $this->dir . '/evil.zip';
        $result = $client->downloadToFile('http://10.0.0.8/release.zip', $target);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('not an allowed GitHub asset URL', (string) $result['error']);
        $this->assertFileDoesNotExist($target);
    }

    public function testForeignRedirectHopIsRefused(): void
    {
        $target = $this->dir . '/redirect.zip';
        $result = $this->client()->downloadToFile($this->baseUrl . '/redirect/foreign', $target);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('redirect is not allowed', (string) $result['error']);
        $this->assertFileDoesNotExist($target);
    }

    public function testAllowedRedirectHopIsFollowed(): void
    {
        $target = $this->dir . '/redirect.zip';
        $result = $this->client()->downloadToFile($this->baseUrl . '/redirect/local', $target);

        $this->assertTrue($result['ok'], (string) $result['error']);
        $this->assertSame(hash_file('sha256', $this->dir . '/gestalt-0.2.0.zip'), hash_file('sha256', $target));
    }

    public function testMissingSignedMetadataFailsTheCheck(): void
    {
        @unlink($this->dir . '/gestalt-0.2.0.zip.sig.json');
        $result = $this->channel('stable')->check();

        $this->assertFalse($result['ok']);
        $this->assertNotNull($result['error']);
        $this->assertFalse($result['update_available']);
    }

    public function testMissingSignedMetadataFormatFailsTheCheck(): void
    {
        $path = $this->dir . '/gestalt-0.2.0.zip.sig.json';
        $metadata = json_decode((string) file_get_contents($path), true);
        unset($metadata['format']);
        file_put_contents($path, json_encode($metadata));

        $result = $this->channel('stable')->check();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('format', (string) $result['error']);
        $this->assertFalse($result['update_available']);
    }

    public function testDuplicateCanonicalPackageFailsTheCheck(): void
    {
        $state = json_decode((string) file_get_contents($this->dir . '/releases.json'), true);
        $package = $state['releases'][0]['assets'][0];
        $package['id'] = (string) ((int) $package['id'] + 1000);
        $state['releases'][0]['assets'][] = $package;
        file_put_contents($this->dir . '/releases.json', json_encode($state));

        $result = $this->channel('stable')->check();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('exactly one package', (string) $result['error']);
    }

    public function testMalformedSignedRequirementsFailTheCheck(): void
    {
        $path = $this->dir . '/gestalt-0.2.0.zip.sig.json';
        $metadata = json_decode((string) file_get_contents($path), true);
        $metadata['minimum_requirements'] = 'php >=8.1';
        file_put_contents($path, json_encode($metadata));

        $result = $this->channel('stable')->check();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('minimum requirements', (string) $result['error']);
    }

    public function testUnknownReleaseIsReported(): void
    {
        $download = $this->client()->requestDownload('999999');

        $this->assertFalse($download['ok']);
        $this->assertNotNull($download['error']);
        $this->assertNull($download['signed_url']);
    }

    private function client(): GitHubReleasesClient
    {
        return new GitHubReleasesClient($this->baseUrl, 'owner/repo', null, 'gestalt/test');
    }

    private function channel(string $channel): UpdateChannel
    {
        return new UpdateChannel(
            $this->client(),
            'owner/repo',
            self::CURRENT,
            $channel,
            ['php' => PHP_VERSION]
        );
    }

    /** @param array<string, mixed> $check */
    private function download(array $check, string $target): array
    {
        $client = $this->client();
        $download = $client->requestDownload((string) $check['release_id'], $check['artifact_id'] ?? null);
        $this->assertTrue($download['ok'], (string) $download['error']);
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

    private function makeKey(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [
            'secret' => base64_encode(sodium_crypto_sign_secretkey($pair)),
            'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
        ];
    }

    private function publish(string $version, string $channel, string $keyId): void
    {
        $releaseId = (string) $this->nextReleaseId++;
        $filename = 'gestalt-' . $version . '.zip';
        $metadataFilename = $filename . '.sig.json';
        $bytes = "PK\x03\x04" . str_repeat($version, 64);
        file_put_contents($this->dir . '/' . $filename, $bytes);

        $sha256 = (string) hash_file('sha256', $this->dir . '/' . $filename);
        $signature = base64_encode(sodium_crypto_sign_detached(
            $sha256,
            (string) base64_decode($this->keys[$keyId]['secret'], true)
        ));
        file_put_contents($this->dir . '/' . $metadataFilename, json_encode([
            'format' => 1,
            'version' => $version,
            'artifact' => $filename,
            'sha256' => $sha256,
            'key_id' => $keyId,
            'signature' => $signature,
            'minimum_requirements' => ['php' => '>=8.1'],
        ], JSON_UNESCAPED_SLASHES));

        $this->releases[] = [
            'id' => (int) $releaseId,
            'tag_name' => 'v' . $version,
            'name' => 'cms.gestalt ' . $version,
            'body' => '### ' . $version,
            'draft' => false,
            'prerelease' => $channel === 'beta',
            'published_at' => '2026-11-26T12:00:00Z',
            'assets' => [
                ['id' => (int) $releaseId . '1', 'name' => $filename, 'size' => strlen($bytes), 'created_at' => '2026-11-26T12:00:00Z'],
                ['id' => (int) $releaseId . '2', 'name' => $metadataFilename, 'size' => filesize($this->dir . '/' . $metadataFilename), 'created_at' => '2026-11-26T12:00:00Z'],
            ],
        ];
    }

    private function writeReleaseFile(): void
    {
        file_put_contents($this->dir . '/releases.json', json_encode(['releases' => $this->releases]));
    }

    private function startServer(): void
    {
        $port = $this->freePort();
        $this->baseUrl = 'http://127.0.0.1:' . $port;
        $env = getenv();
        $env['FAKE_GITHUB_DIR'] = $this->dir;
        $log = $this->dir . '/server.log';

        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, BASE_PATH . '/tests/fixtures/github-releases.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
            BASE_PATH,
            $env
        );
        $this->assertIsResource($this->server, 'the GitHub fixture could not be started');
        $this->waitForServer();
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($socket, 'no free port for the fixture');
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
        $this->fail('the GitHub fixture never answered on ' . $this->baseUrl . "\nserver log:\n" . $log);
    }

    /** @return array<string, mixed> */
    private function lastRequest(): array
    {
        $file = $this->dir . '/last-request.json';
        $this->assertFileExists($file, 'the fixture recorded no API request');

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
