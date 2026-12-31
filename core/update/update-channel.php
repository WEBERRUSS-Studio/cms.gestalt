<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Update Channel
 *
 * Answers one question: which release of this CMS may **this** installation
 * move to, according to GitHub Releases?
 *
 * The channel is a property of the release, assigned when the release is
 * published (tag `v1.3.0` → `stable`, `v1.3.0-beta.1` → `beta`) and read here
 * as `update.channel` — `stable` by default, `beta` for a machine that is
 * meant to see the next version early. An installation never promotes itself
 * between channels; it only chooses which list to read.
 *
 * A candidate must clear three filters before it is offered:
 *
 *   published + this channel (Beta also reads stable) → requirements met → newer
 *
 * "Requirements met" fails closed: a requirement this environment cannot
 * answer, or a constraint this parser cannot read, drops the candidate. The
 * alternative — installing a release that needs a newer PHP — is a broken site.
 */

class UpdateChannel
{
    /** Channels an installation may select. The platform knows more; they are not ours to offer. */
    public const CHANNELS = ['stable', 'beta'];

    public const DEFAULT_CHANNEL = 'stable';

    public function __construct(
        private readonly GitHubReleasesClient $client,
        private readonly string $repository,
        private readonly string $currentVersion,
        private readonly string $channel,
        private readonly array $environment = []
    ) {
    }

    /**
     * Build the channel from the shipped constants and site/config.php overrides.
     */
    public static function fromConfig(): self
    {
        $repository = config(
            'update.github_repository',
            defined('CMS_UPDATE_GITHUB_REPOSITORY') ? constant('CMS_UPDATE_GITHUB_REPOSITORY') : 'WEBERRUSS-Studio/cms.gestalt'
        );

        $version = defined('GESTALT_VERSION') ? GESTALT_VERSION : '0.0.0';

        return new self(
            GitHubReleasesClient::fromConfig(),
            (string) $repository,
            (string) $version,
            self::configuredChannel(),
            ['php' => PHP_VERSION]
        );
    }

    /**
     * The channel this installation reads, clamped to what this CMS offers.
     */
    public static function configuredChannel(): string
    {
        $channel = strtolower(trim((string) config('update.channel', self::DEFAULT_CHANNEL)));

        return in_array($channel, self::CHANNELS, true) ? $channel : self::DEFAULT_CHANNEL;
    }

    /**
     * The release to offer, or null when this installation is already current.
     *
     * @return array{ok: bool, error: string|null, channel: string,
     *               current_version: string, latest_version: string|null,
     *               update_available: bool, release_id: string|null,
     *               artifact_id: string|null, filename: string|null,
     *               sha256: string|null, key_id: string|null,
     *               published_at: string|null, release_notes: string|null,
     *               requirements: array<string,string>}
     */
    public function check(): array
    {
        $result = $this->blank();
        $response = $this->client->publishedReleases($this->repository);

        if (!$response['ok']) {
            $result['error'] = $response['error'];

            return $result;
        }

        $candidates = [];

        foreach ($response['releases'] as $release) {
            if ($this->isCandidate($release)) {
                $candidates[] = $release;
            }
        }

        $newest = $this->highest($candidates);

        if ($newest === null) {
            $result['ok'] = true;

            return $result;
        }

        $version = (string) $newest['version'];
        $result['ok'] = true;
        $result['latest_version'] = $version;
        $result['update_available'] = VersionComparator::compareSemVer($version, $this->currentVersion) > 0;
        $result['release_id'] = isset($newest['id']) ? (string) $newest['id'] : null;
        $result['published_at'] = isset($newest['published_at']) ? (string) $newest['published_at'] : null;
        $result['release_notes'] = isset($newest['release_notes']) && is_string($newest['release_notes'])
            ? $newest['release_notes']
            : null;
        $result['requirements'] = isset($newest['minimum_requirements']) && is_array($newest['minimum_requirements'])
            ? $newest['minimum_requirements']
            : [];

        $artifact = $this->mainArtifact($newest);

        if ($artifact !== null) {
            $result['artifact_id'] = isset($artifact['id']) ? (string) $artifact['id'] : null;
            $result['filename'] = isset($artifact['filename']) ? (string) $artifact['filename'] : null;
            $result['sha256'] = isset($artifact['sha256']) ? (string) $artifact['sha256'] : null;
            $result['key_id'] = isset($artifact['signature']['key_id']) ? (string) $artifact['signature']['key_id'] : null;
        }

        return $result;
    }

