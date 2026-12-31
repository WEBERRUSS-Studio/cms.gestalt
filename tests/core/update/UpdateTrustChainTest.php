<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\ArtifactVerifier;
use gestalt\Updater;
use gestalt\tests\TestCase;

/**
 * Vertrauenskette des Self-Updates.
 *
 * Three invariants, carried over from the release-readiness audit 2026-09-09
 * (Blocker #2) and now reads signed release metadata from GitHub Releases:
 *  1. An update is applied only against a pinned trust anchor — the shipped
 *     state has none, so nothing is ever applied until the product publishes.
 *  2. The retired mechanism stays retired: no static manifest, no manifest key.
 *  3. Self-update is opt-in: without `'update' => ['enabled' => true]` in
 *     site/config.php the installation is untouched.
 *  4. Secret keys never enter the repository (no *.key below BASE_PATH —
 *     per-installation package state, extensions/&lt;slug&gt;/runtime/, is
 *     gitignored machine-local custody, not the repository; MEDIA-08's
 *     battery found the gate reddening on it).
 */
class UpdateTrustChainTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        // core/version.php is not part of the autoloaded bootstrap; the trust
        // anchor under test is exactly what that file ships.
        require_once BASE_PATH . '/core/version.php';

        $this->tmpDir = sys_get_temp_dir() . '/gestalt-trust-' . uniqid();
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tmpDir)) {
            rmdir($this->tmpDir);
        }
        parent::tearDown();
    }

    public function testShippedTrustAnchorIsWellFormed(): void
    {
        $this->assertTrue(
            defined('CMS_UPDATE_TRUSTED_KEYS'),
            'CMS_UPDATE_TRUSTED_KEYS must be defined in core/version.php'
        );
        $this->assertIsArray(CMS_UPDATE_TRUSTED_KEYS);

        // REL-03: the anchor is no longer empty — the product's signing key is
        // pinned, so a shipped update can verify. Empty would mean the update
        // channel ships without an anchor (fail closed, but silent).
        $this->assertNotSame(
            [],
            CMS_UPDATE_TRUSTED_KEYS,
            'the shipped anchor carries the product signing key (REL-03)'
        );

        // Each entry must still be well formed: a pinned key is strict base64
        // of exactly one ed25519 public key.
        foreach (CMS_UPDATE_TRUSTED_KEYS as $keyId => $publicKey) {
            $raw = base64_decode((string) $publicKey, true);

            $this->assertNotFalse($raw, "pinned key {$keyId} must be strict base64");
            $this->assertSame(
                SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES,
                strlen((string) $raw),
                "pinned key {$keyId} is not an ed25519 public key"
            );
        }
    }

    public function testUpdateSourceIsGitHubReleases(): void
    {
        $this->assertTrue(defined('CMS_UPDATE_GITHUB_API_URL'));
        $this->assertTrue(defined('CMS_UPDATE_GITHUB_REPOSITORY'));

        $this->assertSame(
            'https://api.github.com',
            (string) CMS_UPDATE_GITHUB_API_URL,
            'an update channel that can be downgraded to http is not a trust anchor'
        );
        $this->assertSame('WEBERRUSS-Studio/cms.gestalt', CMS_UPDATE_GITHUB_REPOSITORY);
    }

    /**
     * The static manifest is gone, and a test is the only place that notices a
     * half-migrated caller reaching for it again.
     */
    public function testRetiredManifestMechanismIsGone(): void
    {
        $this->assertFalse(defined('CMS_UPDATE_MANIFEST_URL'));
        $this->assertFalse(defined('CMS_UPDATE_PUBLIC_KEY'));
        $this->assertFalse(is_file(BASE_PATH . '/bin/sign-manifest.php'));

        $this->assertFalse(
            method_exists(Updater::class, 'verifyManifestSignature'),
            'the manifest verifier must not survive next to the artifact verifier'
        );
    }

    public function testForeignKeyNeverVerifiesAnArtifact(): void
    {
        if (!function_exists('sodium_crypto_sign_keypair')) {
            $this->markTestSkipped('sodium extension not available');
        }

        $digest = hash('sha256', 'some release package');
        $stranger = sodium_crypto_sign_keypair();
        $signature = base64_encode(
            sodium_crypto_sign_detached($digest, sodium_crypto_sign_secretkey($stranger))
        );

        $pinned = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));

        $this->assertFalse(
            ArtifactVerifier::signatureIsValid($signature, $digest, $pinned),
            'a package signed with any other key must not pass a pinned anchor'
        );
    }

    public function testSelfUpdateIsOptInByDefault(): void
    {
        if ((bool) config('update.enabled', false)) {
            $this->markTestSkipped('local site/config.php enables self-update explicitly');
        }

        $reason = Updater::instance()->selfUpdateBlockedReason($this->tmpDir);

        $this->assertNotNull($reason, 'without update.enabled = true the updater must stay blocked');
        $this->assertStringContainsString('update.enabled', $reason);
    }

    public function testEnabledFlagAllowsSelfUpdateOnCleanInstallation(): void
    {
        $this->assertNull(
            Updater::instance()->selfUpdateBlockedReason($this->tmpDir, true),
            'an opt-in, non-git installation must be allowed'
        );
    }

    public function testNoSigningKeyInsideRepository(): void
    {
        $found = $this->findKeyFiles(BASE_PATH, 0, BASE_PATH);

        $this->assertSame(
            [],
            $found,
            'Secret signing keys must live outside the repository (bin/generate-update-keys.php)'
        );
    }

    /**
     * @return list<string> paths of *.key files below $dir (vendor/node_modules skipped)
     */
    private function findKeyFiles(string $dir, int $depth, string $root): array
    {
        if ($depth > 4 || !is_dir($dir)) {
            return [];
        }

        $keys = [];
        $skip = ['vendor', 'node_modules', '.git', '.cache', '.backups', 'dist'];
        $root = rtrim($root, '/');

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || in_array($entry, $skip, true)) {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                // Per-installation package state — extensions/<slug>/runtime/,
                // gitignored by design (the root .gitignore names the shape) —
                // is machine-local secret custody, not repository content: the
                // password gate's hash and the protected-media signing key live
                // there on every install. The rule this gate carries is about
                // the repository (the tracked tree); these directories are not
                // in it. Found by the MEDIA-08 live battery: the probe's runtime
                // state reddened this gate on the worktree — the same state any
                // activated install carries.
                $relative = substr($path, strlen($root) + 1);
                if (preg_match('#^extensions/[^/]+/runtime$#', $relative)) {
                    continue;
                }
                $keys = array_merge($keys, $this->findKeyFiles($path, $depth + 1, $root));
            } elseif (str_ends_with($entry, '.key')) {
                $keys[] = $path;
            }
        }

        return $keys;
    }
}
