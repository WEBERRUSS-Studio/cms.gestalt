<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\tests\TestCase;

/**
 * The operator half of the update trust anchor (Decision 0064): the union of
 * the code pin (CMS_UPDATE_TRUSTED_KEYS) and site/update-trust.php, resolved
 * by ArtifactVerifier::trustedKeys().
 *
 * Isolation: the suite's SITE_UPDATE_TRUST_FILE points at a scratch path
 * (tests/bootstrap.php), so these tests write the anchor file the CLI would
 * write and never touch the real installation state. The code pin is read
 * as shipped — an empty or unshipped pin only makes the collision cases
 * skip, never fake a pass.
 */
final class UpdateTrustUnionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once BASE_PATH . '/core/version.php';

        if (!function_exists('sodium_crypto_sign_keypair')) {
            $this->markTestSkipped('sodium extension not available');
        }

        $dir = dirname(site_update_trust_file());
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        if (is_file(site_update_trust_file())) {
            unlink(site_update_trust_file());
        }
    }

    protected function tearDown(): void
    {
        if (is_file(site_update_trust_file())) {
            unlink(site_update_trust_file());
        }
        parent::tearDown();
    }

    /** @return array{0: string, 1: string} [key_id material: secret, public] */
    private function keyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [
            base64_encode(sodium_crypto_sign_secretkey($pair)),
            base64_encode(sodium_crypto_sign_publickey($pair)),
        ];
    }

    public function testNoOperatorFileMeansTheCodePinAlone(): void
    {
        $keys = \gestalt\ArtifactVerifier::trustedKeys();

        $this->assertArrayHasKey('ws-2026-12', $keys, 'the shipped code pin must be in the union');
        $this->assertSame(
            CMS_UPDATE_TRUSTED_KEYS,
            array_intersect_key($keys, CMS_UPDATE_TRUSTED_KEYS),
            'the union carries the code pin unchanged when no operator file exists'
        );
    }

    public function testAnOperatorKeyJoinsTheUnion(): void
    {
        [$secret, $public] = $this->keyPair();

        file_put_contents(site_update_trust_file(), "<?php\nreturn ['ws-op-01' => '{$public}'];\n");

        $keys = \gestalt\ArtifactVerifier::trustedKeys();

        $this->assertArrayHasKey('ws-op-01', $keys);
        $this->assertSame($public, $keys['ws-op-01']);
        $this->assertArrayHasKey('ws-2026-12', $keys, 'the operator file is additive — the code pin stands');
    }

    public function testIdenticalMaterialInBothSourcesIsTrustedOnce(): void
    {
        $pin = CMS_UPDATE_TRUSTED_KEYS;

        if ($pin === []) {
            $this->markTestSkipped('the shipped code pin is empty — nothing to collide with');
        }

        $keyId = array_key_first($pin);
        file_put_contents(site_update_trust_file(), "<?php\nreturn ['{$keyId}' => '{$pin[$keyId]}'];\n");

        $keys = \gestalt\ArtifactVerifier::trustedKeys();

        $this->assertArrayHasKey($keyId, $keys, 'identical material is not a collision');
        $this->assertSame($pin[$keyId], $keys[$keyId]);
        $this->assertCount(
            count($keys),
            array_unique($keys),
            'the union holds one entry per key_id'
        );
    }

    public function testDifferentMaterialUnderTheSameIdIsRefused(): void
    {
        $pin = CMS_UPDATE_TRUSTED_KEYS;

        if ($pin === []) {
            $this->markTestSkipped('the shipped code pin is empty — nothing to collide with');
        }

        $keyId = array_key_first($pin);
        [, $strangerPublic] = $this->keyPair();

        file_put_contents(site_update_trust_file(), "<?php\nreturn ['{$keyId}' => '{$strangerPublic}'];\n");

        $keys = \gestalt\ArtifactVerifier::trustedKeys();

        $this->assertArrayNotHasKey(
            $keyId,
            $keys,
            'a key-confusion attempt fails closed — the id is refused, never overridden'
        );
    }

    public function testAMalformedOperatorFileIsIgnoredAndThePinStands(): void
    {
        file_put_contents(site_update_trust_file(), "<?php\nreturn 'not a map';\n");

        $keys = \gestalt\ArtifactVerifier::trustedKeys();

        $this->assertArrayHasKey('ws-2026-12', $keys, 'a broken operator file must not take the code pin down');
    }

    public function testWellFormedEntriesOnlySurviveTheUnion(): void
    {
        [$secret, $public] = $this->keyPair();
        $notBase64 = 'not base64 !!';
        $wrongSize = base64_encode(str_repeat('x', 31));

        file_put_contents(site_update_trust_file(), "<?php\nreturn [\n"
            . "    'ws-op-ok' => '{$public}',\n"
            . "    'ws-op-bad' => '{$notBase64}',\n"
            . "    'ws-op-short' => '{$wrongSize}',\n"
            . "    '' => '{$public}',\n"
            . "];\n");

        $keys = \gestalt\ArtifactVerifier::trustedKeys();

        $this->assertArrayHasKey('ws-op-ok', $keys);
        $this->assertArrayNotHasKey('ws-op-bad', $keys);
        $this->assertArrayNotHasKey('ws-op-short', $keys);
        $this->assertArrayNotHasKey('', $keys);
    }
}
