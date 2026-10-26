<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Application;
use gestalt\RateLimiter;
use PHPUnit\Framework\TestCase;

/**
 * RateLimiter::clientIp() — the one address every rate-limit key is built from.
 *
 * The shape of the problem: `X-Forwarded-For` is written by whoever the request
 * reached last. Reading the LEFTMOST entry (what the code did before C37) reads
 * the one entry the client controls; ignoring the header entirely (the shipped
 * default) puts every visitor behind one proxy into one bucket. Both directions
 * are pinned here, because both were bugs.
 */
class ClientIpTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $serverBackup = [];

    /** @var array<string,mixed> */
    private array $configBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $key) {
            $this->serverBackup[$key] = $_SERVER[$key] ?? null;
        }
        $this->configBackup = $this->config();
    }

    protected function tearDown(): void
    {
        foreach ($this->serverBackup as $key => $value) {
            if ($value === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $value;
            }
        }
        $this->setConfig($this->configBackup);
        parent::tearDown();
    }

    /** @param list<string>|string $proxies */
    private function trust(array|string $proxies): void
    {
        $this->setConfig(['security' => ['trusted_proxies' => $proxies]]);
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

    public function testWithoutADeclaredProxyTheHeaderIsNeverBelieved(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
        $this->trust([]);

        $this->assertSame('203.0.113.9', RateLimiter::clientIp());
    }

    public function testTheLeftmostHopIsNeverTheAnswer(): void
    {
        // The C37 defect: with the old boolean TRUSTED_PROXY, this returned the
        // attacker-chosen leftmost entry and the limit became bypassable.
        $_SERVER['REMOTE_ADDR'] = '172.18.0.2';                 // nginx in the docker network
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1, 203.0.113.7'; // spoof, then the real client
        $this->trust(['172.16.0.0/12', '10.0.0.0/8']);

        $this->assertSame('203.0.113.7', RateLimiter::clientIp());
    }

    public function testAChainOfTwoDeclaredProxiesStillNamesTheClient(): void
    {
        // public nginx (10.0.0.3) -> Green nginx (172.18.0.2) -> PHP: the hop the
        // last proxy appended is itself a proxy we run, so the walk continues.
        $_SERVER['REMOTE_ADDR'] = '172.18.0.2';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7, 10.0.0.3';
        $this->trust(['172.16.0.0/12', '10.0.0.0/8']);

        $this->assertSame('203.0.113.7', RateLimiter::clientIp());
    }

    public function testWhenEveryHopIsADeclaredProxyThePeerIsTheAnswer(): void
    {
        $_SERVER['REMOTE_ADDR'] = '172.18.0.2';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.0.0.3';
        $this->trust(['172.16.0.0/12', '10.0.0.0/8']);

        $this->assertSame('172.18.0.2', RateLimiter::clientIp());
    }

    public function testJunkHopsAreSkippedInsteadOfBecomingTheClient(): void
    {
        $_SERVER['REMOTE_ADDR'] = '172.18.0.2';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7, unknown, ';
        $this->trust(['172.16.0.0/12']);

        $this->assertSame('203.0.113.7', RateLimiter::clientIp());
    }

    public function testADeclaredAddressDoesNotMatchALongerOne(): void
    {
        // Guards the string-prefix mistake: "10.0.0.1" must not trust "10.0.0.10".
        $_SERVER['REMOTE_ADDR'] = '10.0.0.10';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1';
        $this->trust(['10.0.0.1']);

        $this->assertSame('10.0.0.10', RateLimiter::clientIp());
    }

    public function testIpv6PeerAndClient(): void
    {
        $_SERVER['REMOTE_ADDR'] = '::1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '2001:db8::7';
        $this->trust(['::1/128']);

        $this->assertSame('2001:db8::7', RateLimiter::clientIp());
    }

    public function testADeclaredV4RangeNeverMatchesAV6Peer(): void
    {
        $_SERVER['REMOTE_ADDR'] = '::1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '2001:db8::7';
        $this->trust(['10.0.0.0/8']);

        $this->assertSame('::1', RateLimiter::clientIp());
    }

    public function testOneStringInConfigIsAccepted(): void
    {
        $_SERVER['REMOTE_ADDR'] = '172.18.0.2';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7';
        $this->trust('172.18.0.0/16');

        $this->assertSame('203.0.113.7', RateLimiter::clientIp());
    }

    public function testSingleProxyHeadersAreNotTrustedOnTheirOwn(): void
    {
        // CF-Connecting-IP / X-Real-IP say nothing about who wrote them; the peer
        // decides, so with an undeclared peer they must not win.
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '1.1.1.1';
        $_SERVER['HTTP_X_REAL_IP'] = '2.2.2.2';
        $this->trust([]);

        $this->assertSame('203.0.113.9', RateLimiter::clientIp());
    }
}
