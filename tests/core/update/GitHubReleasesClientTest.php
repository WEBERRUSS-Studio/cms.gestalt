<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\GitHubReleasesClient;
use gestalt\tests\TestCase;

/**
 * The GitHub endpoint and every asset URL are trust boundaries.
 *
 * API requests use HTTPS (loopback HTTP is only for the local fixture). Asset
 * downloads may cross GitHub's documented CDN redirect, but never an arbitrary
 * host, a downgrade, or a URL carrying credentials.
 */
class GitHubReleasesClientTest extends TestCase
{
    public function testPlainHttpToARemoteHostIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must use https');

        new GitHubReleasesClient('http://api.github.com', 'owner/repo');
    }

    public function testLoopbackHttpIsAllowedForTheFixture(): void
    {
        $client = new GitHubReleasesClient('http://127.0.0.1:8123', 'owner/repo');

        $this->assertInstanceOf(GitHubReleasesClient::class, $client);
    }

    public function testLocalhostNameIsTreatedAsLoopback(): void
    {
        $client = new GitHubReleasesClient('http://localhost:8123', 'owner/repo');

        $this->assertInstanceOf(GitHubReleasesClient::class, $client);
    }

    public function testHttpsIsAcceptedAndThePathIsDropped(): void
    {
        $client = new GitHubReleasesClient('https://api.github.com/api/v1/', 'owner/repo');

        $this->assertInstanceOf(GitHubReleasesClient::class, $client);
    }

    public function testRepositoryMustBeOwnerAndName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('owner/repository');

        new GitHubReleasesClient('https://api.github.com', 'not-a-repository');
    }

    public function testAUrlWithoutSchemeOrHostIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not a valid absolute URL');

        new GitHubReleasesClient('api.github.com', 'owner/repo');
    }

    public function testAnUnsupportedSchemeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not a valid absolute URL');

        new GitHubReleasesClient('file:///etc', 'owner/repo');
    }

    public function testGithubAndItsDocumentedCdnHostsAreAllowed(): void
    {
        $client = new GitHubReleasesClient('https://api.github.com', 'owner/repo');

        $this->assertTrue($client->isAllowedAssetUrl(
            'https://github.com/owner/repo/releases/download/v1.0.0/release.zip'
        ));
        $this->assertTrue($client->isAllowedAssetUrl(
            'https://release-assets.githubusercontent.com/github-production-release-asset/example'
        ));
        $this->assertTrue($client->isAllowedAssetUrl(
            'https://objects.githubusercontent.com/github-production-release-asset/example'
        ));
    }

    public function testForeignHostDowngradeAndLookalikeHostAreRefused(): void
    {
        $client = new GitHubReleasesClient('https://api.github.com', 'owner/repo');

        $this->assertFalse($client->isAllowedAssetUrl('https://evil.example/release.zip'));
        $this->assertFalse($client->isAllowedAssetUrl('http://github.com/owner/repo/release.zip'));
        $this->assertFalse($client->isAllowedAssetUrl('https://github.com.evil.example/release.zip'));
        $this->assertFalse($client->isAllowedAssetUrl(sprintf(
            'https://%s:%s@github.com/owner/repo/release.zip',
            'user',
            'secret'
        )));
    }
}
