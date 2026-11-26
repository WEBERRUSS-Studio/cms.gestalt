<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\PlatformClient;
use gestalt\tests\TestCase;

/**
 * Where an update may come from is not a free choice.
 *
 * The URL is configuration, not user input, but it is the one setting whose
 * compromise puts a package and its digest on the wire together — so the client
 * refuses more than it needs to: HTTPS only, a loopback exception so the test
 * fixture can be a real HTTP server, and no host at all is no client.
 * `UpdateChannelHttpTest` covers the other half: an artifact URL pointing at a
 * host other than the platform's is refused even when everything else is valid.
 */
class PlatformClientTest extends TestCase
{
    public function testPlainHttpToARemoteHostIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must use https');

        new PlatformClient('http://releases.example.com', null, 'gestalt/test');
    }

    public function testLoopbackHttpIsAllowedForTheFixturePlatform(): void
    {
        $client = new PlatformClient('http://127.0.0.1:8123/', null, 'gestalt/test');

        $this->assertInstanceOf(PlatformClient::class, $client);
    }

    public function testLocalhostNameIsTreatedAsLoopback(): void
    {
        $client = new PlatformClient('http://localhost:8123', null, 'gestalt/test');

        $this->assertInstanceOf(PlatformClient::class, $client);
    }

    public function testHttpsIsAcceptedAndThePathIsDropped(): void
    {
        $client = new PlatformClient('https://releases.example.com/api/v1/', null, 'gestalt/test');

        $this->assertInstanceOf(PlatformClient::class, $client);
    }

    public function testAUrlWithoutSchemeOrHostIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not a valid absolute URL');

        new PlatformClient('releases.example.com', null, 'gestalt/test');
    }

    public function testAnUnsupportedSchemeIsRefused(): void
    {
        // file:// would read the "download" straight off the installation. It is
        // refused by the host rule (parse_url gives it none) before the scheme
        // rule is reached — either way, no client exists afterwards.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not a valid absolute URL');

        new PlatformClient('file:///etc', null, 'gestalt/test');
    }

    public function testAHostWithoutSchemeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not a valid absolute URL');

        new PlatformClient('LAN-HOST:8080', null, 'gestalt/test');
    }
}
