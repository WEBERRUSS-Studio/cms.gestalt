<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * The update-trust:* command set (Decision 0064) — the operator half of the
 * update trust anchor. The CLI is the file's only writer: these tests pin the
 * validation, the collision refusal, the additive rule and the backup-before-
 * write, on the suite's scratch SITE_UPDATE_TRUST_FILE (tests/bootstrap.php).
 */
final class UpdateTrustCommandTest extends TestCase
{
    private string $trustFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        require_once BASE_PATH . '/cli/bootstrap.php';

        $this->trustFile = site_update_trust_file();
        $dir = dirname($this->trustFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        if (is_file($this->trustFile)) {
            unlink($this->trustFile);
        }

        if (!function_exists('sodium_crypto_sign_keypair')) {
            $this->markTestSkipped('sodium extension not available');
        }
    }

    protected function tearDown(): void
    {
        if (is_file($this->trustFile)) {
            unlink($this->trustFile);
        }
        parent::tearDown();
    }

    /** @return string a valid ed25519 public key, base64 */
    private function publicKey(): string
    {
        $pair = sodium_crypto_sign_keypair();

        return base64_encode(sodium_crypto_sign_publickey($pair));
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function runCli(string ...$argv): array
    {
        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');

        $commands = new Commands();
        foreach ([
            new \gestalt\CLI\UpdateTrustListCommand(),
            new \gestalt\CLI\UpdateTrustAddCommand(),
            new \gestalt\CLI\UpdateTrustRemoveCommand(),
        ] as $command) {
            $commands->register($command);
        }

        $exit = (new Console($commands, $out, $err))->run(array_merge(['gestalt'], $argv));
        rewind($out);
        rewind($err);
        $outText = (string) stream_get_contents($out);
        $errText = (string) stream_get_contents($err);
        fclose($out);
        fclose($err);

        return [$exit, $outText, $errText];
    }

    public function testListOnAnAbsentFileIsSilentSuccess(): void
    {
        [$exit, $out] = $this->runCli('update-trust:list');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('absent', $out);
    }

    public function testAddWritesAValidKeyAndTheFileIsTheUnionShape(): void
    {
        $public = $this->publicKey();

        [$exit, $out] = $this->runCli('update-trust:add', 'ws-op-test', $public);

        $this->assertSame(0, $exit, $out);
        $this->assertFileExists($this->trustFile);

        $map = include $this->trustFile;
        $this->assertIsArray($map);
        $this->assertSame($public, $map['ws-op-test']);
    }

    public function testAddRefusesAMalformedKey(): void
    {
        [$exit, , $err] = $this->runCli('update-trust:add', 'ws-op-test', 'not-base64!!');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('ed25519', $err);
        $this->assertFileDoesNotExist($this->trustFile, 'a refused add writes nothing');
    }

    public function testAddRefusesADifferentMaterialUnderAKnownId(): void
    {
        $public = $this->publicKey();
        $this->runCli('update-trust:add', 'ws-op-test', $public);

        [$exit, , $err] = $this->runCli('update-trust:add', 'ws-op-test', $this->publicKey());

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('DIFFERENT', $err);
    }

    public function testAddIsIdempotentForTheSameMaterial(): void
    {
        $public = $this->publicKey();
        $this->runCli('update-trust:add', 'ws-op-test', $public);

        [$exit, $out] = $this->runCli('update-trust:add', 'ws-op-test', $public);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('already pinned', $out);
    }

    public function testAddRefusesToShadowACodePinnedId(): void
    {
        $pin = defined('CMS_UPDATE_TRUSTED_KEYS') ? CMS_UPDATE_TRUSTED_KEYS : [];

        if ($pin === []) {
            $this->markTestSkipped('the shipped code pin is empty — nothing to shadow');
        }

        $keyId = array_key_first($pin);
        [$exit, , $err] = $this->runCli('update-trust:add', $keyId, $this->publicKey());

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('code', $err);
        $this->assertFileDoesNotExist($this->trustFile);
    }

    public function testRemoveRetiresTheKeyAndRemovesTheFileWhenEmpty(): void
    {
        $public = $this->publicKey();
        $this->runCli('update-trust:add', 'ws-op-test', $public);

        [$exit, $out] = $this->runCli('update-trust:remove', 'ws-op-test');

        $this->assertSame(0, $exit, $out);
        $this->assertFileDoesNotExist($this->trustFile, 'the last key leaves the file absent');
    }

    public function testRemoveRefusesACodePinnedId(): void
    {
        $pin = defined('CMS_UPDATE_TRUSTED_KEYS') ? CMS_UPDATE_TRUSTED_KEYS : [];

        if ($pin === []) {
            $this->markTestSkipped('the shipped code pin is empty — nothing to protect');
        }

        $keyId = array_key_first($pin);
        file_put_contents($this->trustFile, "<?php\nreturn ['{$keyId}' => '{$this->publicKey()}'];\n");

        [$exit, , $err] = $this->runCli('update-trust:remove', $keyId);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('code', $err);
        $this->assertFileExists($this->trustFile, 'a refused remove changes nothing');
    }

    public function testEveryWriteLeavesABackupInTheBackupsDir(): void
    {
        $public = $this->publicKey();
        $this->runCli('update-trust:add', 'ws-op-one', $public);
        $this->runCli('update-trust:add', 'ws-op-two', $this->publicKey());

        $dir = BASE_PATH . '/.backups/update-trust';
        $this->assertDirectoryExists($dir);

        $backups = glob($dir . '/update-trust.*.php') ?: [];
        $this->assertNotEmpty($backups, 'the second write backed the first state up (0064 §2)');
    }

    public function testListShowsThePinnedKeys(): void
    {
        $public = $this->publicKey();
        $this->runCli('update-trust:add', 'ws-op-test', $public);

        [$exit, $out] = $this->runCli('update-trust:list');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('ws-op-test', $out);
        $this->assertStringContainsString($public, $out);
    }
}
