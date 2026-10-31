<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\ApiToken;
use gestalt\ApiTokenManager;
use gestalt\tests\TestCase;

/**
 * ApiTokenManager-Tests.
 *
 * Testet Token-Erstellung, Validierung, Revocation, Rotation,
 * Ablauf, Permissions, Storage-Sicherheit und Events.
 *
 * Class under test: gestalt\ApiTokenManager (core/security/api-token-manager.php),
 * autoloaded via the composer classmap (composer dump-autoload).
 */
class ApiTokenManagerTest extends TestCase
{
    private string $storageFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storageFile = $this->env->getBaseDir() . '/api_tokens.json';
        ApiTokenManager::setStoragePath($this->storageFile);
    }

    protected function tearDown(): void
    {
        ApiTokenManager::setStoragePath(null);
        parent::tearDown();
    }

    private function createToken(string $name = 'CI Token', array $permissions = ['*'], ?int $days = null): array
    {
        return ApiTokenManager::create($name, $permissions, $days, 'admin');
    }

    public function testCreateReturnsPlaintextAndStoresHash(): void
    {
        $result = $this->createToken();

        // Plaintext: 64 hex chars, returned exactly once
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['plaintext']);

        // Stored file contains the hash, never the plaintext
        $stored = json_decode(file_get_contents($this->storageFile), true);
        $this->assertArrayNotHasKey('plaintext', $stored['tokens'][$result['token']->getId()] ?? []);
        $hash = $stored['tokens'][$result['token']->getId()]['token'] ?? '';
        $this->assertStringStartsWith('$argon2id$', $hash);
        $this->assertStringNotContainsString($result['plaintext'], file_get_contents($this->storageFile));
        $this->assertSame('admin', $stored['tokens'][$result['token']->getId()]['user_id']);
        $this->assertSame('CI Token', $stored['tokens'][$result['token']->getId()]['name']);
    }

    public function testCreateWritesStorageFileWithRestrictedPermissions(): void
    {
        $this->createToken();

        $this->assertFileExists($this->storageFile);
        $perms = fileperms($this->storageFile) & 0777;
        $this->assertSame(0600, $perms);
    }

    public function testCreateRejectsEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create('', ['*'], null, 'admin');
    }

    public function testCreateRejectsNameOver128Chars(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create(str_repeat('a', 129), ['*'], null, 'admin');
    }

    public function testCreateRejectsInvalidPermissions(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create('x', ['DROP TABLE users'], null, 'admin');
    }

    public function testCreateRejectsNegativeExpiry(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create('x', ['*'], -1, 'admin');
    }

    public function testCreateRequiresUserId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenManager::create('x', ['*'], null, '');
    }

    public function testValidateAcceptsPlaintextToken(): void
    {
        $result = $this->createToken('deploy', ['entry.view']);

        $validated = ApiTokenManager::validate($result['plaintext']);

        $this->assertInstanceOf(ApiToken::class, $validated);
        $this->assertSame($result['token']->getId(), $validated->getId());
        $this->assertSame('deploy', $validated->getName());
        $this->assertSame(['entry.view'], $validated->getPermissions());
        $this->assertSame('admin', $validated->getUserId());
    }

    public function testValidateRejectsUnknownToken(): void
    {
        $this->createToken();

        $this->assertNull(ApiTokenManager::validate(str_repeat('0', 64)));
        $this->assertNull(ApiTokenManager::validate(''));
        $this->assertNull(ApiTokenManager::validate('garbage'));
    }

    public function testValidateRejectsExpiredToken(): void
    {
        $result = $this->createToken('short-lived', ['*'], 1);

        // Rewind the expiry into the past
        $stored = json_decode(file_get_contents($this->storageFile), true);
        $id = $result['token']->getId();
        $stored['tokens'][$id]['expires_at'] = time() - 10;
        file_put_contents($this->storageFile, json_encode($stored, JSON_PRETTY_PRINT));

        $this->assertNull(ApiTokenManager::validate($result['plaintext']));
    }

    public function testValidateNeverExpiringTokenStaysValid(): void
    {
        $result = $this->createToken('eternal');

        $this->assertNotNull(ApiTokenManager::validate($result['plaintext']));
    }

    public function testValidateUpdatesLastUsedAt(): void
    {
        $result = $this->createToken('touched');

        $this->assertNotNull(ApiTokenManager::validate($result['plaintext']));

        $stored = json_decode(file_get_contents($this->storageFile), true);
        $id = $result['token']->getId();
        $this->assertGreaterThanOrEqual(time() - 5, $stored['tokens'][$id]['last_used_at']);
    }

    public function testValidateThrottlesLastUsedWrites(): void
    {
        $result = $this->createToken('throttled');
        $first = ApiTokenManager::validate($result['plaintext']);
        $this->assertNotNull($first);

        clearstatcache();
        $mtimeBefore = filemtime($this->storageFile);
        sleep(1);

        // Second validate within the throttle window: last_used_at is
        // refreshed in memory but the file is NOT rewritten.
        $this->assertNotNull(ApiTokenManager::validate($result['plaintext']));

        clearstatcache();
        $this->assertSame($mtimeBefore, filemtime($this->storageFile));
    }

    public function testRevokeDeletesToken(): void
    {
        $result = $this->createToken('revocable');
        $id = $result['token']->getId();

        $this->assertTrue(ApiTokenManager::revoke($id));
        $this->assertNull(ApiTokenManager::validate($result['plaintext']));
        $this->assertFalse(ApiTokenManager::revoke($id));
    }

    public function testRotateReplacesTokenKeepingNameAndPermissions(): void
    {
        $result = $this->createToken('rotating', ['entry.view', 'entry.edit']);
        $id = $result['token']->getId();
        $oldPlaintext = $result['plaintext'];

        $rotated = ApiTokenManager::rotate($id);

        $this->assertNotNull($rotated);
        $this->assertNotSame($oldPlaintext, $rotated['plaintext']);
        // Old token is dead, new one works
        $this->assertNull(ApiTokenManager::validate($oldPlaintext));
        $newToken = ApiTokenManager::validate($rotated['plaintext']);
        $this->assertNotNull($newToken);
        $this->assertSame('rotating', $newToken->getName());
        $this->assertSame(['entry.view', 'entry.edit'], $newToken->getPermissions());

        // Rotation preserves the token ID (same record, new secret)
        $this->assertSame($id, $newToken->getId());
    }

    public function testRotateUnknownTokenReturnsNull(): void
    {
        $this->assertNull(ApiTokenManager::rotate('tok_unknown'));
    }

    public function testGetUserTokensHidesHashAndFiltersByUser(): void
    {
        $this->createToken('mine');
        ApiTokenManager::create('others', ['*'], null, 'someone-else');

        $mine = ApiTokenManager::getUserTokens('admin');

        $this->assertCount(1, $mine);
        $this->assertSame('mine', $mine[0]['name']);
        $this->assertArrayNotHasKey('token', $mine[0]);
        $this->assertSame('admin', $mine[0]['user_id']);
    }

    public function testGetUserTokensReturnsEmptyArrayWhenNone(): void
    {
        $this->assertSame([], ApiTokenManager::getUserTokens('nobody'));
    }

    /**
     * The panel's transport (panel/js/api.js, E32) posts every non-scalar as a
     * JSON string in FormData, so a permission list reaches the endpoint as
     * '["page.view"]'. Decoding it is what made the token modal work again -
     * since d3db1ff (2026-10-04) every creation answered "Invalid permission
     * name", the default '*' included.
     */
    public function testParsePermissionsDecodesThePanelJsonTransport(): void
    {
        $this->assertSame(['page.view'], ApiTokenManager::parsePermissions('["page.view"]'));
        $this->assertSame(['*'], ApiTokenManager::parsePermissions('["*"]'));
    }

    public function testParsePermissionsKeepsThePlainFormAndJsonBodyShapes(): void
    {
        // JSON body (curl, API clients): already an array.
        $this->assertSame(['page.view', 'page.edit'], ApiTokenManager::parsePermissions(['page.view', 'page.edit']));
        // Plain form post / curl -d: comma separated string.
        $this->assertSame(['page.view', 'page.edit'], ApiTokenManager::parsePermissions('page.view, page.edit'));
        $this->assertSame(['*'], ApiTokenManager::parsePermissions('*'));
    }

    public function testParsePermissionsOfNothingIsAnEmptyList(): void
    {
        $this->assertSame([], ApiTokenManager::parsePermissions(''));
        $this->assertSame([], ApiTokenManager::parsePermissions(null));
        $this->assertSame([], ApiTokenManager::parsePermissions([]));
    }

    public function testCreateAndRotateDispatchEvents(): void
    {
        $dispatched = [];
        \gestalt\Events::listen(\gestalt\HookNames::API_TOKEN_CREATED, function ($token) use (&$dispatched) {
            $dispatched[] = 'created:' . get_class($token);
        });
        \gestalt\Events::listen(\gestalt\HookNames::API_TOKEN_REVOKED, function ($id) use (&$dispatched) {
            $dispatched[] = 'revoked:' . $id;
        });
        \gestalt\Events::listen(\gestalt\HookNames::API_TOKEN_ROTATED, function ($id) use (&$dispatched) {
            $dispatched[] = 'rotated:' . $id;
        });

        $result = $this->createToken('events');
        $id = $result['token']->getId();
        ApiTokenManager::rotate($id);
        ApiTokenManager::revoke($id);

        $this->assertContains('created:' . ApiToken::class, $dispatched);
        $this->assertContains('rotated:' . $id, $dispatched);
        $this->assertContains('revoked:' . $id, $dispatched);
    }
}