    /**
     * @return array{ok: bool, error: string|null, channel: string,
     *               current_version: string, latest_version: null, update_available: bool,
     *               release_id: null, artifact_id: null, filename: null, sha256: null,
     *               key_id: null, published_at: null, release_notes: null, requirements: array}
     */
    private function blank(): array
    {
        return [
            'ok' => false,
            'error' => null,
            'channel' => $this->channel,
            'current_version' => $this->currentVersion,
            'latest_version' => null,
            'update_available' => false,
            'release_id' => null,
            'artifact_id' => null,
            'filename' => null,
            'sha256' => null,
            'key_id' => null,
            'published_at' => null,
            'release_notes' => null,
            'requirements' => [],
        ];
    }

    /**
     * @param array<string, mixed> $release
     */
    private function isCandidate(array $release): bool
    {
        if (($release['status'] ?? null) !== 'published') {
            return false;
        }

        // Beta includes stable releases as well as pre-releases; stable does
        // not include either pre-releases or any other channel.
        $releaseChannel = $release['channel'] ?? null;
        $channelMatches = $releaseChannel === $this->channel
            || ($this->channel === 'beta' && $releaseChannel === 'stable');
        if (!$channelMatches) {
            return false;
        }

        $requirements = $release['minimum_requirements'] ?? [];
        if (!is_array($requirements)) {
            return false;
        }
        foreach ($requirements as $key => $constraint) {
            if (!is_string($constraint)
                || !$this->requirementSatisfied((string) $key, $constraint)) {
                return false;
            }
        }

        return is_string($release['version'] ?? null) && $release['version'] !== '';
    }

    /**
     * @param array<int, array<string, mixed>> $releases
     * @return array<string, mixed>|null
     */
    private function highest(array $releases): ?array
    {
        $best = null;

        foreach ($releases as $release) {
            if ($best === null
                || VersionComparator::compareSemVer((string) $release['version'], (string) $best['version']) > 0) {
                $best = $release;
            }
        }

        return $best;
    }

    /**
     * The main artifact: the first one supplied by the channel. The GitHub
     * client reduces a release to its one canonical package.
     *
     * @param array<string, mixed> $release
     * @return array<string, mixed>|null
     */
    private function mainArtifact(array $release): ?array
    {
        $artifacts = $release['artifacts'] ?? [];

        if (!is_array($artifacts) || $artifacts === []) {
            return null;
        }

        $ordered = array_values(array_filter($artifacts, 'is_array'));
        usort($ordered, static fn (array $a, array $b): int =>
            strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? '')));

        return $ordered[0];
    }

    /**
     * One `minimum_requirements` entry, e.g. php => ">=8.1,<8.4".
     *
     * Unknown keys and unreadable constraints refuse the candidate: the
     * platform documents that a requirement this environment cannot answer is
     * not a free pass, and an update that runs on a PHP the release does not
     * support is a site that answers 500.
     */
    private function requirementSatisfied(string $key, string $constraint): bool
    {
        $installed = $this->environment[$key] ?? null;

        if ($installed === null || $constraint === '') {
            return false;
        }

        $parts = preg_split('/[,\s]+/', trim($constraint), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return false;
        }
        foreach ($parts as $part) {
            if (!VersionComparator::satisfies((string) $installed, self::normalize($part))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Pad a bare constraint version to three segments: release metadata writes
     * ">=8.1", VersionComparator compares three-segment tuples.
     *
     * Exactly one constraint part arrives here (requirementSatisfied splits the
     * list), so one padded version per call is the whole job — and it must end
     * in a digit: ">=8.1." does not parse as anything.
     */
    private static function normalize(string $constraint): string
    {
        return (string) preg_replace_callback(
            '/\b(\d+)(?:\.(\d+))?(?:\.(\d+))?\b/',
            static fn (array $m): string => $m[1] . '.' . ($m[2] ?? '0') . '.' . ($m[3] ?? '0'),
            $constraint,
            1
        );
    }
}
