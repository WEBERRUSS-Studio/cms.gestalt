<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\ApiToken;
use gestalt\tests\TestCase;

/**
 * ApiToken model tests (Value Object).
 *
 * Covers: constructor defaults, snake_case hydration, expiry logic
 * (0 = never), permission matching ('*' wildcard vs explicit list),
 * touch() and the hash-free toArray() representation.
 *
 * Class under test: gestalt\ApiToken (core/security/api-token.php),
 * autoloaded via the composer classmap (composer dump-autoload).
 */
class ApiTokenTest extends TestCase
{
    public function testDefaults(): void
    {
        $token = new ApiToken();

        $this->assertStringStartsWith('tok_', $token->getId());
        $this->assertSame('', $token->getName());
        $this->assertSame('', $token->getUserId());
        $this->assertSame(['*'], $token->getPermissions());
        $this->assertSame(0, $token->getExpiresAt());
        $this->assertSame(0, $token->getLastUsedAt());
        $this->assertGreaterThanOrEqual(time() - 5, $token->getCreatedAt());
        $this->assertGreaterThanOrEqual(time() - 5, $token->getUpdatedAt());
    }

    public function testConstructorReadsSnakeCaseKeys(): void
    {
        $token = new ApiToken([
            'id' => 'tok_abc',
            'name' => 'CI Token',
            'user_id' => 'admin',
            'permissions' => ['entry.view', 'entry.edit'],
            'expires_at' => 1234567890,
            'last_used_at' => 123,
            'created_at' => 111,
            'updated_at' => 222,
        ]);

        $this->assertSame('tok_abc', $token->getId());
        $this->assertSame('CI Token', $token->getName());
        $this->assertSame('admin', $token->getUserId());
        $this->assertSame(['entry.view', 'entry.edit'], $token->getPermissions());
        $this->assertSame(1234567890, $token->getExpiresAt());
        $this->assertSame(123, $token->getLastUsedAt());
        $this->assertSame(111, $token->getCreatedAt());
        $this->assertSame(222, $token->getUpdatedAt());
    }

    public function testNeverExpiresWhenExpiresAtIsZero(): void
    {
        $token = new ApiToken(['expires_at' => 0]);

        $this->assertFalse($token->isExpired());
    }

    public function testFutureExpiryIsNotExpired(): void
    {
        $token = new ApiToken(['expires_at' => time() + 3600]);

        $this->assertFalse($token->isExpired());
    }

    public function testPastExpiryIsExpired(): void
    {
        $token = new ApiToken(['expires_at' => time() - 10]);

        $this->assertTrue($token->isExpired());
    }

    public function testWildcardPermissionMatchesEverything(): void
    {
        $token = new ApiToken(['permissions' => ['*']]);

        $this->assertTrue($token->hasPermission('user.manage'));
        $this->assertTrue($token->hasPermission('entry.view'));
        $this->assertTrue($token->hasPermission('some.future.permission'));
    }

    public function testExplicitPermissionList(): void
    {
        $token = new ApiToken(['permissions' => ['entry.view', 'entry.edit']]);

        $this->assertTrue($token->hasPermission('entry.view'));
        $this->assertTrue($token->hasPermission('entry.edit'));
        $this->assertFalse($token->hasPermission('user.manage'));
    }

    public function testEmptyPermissionListMatchesNothing(): void
    {
        $token = new ApiToken(['permissions' => []]);

        $this->assertFalse($token->hasPermission('entry.view'));
        $this->assertFalse($token->hasPermission('*'));
    }

    public function testTouchUpdatesTimestamps(): void
    {
        $token = new ApiToken(['last_used_at' => 0, 'updated_at' => 1]);

        $token->touch();

        $this->assertGreaterThanOrEqual(time() - 5, $token->getLastUsedAt());
        $this->assertGreaterThanOrEqual(time() - 5, $token->getUpdatedAt());
    }

    public function testToArrayExcludesTokenHash(): void
    {
        $token = new ApiToken([
            'id' => 'tok_abc',
            'name' => 'CI',
            'token' => '$argon2id$hash',
            'user_id' => 'admin',
            'permissions' => ['*'],
        ]);

        $arr = $token->toArray();

        $this->assertArrayNotHasKey('token', $arr);
        $this->assertSame('tok_abc', $arr['id']);
        $this->assertSame('CI', $arr['name']);
        $this->assertSame('admin', $arr['user_id']);
        $this->assertSame(['*'], $arr['permissions']);
    }
}
