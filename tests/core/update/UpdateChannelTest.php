<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\GitHubReleasesClient;
use gestalt\tests\TestCase;
use gestalt\UpdateChannel;

/**
 * What the update channel offers an installation — and what it must not.
 *
 * The channel is a preference of the installation; which channel a release is
 * in was decided when it was published. This suite is the regression net for
 * the two ways that can go wrong in a client: offering a release from another
 * channel, and answering "you are current" when the platform could not be
 * reached at all.
 *
 * The platform is replaced by a canned release list only. Everything that
 * decides — filtering, ordering, requirements — is the production object.
 */
class UpdateChannelTest extends TestCase
{
    private const PHP = '8.2.0';

    /**
     * @param array<int, array<string, mixed>> $releases
     */
    private function channel(string $currentVersion, string $channel, array $releases, ?array $environment = null): UpdateChannel
    {
        $client = new CachedClient($releases);

        return new UpdateChannel(
            $client,
            'owner/repo',
            $currentVersion,
            $channel,
            $environment ?? ['php' => self::PHP]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function release(string $version, string $channel = 'stable', array $override = []): array
    {
        return array_merge([
            'id' => 'rel-' . $version,
            'version' => $version,
            'channel' => $channel,
            'status' => 'published',
            'published_at' => '2026-11-26T12:00:00Z',
            'minimum_requirements' => ['php' => '>=8.1'],
            'artifacts' => [
                [
                    'id' => 'art-' . $version,
                    'filename' => 'gestalt-' . $version . '.zip',
                    'sha256' => hash('sha256', $version),
                    'created_at' => '2026-11-26T12:00:00Z',
                ],
            ],
        ], $override);
    }

    public function testStableNeverSeesAPreRelease(): void
    {
        $channel = $this->channel('0.1.0', 'stable', [
            $this->release('0.2.0'),
            $this->release('0.3.0-beta.1', 'beta'),
        ]);

        $result = $channel->check();

        $this->assertTrue($result['ok']);
        $this->assertSame('0.2.0', $result['latest_version']);
        $this->assertSame('stable', $result['channel']);
        $this->assertTrue($result['update_available']);
    }

    public function testBetaSeesThePreReleaseThatStableDoesNot(): void
    {
        $releases = [
            $this->release('0.2.0'),
            $this->release('0.3.0-beta.1', 'beta'),
        ];

        $stable = $this->channel('0.2.0', 'stable', $releases)->check();
        $beta = $this->channel('0.2.0', 'beta', $releases)->check();

        $this->assertFalse($stable['update_available'], 'stable is current at 0.2.0');
        $this->assertTrue($beta['update_available'], 'beta sees 0.3.0-beta.1');
        $this->assertSame('0.3.0-beta.1', $beta['latest_version']);
    }

    public function testBetaAlsoSeesStableReleases(): void
    {
        $result = $this->channel('0.1.0', 'beta', [
            $this->release('0.2.0', 'stable'),
        ])->check();

        $this->assertSame('0.2.0', $result['latest_version']);
        $this->assertTrue($result['update_available']);
    }

    public function testHigherReleaseOfAnotherChannelIsNeverOffered(): void
    {
        $result = $this->channel('0.2.0', 'stable', [
            $this->release('9.9.9', 'alpha'),
            $this->release('0.2.1'),
        ])->check();

        $this->assertSame('0.2.1', $result['latest_version']);
    }

    public function testNumericPrereleaseIdentifiersOrderNumerically(): void
    {
        // Lexical order would pick beta.2 over beta.10.
        $result = $this->channel('0.1.0', 'beta', [
            $this->release('1.0.1-beta.2', 'beta'),
            $this->release('1.0.1-beta.10', 'beta'),
            $this->release('1.0.1-beta.9', 'beta'),
        ])->check();

        $this->assertSame('1.0.1-beta.10', $result['latest_version']);
    }

    public function testAPreReleaseIsBelowItsOwnRelease(): void
    {
        $result = $this->channel('1.0.0', 'beta', [
            $this->release('1.0.1-beta.1', 'beta'),
        ])->check();

        $this->assertSame('1.0.1-beta.1', $result['latest_version']);

        $installed = $this->channel('1.0.1', 'beta', [
            $this->release('1.0.1-beta.1', 'beta'),
        ])->check();

        $this->assertFalse($installed['update_available'], '1.0.1-beta.1 must not look newer than 1.0.1');
    }

    public function testCurrentVersionIsOfferedNothing(): void
    {
        $result = $this->channel('0.2.0', 'stable', [$this->release('0.2.0')])->check();

        $this->assertTrue($result['ok']);
        $this->assertSame('0.2.0', $result['latest_version']);
        $this->assertFalse($result['update_available']);
    }

    public function testReleaseWithoutAChannelIsNotACandidate(): void
    {
        $result = $this->channel('0.1.0', 'stable', [
            $this->release('0.2.0', 'stable', ['channel' => null]),
        ])->check();

        $this->assertTrue($result['ok']);
        $this->assertNull($result['latest_version']);
        $this->assertFalse($result['update_available']);
    }

    public function testUnpublishedReleaseIsNotACandidate(): void
    {
        $result = $this->channel('0.1.0', 'stable', [
            $this->release('0.2.0', 'stable', ['status' => 'draft']),
            $this->release('0.1.5', 'stable', ['status' => 'deprecated']),
        ])->check();

        $this->assertNull($result['latest_version']);
    }

    public function testRequirementThisEnvironmentDoesNotMeetIsNotOffered(): void
    {
        $result = $this->channel('0.1.0', 'stable', [
            $this->release('0.9.0', 'stable', ['minimum_requirements' => ['php' => '>=8.5']]),
            $this->release('0.2.0', 'stable', ['minimum_requirements' => ['php' => '>=8.1']]),
        ])->check();

        $this->assertSame('0.2.0', $result['latest_version']);
    }

    public function testRequirementThisEnvironmentCannotAnswerIsNotOffered(): void
    {
        // An update is never offered on "probably fine": a requirement this
        // installation cannot evaluate is a refusal, not a free pass.
        $result = $this->channel('0.1.0', 'stable', [
            $this->release('0.2.0', 'stable', ['minimum_requirements' => ['wordpress' => '>=6.5']]),
        ])->check();

        $this->assertNull($result['latest_version']);
    }

    public function testUnreadableRequirementIsNotOffered(): void
    {
        $result = $this->channel('0.1.0', 'stable', [
            $this->release('0.2.0', 'stable', ['minimum_requirements' => ['php' => 'newest']]),
        ])->check();

        $this->assertNull($result['latest_version']);
    }

    public function testMalformedRequirementsAreNotOffered(): void
    {
        $result = $this->channel('0.1.0', 'stable', [
            $this->release('0.2.0', 'stable', ['minimum_requirements' => 'php >=8.1']),
        ])->check();

        $this->assertNull($result['latest_version']);
    }

    public function testBlankRequirementIsNotOffered(): void
    {
        $result = $this->channel('0.1.0', 'stable', [
            $this->release('0.2.0', 'stable', ['minimum_requirements' => ['php' => '   ']]),
        ])->check();

        $this->assertNull($result['latest_version']);
    }

    public function testArtifactFieldsComeFromTheMainArtifact(): void
    {
        $result = $this->channel('0.1.0', 'stable', [
            $this->release('0.2.0', 'stable', [
                'artifacts' => [
                    [
                        'id' => 'art-later',
                        'filename' => 'gestalt-0.2.0-later.zip',
                        'sha256' => str_repeat('b', 64),
                        'created_at' => '2026-11-26T13:00:00Z',
                    ],
                    [
                        'id' => 'art-first',
                        'filename' => 'gestalt-0.2.0.zip',
                        'sha256' => str_repeat('a', 64),
                        'created_at' => '2026-11-26T12:00:00Z',
                    ],
                ],
            ]),
        ])->check();

        $this->assertSame('art-first', $result['artifact_id']);
        $this->assertSame('gestalt-0.2.0.zip', $result['filename']);
        $this->assertSame(str_repeat('a', 64), $result['sha256']);
    }

    public function testReleaseWithoutArtifactIsStillVisibleButNotDownloadable(): void
    {
        $result = $this->channel('0.1.0', 'stable', [
            $this->release('0.2.0', 'stable', ['artifacts' => []]),
        ])->check();

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['update_available']);
        $this->assertNull($result['artifact_id']);
        $this->assertNull($result['sha256']);
    }

    public function testUnreachablePlatformIsReportedAndNeverClaimsToBeCurrent(): void
    {
        $channel = new UpdateChannel(
            new FailingClient(),
            'owner/repo',
            '0.1.0',
            'stable',
            ['php' => self::PHP]
        );

        $result = $channel->check();

        $this->assertFalse($result['ok']);
        $this->assertNotNull($result['error']);
        $this->assertFalse($result['update_available']);
        $this->assertNull($result['latest_version']);
    }

    public function testConfiguredChannelFallsBackToStable(): void
    {
        $this->assertSame('stable', UpdateChannel::configuredChannel());
        $this->assertContains('beta', UpdateChannel::CHANNELS);
        $this->assertNotContains('nightly', UpdateChannel::CHANNELS);
    }

    public function testChannelListIsWhatThePlatformKnows(): void
    {
        // 'alpha' exists on the platform but is not offered to installations.
        $this->assertSame(['stable', 'beta'], UpdateChannel::CHANNELS);
    }
}

/**
 * A platform that answers from memory. Subclassing the real client keeps the
 * production request/response parsing in the picture for everything else.
 */
final class CachedClient extends GitHubReleasesClient
{
    /** @param array<int, array<string, mixed>> $releases */
    public function __construct(private readonly array $releases)
    {
        parent::__construct('https://api.github.com', 'owner/repo', null, 'gestalt/test');
    }

    public function publishedReleases(string $repository = '', int $limit = 50): array
    {
        return ['ok' => true, 'status' => 200, 'releases' => $this->releases, 'error' => null];
    }
}

/** A platform that does not answer. */
final class FailingClient extends GitHubReleasesClient
{
    public function __construct()
    {
        parent::__construct('https://api.github.com', 'owner/repo', null, 'gestalt/test');
    }

    public function publishedReleases(string $repository = '', int $limit = 50): array
    {
        return [
            'ok' => false,
            'status' => 0,
            'releases' => [],
            'error' => 'Could not reach the update platform.',
        ];
    }
}
